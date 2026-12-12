<?php

declare(strict_types=1);

namespace App\Core\Backup\Remote;

use RuntimeException;

class Sftp implements Remote
{
    private $session;

    private $sftp;

    public function __construct(private array $config)
    {
        if (! extension_loaded('ssh2')) {
            throw new RuntimeException(__('backups.no_ssh2'));
        }

        $this->session = @ssh2_connect((string) $config['host'], (int) ($config['port'] ?: 22));

        if (! $this->session) {
            throw new RuntimeException(__('backups.remote_login_failed'));
        }

        $fingerprint = strtolower((string) @ssh2_fingerprint($this->session, SSH2_FINGERPRINT_SHA1 | SSH2_FINGERPRINT_HEX));
        $pinned = strtolower(str_replace([':', ' '], '', (string) ($config['host_key'] ?? '')));

        if ($fingerprint === '' || ($pinned !== '' && ! hash_equals($pinned, $fingerprint))) {
            throw new RuntimeException(__('backups.remote_host_changed'));
        }

        if ($pinned === '') {
            \App\Core\Backup\BackupConfig::save(['host_key' => $fingerprint]);
        }

        if (! @ssh2_auth_password($this->session, (string) $config['username'], (string) $config['password'])) {
            throw new RuntimeException(__('backups.remote_login_failed'));
        }

        $this->sftp = ssh2_sftp($this->session);
        $dir = $this->url($this->directory());

        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }

    public function put(string $localFile, string $name): void
    {
        $in = fopen($localFile, 'rb');
        $out = @fopen($this->url($this->directory().'/'.$name), 'wb');

        if (! $in || ! $out || stream_copy_to_stream($in, $out) === false) {
            throw new RuntimeException(__('backups.remote_upload_failed'));
        }

        fclose($in);
        fclose($out);
    }

    public function list(): array
    {
        $files = @scandir($this->url($this->directory())) ?: [];

        return collect($files)->filter(fn ($f) => str_starts_with($f, 'qalam-backup-') && str_ends_with($f, '.zip'))->sort()->values()->all();
    }

    public function delete(string $name): void
    {
        @ssh2_sftp_unlink($this->sftp, $this->directory().'/'.basename($name));
    }

    public function get(string $name, string $localFile): void
    {
        if (@copy($this->url($this->directory().'/'.basename($name)), $localFile) === false) {
            throw new RuntimeException(__('backups.remote_download_failed'));
        }
    }

    public function close(): void
    {
        $this->sftp = null;
        $this->session = null;
    }

    private function directory(): string
    {
        return '/'.trim((string) $this->config['path'], '/');
    }

    private function url(string $path): string
    {
        return 'ssh2.sftp://'.intval($this->sftp).$path;
    }
}
