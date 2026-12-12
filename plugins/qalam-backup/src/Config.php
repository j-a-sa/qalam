<?php

namespace QalamBackup;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Crypt;
use Throwable;

final class Config
{
    public const KEY = 'plugin.qalam-backup';

    public const OAUTH = ['gdrive', 'dropbox', 'onedrive'];

    private const ENCRYPTED = 'enc:';

    /** `remote` is the chosen cloud provider; `username` and `password` are the client ID and secret of the site owner's app. */
    public static function defaults(): array
    {
        return [
            'remote' => 'gdrive',
            'username' => '',
            'password' => '',
            'folder' => 'Qalam backups',
            'tenant' => 'common',
            'oauth_token' => '',
            'oauth_provider' => '',
            'oauth_client' => '',
            'oauth_connected_at' => null,
        ];
    }

    /** Settings with the client secret and the OAuth refresh token decrypted. */
    public static function get(): array
    {
        $config = self::stored();
        $config['password'] = self::decrypt((string) $config['password']);
        $config['oauth_token'] = self::decrypt((string) $config['oauth_token']);

        return $config;
    }

    public static function hasPassword(): bool
    {
        return (string) self::stored()['password'] !== '';
    }

    /** Whether the saved refresh token belongs to the chosen cloud provider and client ID. */
    public static function connected(?array $config = null): bool
    {
        $config ??= self::stored();

        return in_array($config['remote'], self::OAUTH, true)
            && (string) $config['oauth_token'] !== ''
            && $config['oauth_provider'] === $config['remote']
            && (string) $config['oauth_client'] === (string) $config['username'];
    }

    /**
     * A blank password keeps the saved one; a new one is stored encrypted. The OAuth refresh token is
     * stored encrypted, and is dropped when the cloud provider or the client ID it was issued for changes.
     * Moving to another provider drops the saved secret unless a new one is given, so one provider's secret
     * is never sent to another.
     */
    public static function save(array $values): void
    {
        $values = array_intersect_key($values, self::defaults());

        if (array_key_exists('oauth_token', $values)) {
            $values['oauth_token'] = (string) $values['oauth_token'] === '' ? '' : self::encrypt((string) $values['oauth_token']);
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

        if ($merged['remote'] !== $stored['remote'] && ! array_key_exists('password', $values)) {
            $merged['password'] = '';
        }

        if ((string) $merged['oauth_token'] !== '' && ! self::connected($merged)) {
            $merged = array_replace($merged, ['oauth_token' => '', 'oauth_provider' => '', 'oauth_client' => '', 'oauth_connected_at' => null]);
        }

        app(Settings::class)->set(self::KEY, $merged);
    }

    private static function stored(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? array_intersect_key($stored, self::defaults()) : []);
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
