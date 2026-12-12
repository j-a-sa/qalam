<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * The backup settings: schedule, retention, what goes into an archive and the remote storage. The remote
 * password (or S3 secret key) is stored encrypted with the app key. A remote added by a plugin keeps its
 * own credentials in the plugin's settings.
 */
final class BackupConfig
{
    public const KEY = 'backups.config';

    public const STATUS_KEY = 'backups.status';

    private const STATUS = ['last_run', 'last_status', 'last_message'];

    private const CONNECTION = ['remote', 'host', 'port', 'username', 'bucket'];

    public const FREQUENCIES = ['off', 'daily', 'weekly', 'monthly'];

    private const ENCRYPTED = 'enc:';

    public static function defaults(): array
    {
        return [
            'frequency' => 'daily',
            'time' => '02:30',
            'keep_local' => 5,
            'include_uploads' => true,
            'include_extensions' => false,
            'remote' => 'none',
            'host' => '',
            'port' => null,
            'username' => '',
            'password' => '',
            'path' => '/qalam-backups',
            'passive' => true,
            'ftps' => true,
            'host_key' => '',
            'bucket' => '',
            'region' => '',
            'keep_remote' => 10,
            'notify_failure' => true,
            'last_run' => null,
            'last_status' => null,
            'last_message' => null,
        ];
    }

    /** The settings with the remote password decrypted. */
    public static function get(): array
    {
        $config = self::stored();
        $config['password'] = self::decrypt((string) $config['password']);

        return $config;
    }

    public static function hasPassword(): bool
    {
        return (string) self::stored()['password'] !== '';
    }

    /**
     * A blank password keeps the saved one; a new one is stored encrypted. Changing the remote, host, port,
     * user or bucket drops the saved password unless a new one is given, so a password is never sent to a
     * different server. The last-run status is kept apart, so a backup run does not empty the page cache.
     */
    public static function save(array $values): void
    {
        $values = array_intersect_key($values, self::defaults());
        $status = array_intersect_key($values, array_flip(self::STATUS));
        $values = array_diff_key($values, $status);

        if ($status !== []) {
            app(Settings::class)->set(self::STATUS_KEY, array_replace(self::status(), $status));
        }

        if ($values === []) {
            return;
        }

        if (array_key_exists('password', $values)) {
            $password = (string) $values['password'];

            if (trim($password) === '') {
                unset($values['password']);
            } else {
                $values['password'] = self::encrypt($password);
            }
        }

        $stored = self::stored();
        $merged = array_replace($stored, $values);

        $moved = array_filter(self::CONNECTION, fn (string $key) => (string) $merged[$key] !== (string) $stored[$key]) !== [];

        if ($moved && ! array_key_exists('password', $values)) {
            $merged['password'] = '';
        }

        if ($moved && ! array_key_exists('host_key', $values)) {
            $merged['host_key'] = '';
        }

        if ((string) $merged['password'] !== '' && ! str_starts_with((string) $merged['password'], self::ENCRYPTED)) {
            $merged['password'] = self::encrypt((string) $merged['password']);
        }

        app(Settings::class)->set(self::KEY, array_diff_key($merged, array_flip(self::STATUS)));
    }

    /** The site time zone from the date settings, so "02:30" means 02:30 local time. */
    public static function timezone(): string
    {
        try {
            $timezone = (string) app(Settings::class)->get('datetime.timezone', 'Asia/Riyadh');
        } catch (Throwable) {
            $timezone = '';
        }

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Asia/Riyadh';
    }

    private static function stored(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);
        $stored = is_array($stored) ? array_diff_key(array_intersect_key($stored, self::defaults()), array_flip(self::STATUS)) : [];

        return array_replace(self::defaults(), $stored, self::status());
    }

    private static function status(): array
    {
        $status = app(Settings::class)->get(self::STATUS_KEY, []);

        return array_intersect_key(is_array($status) ? $status : [], array_flip(self::STATUS));
    }

    private static function encrypt(string $value): string
    {
        return self::ENCRYPTED.Crypt::encryptString($value);
    }

    private static function decrypt(string $value): string
    {
        if (! str_starts_with($value, self::ENCRYPTED)) {
            return '';
        }

        try {
            return Crypt::decryptString(substr($value, strlen(self::ENCRYPTED)));
        } catch (Throwable) {
            return '';
        }
    }
}
