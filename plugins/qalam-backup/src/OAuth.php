<?php

namespace QalamBackup;

use Illuminate\Support\Str;
use QalamBackup\Remote\Dropbox;
use QalamBackup\Remote\GoogleDrive;
use QalamBackup\Remote\OAuthRemote;
use QalamBackup\Remote\OneDrive;
use RuntimeException;

/**
 * Connecting a cloud drive with the site owner's own OAuth app. The `state` sent to the provider is
 * signed with the app key and names the provider, the administrator and a one-time nonce; the nonce
 * and the PKCE verifier stay in this session, so the callback only works for the same administrator
 * in the same session, once, within ten minutes.
 */
final class OAuth
{
    public const SESSION = 'qalam_backup_oauth';

    public const LIFETIME = 600;

    /** @return array<string, class-string<OAuthRemote>> */
    public static function providers(): array
    {
        return ['gdrive' => GoogleDrive::class, 'dropbox' => Dropbox::class, 'onedrive' => OneDrive::class];
    }

    /** The provider's remote for Qalam's backups; it refuses to work until this site is connected to that provider. */
    public static function remote(string $provider): OAuthRemote
    {
        $config = Config::get();
        $class = self::providers()[$provider];

        if ($config['remote'] !== $provider) {
            throw new RuntimeException(__('qalam-backup::messages.oauth_not_connected', ['provider' => $class::label()]));
        }

        return new $class($config);
    }

    public static function redirectUri(): string
    {
        return route('qalam-backup.oauth.callback');
    }

    /** Starts the flow for the saved provider and returns the provider's consent URL. */
    public static function start(array $config, int|string $userId): string
    {
        $class = self::providers()[$config['remote']] ?? null;

        if ($class === null || trim((string) $config['username']) === '' || (string) $config['password'] === '') {
            throw new RuntimeException(__('qalam-backup::messages.oauth_missing_app'));
        }

        $flow = ['provider' => $config['remote'], 'user' => (string) $userId, 'nonce' => Str::random(40), 'verifier' => Str::random(64), 'at' => time()];
        session()->put(self::SESSION, $flow);

        return $class::authorizationUrl($config, self::redirectUri(), self::state($flow), $flow['verifier']);
    }

    public static function state(array $flow): string
    {
        $payload = rtrim(strtr(base64_encode((string) json_encode([$flow['provider'], (string) $flow['user'], $flow['nonce'], (int) $flow['at']])), '+/', '-_'), '=');

        return $payload.'.'.self::signature($payload);
    }

    /** The flow this state belongs to, if it is genuine, unexpired and for this administrator and session. */
    public static function verify(mixed $state, mixed $flow, int|string $userId): ?array
    {
        if (! is_string($state) || ! is_array($flow) || ! isset($flow['provider'], $flow['user'], $flow['nonce'], $flow['verifier'], $flow['at']) || substr_count($state, '.') !== 1) {
            return null;
        }

        [$payload, $signature] = explode('.', $state);

        if (! hash_equals(self::signature($payload), $signature)) {
            return null;
        }

        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/'), true), true);

        if (! is_array($data) || count($data) !== 4) {
            return null;
        }

        [$provider, $user, $nonce, $at] = $data;
        $valid = $provider === $flow['provider']
            && hash_equals((string) $flow['user'], (string) $user)
            && hash_equals((string) $userId, (string) $user)
            && hash_equals((string) $flow['nonce'], (string) $nonce)
            && (int) $at === (int) $flow['at']
            && time() - (int) $at <= self::LIFETIME
            && isset(self::providers()[$provider]);

        return $valid ? $flow : null;
    }

    /** Swaps the code for a refresh token and stores it encrypted for the provider and client ID. */
    public static function finish(array $flow, array $config, string $code): void
    {
        if ($config['remote'] !== $flow['provider']) {
            throw new RuntimeException(__('qalam-backup::messages.oauth_state_invalid'));
        }

        $class = self::providers()[$flow['provider']];
        $token = $class::exchange($config, $code, self::redirectUri(), (string) $flow['verifier']);

        Config::save([
            'oauth_token' => $token,
            'oauth_provider' => $flow['provider'],
            'oauth_client' => (string) $config['username'],
            'oauth_connected_at' => now()->toIso8601String(),
        ]);
    }

    public static function disconnect(): void
    {
        Config::save(['oauth_token' => '', 'oauth_provider' => '', 'oauth_client' => '', 'oauth_connected_at' => null]);
    }

    private static function signature(string $payload): string
    {
        return hash_hmac('sha256', 'qalam-backup-oauth|'.$payload, (string) config('app.key'));
    }
}
