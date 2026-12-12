<?php

namespace QalamBackup\Remote;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Dropbox (API v2). Archives go up through an upload session in 8 MiB chunks and are committed
 * into the backup folder, which Dropbox creates on the first upload. With an "App folder" app the
 * folder sits inside Apps/<app name>.
 */
class Dropbox extends OAuthRemote
{
    private const API = 'https://api.dropboxapi.com/2/files/';

    private const CONTENT = 'https://content.dropboxapi.com/2/files/';

    public static function label(): string
    {
        return 'Dropbox';
    }

    protected static function authorizeEndpoint(array $config): string
    {
        return 'https://www.dropbox.com/oauth2/authorize';
    }

    protected static function tokenEndpoint(array $config): string
    {
        return 'https://api.dropboxapi.com/oauth2/token';
    }

    protected static function authorizeParameters(): array
    {
        return ['token_access_type' => 'offline'];
    }

    public function put(string $localFile, string $name): void
    {
        $size = (int) filesize($localFile);
        $stream = fopen($localFile, 'rb');

        if ($stream === false) {
            throw new RuntimeException(__('qalam-backup::messages.remote_upload_failed'));
        }

        try {
            $start = $this->content('upload_session/start', ['close' => false], '');
            $session = (string) ($start->json('session_id') ?? '');

            if (! $start->successful() || $session === '') {
                throw $this->failure('remote_upload_failed', $start);
            }

            $offset = 0;

            while (true) {
                $chunk = (string) stream_get_contents($stream, $this->chunkSize);
                $last = $offset + strlen($chunk) >= $size;
                $cursor = ['session_id' => $session, 'offset' => $offset];
                $response = $last
                    ? $this->content('upload_session/finish', ['cursor' => $cursor, 'commit' => ['path' => $this->path($name), 'mode' => 'overwrite', 'autorename' => false, 'mute' => true]], $chunk)
                    : $this->content('upload_session/append_v2', ['cursor' => $cursor, 'close' => false], $chunk);

                if (! $response->successful()) {
                    throw $this->failure('remote_upload_failed', $response);
                }

                if ($last) {
                    return;
                }

                $offset += strlen($chunk);
            }
        } finally {
            fclose($stream);
        }
    }

    public function list(): array
    {
        $names = [];
        $response = $this->rpc('list_folder', ['path' => '/'.$this->folder, 'recursive' => false, 'limit' => 2000]);

        while (true) {
            if ($response->status() === 409 && str_contains((string) $response->json('error_summary'), 'not_found')) {
                return [];
            }

            if (! $response->successful()) {
                throw $this->failure('remote_login_failed', $response);
            }

            foreach ((array) $response->json('entries', []) as $entry) {
                if (($entry['.tag'] ?? '') === 'file') {
                    $names[] = (string) ($entry['name'] ?? '');
                }
            }

            if (! $response->json('has_more')) {
                break;
            }

            $response = $this->rpc('list_folder/continue', ['cursor' => (string) $response->json('cursor')]);
        }

        return collect($names)->filter(fn ($f) => str_starts_with($f, 'qalam-backup-') && str_ends_with($f, '.zip'))->unique()->sort()->values()->all();
    }

    public function delete(string $name): void
    {
        $this->rpc('delete_v2', ['path' => $this->path($name)]);
    }

    public function get(string $name, string $localFile): void
    {
        $response = $this->api(fn ($http) => $http->timeout(3600)->withOptions(['sink' => $localFile])
            ->withHeaders(['Dropbox-API-Arg' => self::arg(['path' => $this->path($name)])])
            ->withBody('', 'text/plain; charset=dropbox-cors-hack')->post(self::CONTENT.'download'));

        if (! $response->successful()) {
            @unlink($localFile);

            throw $this->failure('remote_download_failed', $response);
        }
    }

    private function path(string $name): string
    {
        return '/'.$this->folder.'/'.basename($name);
    }

    private function rpc(string $endpoint, array $body): Response
    {
        return $this->api(fn ($http) => $http->post(self::API.$endpoint, $body));
    }

    private function content(string $endpoint, array $arg, string $body): Response
    {
        return $this->api(fn ($http) => $http->timeout(600)->withHeaders(['Dropbox-API-Arg' => self::arg($arg)])
            ->withBody($body, 'application/octet-stream')->post(self::CONTENT.$endpoint));
    }

    /** Dropbox-API-Arg must be plain ASCII, so non-ASCII folder names are sent as \u escapes. */
    private static function arg(array $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES);
    }
}
