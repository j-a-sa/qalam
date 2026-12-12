<?php

namespace QalamSmtp;

use App\Core\Settings\Settings;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use QalamSmtp\Models\OAuthAccount;
use Throwable;

/**
 * Sign-in to Gmail / Google Workspace and Microsoft 365 with the site owner's own OAuth app. The refresh
 * token is stored encrypted; access tokens are cached (encrypted) until shortly before they expire.
 */
final class OAuth
{
    public const SESSION = 'qalam_smtp_oauth';

    public const SETTING = 'qalam-smtp.oauth';

    public const PORT = 587;

    public const ROUTE = 'qalam-smtp.oauth';

    private const LIFETIME = 600;

    private const EARLY = 300;

    /** @return array<string, array{label: string, preset: string, host: string, scope: string}> */
    public static function providers(): array
    {
        return [
            'google' => ['label' => 'Google', 'preset' => 'gmail_oauth', 'host' => 'smtp.gmail.com', 'scope' => 'https://mail.google.com/'],
            'microsoft' => ['label' => 'Microsoft', 'preset' => 'outlook_oauth', 'host' => 'smtp.office365.com', 'scope' => 'https://outlook.office.com/SMTP.Send offline_access'],
        ];
    }

    /** @return array{label: string, preset: string, host: string, scope: string}|null */
    public static function provider(?string $key): ?array
    {
        return self::providers()[(string) $key] ?? null;
    }

    public static function tenant(?string $tenant): string
    {
        $tenant = trim((string) $tenant);

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,99}$/', $tenant) ? $tenant : 'common';
    }

    public static function authorizeEndpoint(string $provider, ?string $tenant = null): string
    {
        return $provider === 'google'
            ? 'https://accounts.google.com/o/oauth2/v2/auth'
            : 'https://login.microsoftonline.com/'.self::tenant($tenant).'/oauth2/v2.0/authorize';
    }

    public static function tokenEndpoint(string $provider, ?string $tenant = null): string
    {
        return $provider === 'google'
            ? 'https://oauth2.googleapis.com/token'
            : 'https://login.microsoftonline.com/'.self::tenant($tenant).'/oauth2/v2.0/token';
    }

    /** The exact address to register as the redirect URI in Google Cloud or Azure. */
    public static function redirectUri(): string
    {
        return route(Filament::getPanel('admin')->generateRouteName('pages.'.self::ROUTE));
    }

    /**
     * Starts the sign-in: remembers the client details in the session (the secret encrypted) and returns the
     * provider's consent URL. Nothing is saved until the callback succeeds.
     *
     * @param  array{provider: string, email: string, client_id: string, client_secret: string, tenant?: ?string}  $client
     */
    public static function start(array $client, int $userId): string
    {
        $provider = self::provider($client['provider']) ?? throw new OAuthException(__('qalam-smtp::messages.oauth_not_connected'));
        $nonce = Str::random(40);
        $verifier = Str::random(64);
        $tenant = $client['provider'] === 'microsoft' ? self::tenant($client['tenant'] ?? null) : null;

        session()->put(self::SESSION, [
            'nonce' => $nonce,
            'verifier' => $verifier,
            'user' => $userId,
            'provider' => $client['provider'],
            'email' => $client['email'],
            'client_id' => $client['client_id'],
            'client_secret' => Crypt::encryptString($client['client_secret']),
            'tenant' => $tenant,
            'at' => time(),
        ]);

        $params = [
            'client_id' => $client['client_id'],
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => $provider['scope'],
            'state' => self::state($nonce, $userId, $client['provider']),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'login_hint' => $client['email'],
        ] + ($client['provider'] === 'google'
            ? ['access_type' => 'offline', 'prompt' => 'consent']
            : ['response_mode' => 'query', 'prompt' => 'select_account']);

        return self::authorizeEndpoint($client['provider'], $tenant).'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * The state sent to the provider: the one-time nonce kept in this session, signed with the app key together
     * with the admin user and the provider.
     */
    public static function state(string $nonce, int $userId, string $provider): string
    {
        return $nonce.'.'.hash_hmac('sha256', implode('|', ['qalam-smtp-oauth', $nonce, $userId, $provider]), (string) config('app.key'));
    }

    /** Finishes the sign-in. Returns null when the mailbox is connected, otherwise a message key. */
    public static function complete(Request $request, int $userId): ?string
    {
        $flow = $request->session()->pull(self::SESSION);

        if (! is_array($flow) || ! isset($flow['nonce'], $flow['verifier'], $flow['user'], $flow['provider'], $flow['at']) || (int) $flow['user'] !== $userId || time() - (int) $flow['at'] > self::LIFETIME) {
            return 'oauth_expired';
        }

        $provider = self::provider((string) $flow['provider']);
        $state = $request->query('state');

        if ($provider === null || ! is_string($state) || ! hash_equals(self::state((string) $flow['nonce'], $userId, (string) $flow['provider']), $state)) {
            return 'oauth_expired';
        }

        $code = $request->query('code');

        if ($request->query('error') !== null || ! is_string($code) || $code === '') {
            return 'oauth_cancelled';
        }

        try {
            $secret = Crypt::decryptString((string) $flow['client_secret']);
            $response = Http::asForm()->acceptJson()->timeout(20)->post(self::tokenEndpoint((string) $flow['provider'], $flow['tenant'] ?? null), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::redirectUri(),
                'client_id' => (string) $flow['client_id'],
                'client_secret' => $secret,
                'code_verifier' => (string) $flow['verifier'],
            ] + ($flow['provider'] === 'microsoft' ? ['scope' => $provider['scope']] : []));
        } catch (Throwable) {
            return 'oauth_exchange_failed';
        }

        $refresh = $response->json('refresh_token');

        if (! $response->successful() || ! is_string($refresh) || $refresh === '') {
            return 'oauth_exchange_failed';
        }

        self::forget();
        OAuthAccount::query()->delete();

        $account = OAuthAccount::query()->create([
            'provider' => (string) $flow['provider'],
            'email' => (string) $flow['email'],
            'client_id' => (string) $flow['client_id'],
            'client_secret' => $secret,
            'tenant' => $flow['tenant'] ?? null,
            'refresh_token' => $refresh,
            'connected_at' => now(),
        ]);

        self::remember($account, $response);
        self::use($account);

        return null;
    }

    /** Points the site's mail settings at the provider's SMTP server and turns on XOAUTH2 sending. */
    public static function use(OAuthAccount $account): void
    {
        $provider = self::provider($account->provider) ?? throw new OAuthException(__('qalam-smtp::messages.oauth_not_connected'));

        app(Settings::class)->setMany([
            'mail.mailer' => 'smtp',
            'mail.host' => $provider['host'],
            'mail.port' => self::PORT,
            'mail.encryption' => 'tls',
            'mail.username' => $account->email,
            self::SETTING => $account->provider,
        ]);
    }

    public static function disconnect(): void
    {
        self::forget();
        OAuthAccount::query()->delete();
        app(Settings::class)->set(self::SETTING, null);
    }

    /** Whether the site sends through the connected mailbox (the mail settings still point at its server). */
    public static function active(): bool
    {
        if (config('qalam.demo.enabled')) {
            return false;
        }

        $settings = app(Settings::class);
        $provider = self::provider((string) $settings->get(self::SETTING));

        return $provider !== null && $settings->get('mail.mailer') === 'smtp' && $settings->get('mail.host') === $provider['host'];
    }

    public static function apply(): void
    {
        config(['mail.mailers.'.OAuthTransport::NAME => ['transport' => OAuthTransport::NAME]]);

        if (self::active()) {
            config(['mail.default' => OAuthTransport::NAME]);
        }
    }

    /** A valid access token: the cached one, or a fresh one from the refresh token. */
    public static function accessToken(?OAuthAccount $account = null): string
    {
        $account ??= OAuthAccount::current();

        if (! $account?->connected()) {
            throw new OAuthException(__('qalam-smtp::messages.oauth_not_connected'));
        }

        $cached = Cache::get(self::cacheKey($account));

        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                Cache::forget(self::cacheKey($account));
            }
        }

        return self::refresh($account);
    }

    public static function refresh(OAuthAccount $account): string
    {
        $provider = self::provider($account->provider) ?? throw new OAuthException(__('qalam-smtp::messages.oauth_not_connected'));

        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->post(self::tokenEndpoint($account->provider, $account->tenant), [
                'grant_type' => 'refresh_token',
                'refresh_token' => (string) $account->refresh_token,
                'client_id' => $account->client_id,
                'client_secret' => $account->client_secret,
            ] + ($account->provider === 'microsoft' ? ['scope' => $provider['scope']] : []));
        } catch (Throwable) {
            throw self::failed($account, 'network');
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            $reason = $response->json('error');

            throw self::failed($account, is_string($reason) && preg_match('/^[a-z_]{1,60}$/', $reason) ? $reason : 'http_'.$response->status());
        }

        $rotated = $response->json('refresh_token');
        $account->forceFill(['error' => null, 'error_at' => null]);

        if (is_string($rotated) && $rotated !== '' && $rotated !== $account->refresh_token) {
            $account->refresh_token = $rotated;
        }

        $account->save();
        self::remember($account, $response);

        return $token;
    }

    private static function failed(OAuthAccount $account, string $reason): OAuthException
    {
        $label = self::provider($account->provider)['label'] ?? $account->provider;
        $message = $reason === 'invalid_grant'
            ? __('qalam-smtp::messages.oauth_revoked', ['provider' => $label])
            : __('qalam-smtp::messages.oauth_refresh_failed', ['provider' => $label, 'reason' => $reason]);

        $account->forceFill(['error' => $message, 'error_at' => now()])->save();
        Cache::forget(self::cacheKey($account));

        return new OAuthException($message);
    }

    private static function remember(OAuthAccount $account, Response $response): void
    {
        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            return;
        }

        $expires = (int) $response->json('expires_in');
        $ttl = $expires > 0 ? max(30, $expires - self::EARLY) : 3600 - self::EARLY;

        Cache::put(self::cacheKey($account), Crypt::encryptString($token), $ttl);
    }

    private static function forget(): void
    {
        foreach (OAuthAccount::query()->get() as $account) {
            Cache::forget(self::cacheKey($account));
        }
    }

    private static function cacheKey(OAuthAccount $account): string
    {
        return 'qalam-smtp.oauth.token.'.$account->id.'.'.($account->connected_at?->timestamp ?? 0);
    }
}
