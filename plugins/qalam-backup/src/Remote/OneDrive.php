<?php

namespace QalamBackup\Remote;

use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OneDrive through Microsoft Graph, for personal and work or school accounts. Archives go up
 * through an upload session in 10 MiB chunks (a multiple of 320 KiB, as Graph requires). The
 * upload and download URLs Graph hands out are pre-authorised, so no token is sent to them.
 */
class OneDrive extends OAuthRemote
{
    private const API = 'https://graph.microsoft.com/v1.0/me/drive/root:/';

    private const SCOPE = 'offline_access Files.ReadWrite';

    public int $chunkSize = 10485760;

    public static function label(): string
    {
        return 'OneDrive';
    }

    protected static function authorizeEndpoint(array $config): string
    {
        return 'https://login.microsoftonline.com/'.self::tenant($config).'/oauth2/v2.0/authorize';
    }

    protected static function tokenEndpoint(array $config): string
    {
        return 'https://login.microsoftonline.com/'.self::tenant($config).'/oauth2/v2.0/token';
    }

    protected static function authorizeParameters(): array
    {
        return ['scope' => self::SCOPE, 'response_mode' => 'query', 'prompt' => 'select_account'];
    }

    protected static function tokenParameters(): array
    {
        return ['scope' => self::SCOPE];
    }

    /** "common", "consumers", "organizations" or a directory (tenant) ID or domain. */
    public static function tenant(array $config): string
    {
        $tenant = strtolower(trim((string) ($config['tenant'] ?? '')));

        return preg_match('/^[a-z0-9][a-z0-9.-]{0,62}$/', $tenant) ? $tenant : 'common';
    }

    public function put(string $localFile, string $name): void
    {
        $size = (int) filesize($localFile);
        $stream = fopen($localFile, 'rb');

        if ($stream === false) {
            throw new RuntimeException(__('qalam-backup::messages.remote_upload_failed'));
        }

        try {
            $session = $this->api(fn ($http) => $http->post(self::API.$this->path($name).':/createUploadSession', [
                'item' => ['@microsoft.graph.conflictBehavior' => 'replace', 'name' => basename($name)],
            ]));
            $url = (string) ($session->json('uploadUrl') ?? '');

            if (! $session->successful() || ! str_starts_with($url, 'https://')) {
                throw $this->failure('remote_upload_failed', $session);
            }

            $offset = 0;

            while (true) {
                fseek($stream, $offset);
                $chunk = (string) stream_get_contents($stream, $this->chunkSize);

                if ($chunk === '') {
                    throw new RuntimeException(__('qalam-backup::messages.remote_upload_failed').' '.self::label());
                }

                $range = 'bytes '.$offset.'-'.($offset + strlen($chunk) - 1).'/'.$size;
                $response = $this->attempt(fn () => Http::acceptJson()->connectTimeout(15)->timeout(600)->withoutRedirecting()
                    ->withHeaders(['Content-Range' => $range])->withBody($chunk, 'application/octet-stream')->put($url));

                if ($response->status() === 200 || $response->status() === 201) {
                    return;
                }

                if ($response->status() !== 202) {
                    $this->cancel($url);

                    throw $this->failure('remote_upload_failed', $response);
                }

                $next = preg_match('/^(\d+)-/', (string) ($response->json('nextExpectedRanges.0') ?? ''), $m) ? (int) $m[1] : $offset + strlen($chunk);

                if ($next <= $offset) {
                    $this->cancel($url);

                    throw $this->failure('remote_upload_failed', $response);
                }

                $offset = $next;
            }
        } finally {
            fclose($stream);
        }
    }

    public function list(): array
    {
        $names = [];
        $url = self::API.$this->path().':/children?'.http_build_query(['$select' => 'name,file', '$top' => 200], '', '&', PHP_QUERY_RFC3986);

        do {
            $response = $this->api(fn ($http) => $http->get($url));

            if ($response->status() === 404) {
                return [];
            }

            if (! $response->successful()) {
                throw $this->failure('remote_login_failed', $response);
            }

            foreach ((array) $response->json('value', []) as $item) {
                if (isset($item['file'])) {
                    $names[] = (string) ($item['name'] ?? '');
                }
            }

            $url = (string) (((array) $response->json())['@odata.nextLink'] ?? '');
        } while (str_starts_with($url, 'https://graph.microsoft.com/'));

        return collect($names)->filter(fn ($f) => str_starts_with($f, 'qalam-backup-') && str_ends_with($f, '.zip'))->unique()->sort()->values()->all();
    }

    public function delete(string $name): void
    {
        $this->api(fn ($http) => $http->delete(self::API.$this->path($name)));
    }

    public function get(string $name, string $localFile): void
    {
        $item = $this->api(fn ($http) => $http->get(self::API.$this->path($name).'?'.http_build_query(['$select' => 'id,@microsoft.graph.downloadUrl'], '', '&', PHP_QUERY_RFC3986)));
        $url = (string) (((array) $item->json())['@microsoft.graph.downloadUrl'] ?? '');

        if (! $item->successful() || ! str_starts_with($url, 'https://')) {
            throw $this->failure('remote_download_failed', $item);
        }

        $response = $this->attempt(fn () => Http::connectTimeout(15)->timeout(3600)->withOptions(['sink' => $localFile])->get($url));

        if (! $response->successful()) {
            @unlink($localFile);

            throw $this->failure('remote_download_failed', $response);
        }
    }

    private function path(?string $name = null): string
    {
        $parts = explode('/', $this->folder);

        if ($name !== null) {
            $parts[] = basename($name);
        }

        return implode('/', array_map('rawurlencode', $parts));
    }

    private function cancel(string $url): void
    {
        try {
            Http::connectTimeout(15)->timeout(30)->delete($url);
        } catch (ConnectionException|GuzzleException) {
        }
    }
}
