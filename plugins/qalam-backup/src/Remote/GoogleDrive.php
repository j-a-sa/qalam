<?php

namespace QalamBackup\Remote;

use RuntimeException;

/**
 * Google Drive (API v3) with the drive.file scope: the app only sees the folders and backups it
 * made itself. Large archives go up in one resumable upload session, in 8 MiB chunks.
 */
class GoogleDrive extends OAuthRemote
{
    private const API = 'https://www.googleapis.com/drive/v3/files';

    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id';

    private const FOLDER = 'application/vnd.google-apps.folder';

    private ?string $folderId = null;

    private array $ids = [];

    public static function label(): string
    {
        return 'Google Drive';
    }

    protected static function authorizeEndpoint(array $config): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected static function tokenEndpoint(array $config): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected static function authorizeParameters(): array
    {
        return ['scope' => 'https://www.googleapis.com/auth/drive.file', 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'false'];
    }

    public function put(string $localFile, string $name): void
    {
        $size = (int) filesize($localFile);
        $stream = fopen($localFile, 'rb');

        if ($stream === false) {
            throw new RuntimeException(__('qalam-backup::messages.remote_upload_failed'));
        }

        try {
            $folder = $this->folderId(true);
            $start = $this->api(fn ($http) => $http->withHeaders(['X-Upload-Content-Type' => 'application/zip', 'X-Upload-Content-Length' => (string) $size])
                ->post(self::UPLOAD, ['name' => basename($name), 'parents' => [$folder]]));
            $session = (string) $start->header('Location');

            if (! $start->successful() || $session === '') {
                throw $this->failure('remote_upload_failed', $start);
            }

            $offset = 0;

            while (true) {
                fseek($stream, $offset);
                $chunk = (string) stream_get_contents($stream, $this->chunkSize);

                if ($chunk === '') {
                    throw new RuntimeException(__('qalam-backup::messages.remote_upload_failed').' '.self::label());
                }

                $range = 'bytes '.$offset.'-'.($offset + strlen($chunk) - 1).'/'.$size;
                $response = $this->api(fn ($http) => $http->withoutRedirecting()->timeout(600)->withHeaders(['Content-Range' => $range])
                    ->withBody($chunk, 'application/zip')->put($session));

                if ($response->status() !== 308) {
                    if (! $response->successful()) {
                        throw $this->failure('remote_upload_failed', $response);
                    }

                    return;
                }

                $next = preg_match('/bytes=\d+-(\d+)/', (string) $response->header('Range'), $m) ? (int) $m[1] + 1 : 0;

                if ($next <= $offset) {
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
        $this->ids = [];
        $folder = $this->folderId(false);

        if ($folder === null) {
            return [];
        }

        $page = null;

        do {
            $response = $this->api(fn ($http) => $http->get(self::API, array_filter([
                'q' => "'".$folder."' in parents and trashed = false and name contains 'qalam-backup-'",
                'fields' => 'nextPageToken,files(id,name)',
                'pageSize' => 1000,
                'spaces' => 'drive',
                'pageToken' => $page,
            ], fn ($v) => $v !== null)));

            if (! $response->successful()) {
                throw $this->failure('remote_login_failed', $response);
            }

            foreach ((array) $response->json('files', []) as $file) {
                $this->ids[(string) ($file['name'] ?? '')][] = (string) ($file['id'] ?? '');
            }

            $page = $response->json('nextPageToken');
        } while (is_string($page) && $page !== '');

        return collect(array_keys($this->ids))->filter(fn ($f) => str_starts_with($f, 'qalam-backup-') && str_ends_with($f, '.zip'))->sort()->values()->all();
    }

    public function delete(string $name): void
    {
        foreach ($this->idsFor(basename($name)) as $id) {
            $this->api(fn ($http) => $http->delete(self::API.'/'.rawurlencode($id)));
        }
    }

    public function get(string $name, string $localFile): void
    {
        $id = $this->idsFor(basename($name))[0] ?? null;

        if ($id === null) {
            throw new RuntimeException(__('qalam-backup::messages.remote_download_failed'));
        }

        $response = $this->api(fn ($http) => $http->timeout(3600)->withOptions(['sink' => $localFile])->get(self::API.'/'.rawurlencode($id), ['alt' => 'media']));

        if (! $response->successful()) {
            @unlink($localFile);

            throw $this->failure('remote_download_failed', $response);
        }
    }

    private function idsFor(string $name): array
    {
        if (! isset($this->ids[$name])) {
            $this->list();
        }

        return array_values(array_filter($this->ids[$name] ?? []));
    }

    /** Walks (and, when uploading, creates) the backup folder path from the Drive root. */
    private function folderId(bool $create): ?string
    {
        if ($this->folderId !== null) {
            return $this->folderId;
        }

        $parent = 'root';

        foreach (explode('/', $this->folder) as $part) {
            $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $part);
            $response = $this->api(fn ($http) => $http->get(self::API, [
                'q' => "name = '".$escaped."' and mimeType = '".self::FOLDER."' and '".$parent."' in parents and trashed = false",
                'fields' => 'files(id)',
                'spaces' => 'drive',
            ]));

            if (! $response->successful()) {
                throw $this->failure('remote_login_failed', $response);
            }

            $id = (string) ($response->json('files.0.id') ?? '');

            if ($id === '') {
                if (! $create) {
                    return null;
                }

                $made = $this->api(fn ($http) => $http->post(self::API.'?fields=id', ['name' => $part, 'mimeType' => self::FOLDER, 'parents' => [$parent]]));
                $id = (string) ($made->json('id') ?? '');

                if (! $made->successful() || $id === '') {
                    throw $this->failure('remote_upload_failed', $made);
                }
            }

            $parent = $id;
        }

        return $this->folderId = $parent;
    }
}
