<?php

declare(strict_types=1);

namespace App\Core\Backup\Remote;

use RuntimeException;

class Ftp implements Remote
{
    private $connection;

    public function __construct(private array $config)
    {
        if (! extension_loaded('ftp')) {
            throw new RuntimeException(__('backups.no_ftp'));
        }

        $host = (string) $config['host'];
        $port = (int) ($config['port'] ?: 21);
        if ($config['ftps'] && ! function_exists('ftp_ssl_connect')) {
            throw new RuntimeException(__('backups.no_ftps'));
        }

        $this->connection = $config['ftps'] ? @ftp_ssl_connect($host, $port, 20) : @ftp_connect($host, $port, 20);

        if (! $this->connection || ! @ftp_login($this->connection, (string) $config['username'], (string) $config['password'])) {
            throw new RuntimeException(__('backups.remote_login_failed'));
        }

        ftp_pasv($this->connection, (bool) $config['passive']);
        $this->ensureDirectory($this->directory());
    }

    public function put(string $localFile, string $name): void
    {
        if (! @ftp_put($this->connection, $this->directory().'/'.$name, $localFile, FTP_BINARY)) {
            throw new RuntimeException(__('backups.remote_upload_failed'));
        }
    }

    public function list(): array
    {
        $files = @ftp_nlist($this->connection, $this->directory()) ?: [];

        return collect($files)->map(fn ($f) => basename($f))->filter(fn ($f) => str_starts_with($f, 'qalam-backup-') && str_ends_with($f, '.zip'))->sort()->values()->all();
    }

    public function delete(string $name): void
    {
        @ftp_delete($this->connection, $this->directory().'/'.basename($name));
    }

    public function get(string $name, string $localFile): void
    {
        if (! @ftp_get($this->connection, $localFile, $this->directory().'/'.basename($name), FTP_BINARY)) {
            throw new RuntimeException(__('backups.remote_download_failed'));
        }
    }

    public function close(): void
    {
        if ($this->connection) {
            @ftp_close($this->connection);
            $this->connection = null;
        }
    }

    private function directory(): string
    {
        return '/'.trim((string) $this->config['path'], '/');
    }

    private function ensureDirectory(string $path): void
    {
        $current = '';

        foreach (array_filter(explode('/', $path)) as $part) {
            $current .= '/'.$part;

            if (! @ftp_chdir($this->connection, $current)) {
                @ftp_mkdir($this->connection, $current);
            }
        }

        @ftp_chdir($this->connection, '/');
    }
}
