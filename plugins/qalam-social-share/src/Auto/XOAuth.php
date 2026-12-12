<?php

namespace QalamSocialShare\Auto;

use Filament\Facades\Filament;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use QalamSocialShare\Auto\Channels\X;
use QalamSocialShare\Models\Account;
use Throwable;

/**
 * Connects the site's X account with the owner's own X app: OAuth 2.0 authorization code with PKCE.
 * The client secret, the access token and the refresh token are stored encrypted on the account. X
 * replaces the refresh token on every use, so renewals are serialized with a lock.
 */
final class XOAuth
{
    public const SESSION = 'qalam_social_share_x';

    public const ROUTE = 'qalam-social-share.x';

    public const AUTHORIZE = 'https://x.com/i/oauth2/authorize';

    public const TOKEN = 'https://api.x.com/2/oauth2/token';

    public const SCOPES = 'tweet.read tweet.write users.read offline.access';

    private const LIFETIME = 600;

    private const EARLY = 120;

    /** The exact address to register as the callback URI in the X developer portal. */
    public static function redirectUri(): string
    {
        return route(Filament::getPanel('admin')->generateRouteName('pages.'.self::ROUTE));
    }

    /** Remembers the app's details in the session (the secret encrypted) and returns X's consent address. */
    public static function start(string $clientId, string $clientSecret, bool $auto, int $userId): string
    {
        $nonce = Str::random(40);
        $verifier = Str::random(64);

        session()->put(self::SESSION, [
            'nonce' => $nonce,
            'verifier' => $verifier,
            'user' => $userId,
            'client_id' => $clientId,
            'client_secret' => Crypt::encryptString($clientSecret),
            'auto' => $auto,
            'at' => time(),
        ]);

        return self::AUTHORIZE.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::redirectUri(),
            'scope' => self::SCOPES,
            'state' => self::state($nonce, $userId),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** The one-time nonce kept in this session, signed with the app key together with the admin user. */
    public static function state(string $nonce, int $userId): string
    {
        return $nonce.'.'.hash_hmac('sha256', implode('|', ['qalam-social-share-x', $nonce, $userId]), (string) config('app.key'));
    }

    /** Finishes the sign-in. Returns null when the account is connected, otherwise a message key. */
    public static function complete(Request $request, int $userId): ?string
    {
        $flow = $request->session()->pull(self::SESSION);

        if (! is_array($flow) || ! isset($flow['nonce'], $flow['verifier'], $flow['user'], $flow['client_id'], $flow['client_secret'], $flow['at']) || (int) $flow['user'] !== $userId || time() - (int) $flow['at'] > self::LIFETIME) {
            return 'oauth_expired';
        }

        $state = $request->query('state');

        if (! is_string($state) || ! hash_equals(self::state((string) $flow['nonce'], $userId), $state)) {
            return 'oauth_expired';
        }

        $code = $request->query('code');

        if ($request->query('error') !== null || ! is_string($code) || $code === '') {
            return 'oauth_cancelled';
        }

        try {
            $secret = Crypt::decryptString((string) $flow['client_secret']);
            $response = self::client((string) $flow['client_id'], $secret)->post(self::TOKEN, [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::redirectUri(),
                'client_id' => (string) $flow['client_id'],
                'code_verifier' => (string) $flow['verifier'],
            ]);
        } catch (Throwable) {
            return 'oauth_exchange_failed';
        }

        $access = $response->json('access_token');
        $refresh = $response->json('refresh_token');

        if (! $response->successful() || ! is_string($access) || $access === '' || ! is_string($refresh) || $refresh === '') {
            return 'oauth_exchange_failed';
        }

        try {
            $me = Http::withHeaders(['User-Agent' => 'Qalam-Social-Share'])->acceptJson()->withToken($access)->connectTimeout(5)->timeout(15)->withoutRedirecting()->get(X::API.'/users/me');
        } catch (Throwable) {
            return 'oauth_exchange_failed';
        }

        $username = $me->json('data.username');

        if (! $me->successful() || ! is_string($username) || ! preg_match('/^\w{1,15}$/', $username)) {
            return 'oauth_profile_failed';
        }

        $account = Account::for('x') ?? new Account(['network' => 'x']);
        $account->settings = ['client_id' => (string) $flow['client_id'], 'username' => $username, 'user_id' => Text::plain($me->json('data.id'), 40)];
        $account->secrets = ['client_secret' => $secret, 'access_token' => $access, 'refresh_token' => $refresh];
        $account->fill([
            'name' => '@'.$username,
            'auto' => (bool) ($flow['auto'] ?? true),
            'status' => Account::CONNECTED,
            'error' => null,
            'error_at' => null,
            'token_expires_at' => self::expiry($response),
            'connected_at' => now(),
        ])->save();

        return null;
    }

    /** A valid access token: the stored one while it lasts, otherwise a renewed one. */
    public static function accessToken(Account $account): string
    {
        $token = $account->secret('access_token');

        if ($token !== '' && $account->token_expires_at?->isAfter(now()->addSeconds(self::EARLY))) {
            return $token;
        }

        return self::refresh($account);
    }

    public static function refresh(Account $account): string
    {
        $label = (new X)->label();
        $lock = Cache::lock('qalam-social-share.x.refresh', 30);

        try {
            $lock->block(10);
        } catch (Throwable) {
            throw ShareException::retry(__('qalam-social-share::auto.errors.unreachable', ['network' => $label]));
        }

        try {
            $used = $account->secret('refresh_token');
            $account->refresh();

            if ($account->secret('refresh_token') !== $used && $account->secret('access_token') !== '' && $account->token_expires_at?->isAfter(now()->addSeconds(self::EARLY))) {
                return $account->secret('access_token');
            }

            $clientId = (string) $account->option('client_id');
            $refresh = $account->secret('refresh_token');

            if ($clientId === '' || $refresh === '' || $account->secret('client_secret') === '') {
                throw self::revoked($account, $label);
            }

            try {
                $response = self::client($clientId, $account->secret('client_secret'))->post(self::TOKEN, [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refresh,
                    'client_id' => $clientId,
                ]);
            } catch (Throwable) {
                throw ShareException::retry(__('qalam-social-share::auto.errors.unreachable', ['network' => $label]));
            }

            $access = $response->json('access_token');

            if (! $response->successful() || ! is_string($access) || $access === '') {
                if (in_array($response->status(), [400, 401, 403], true)) {
                    throw self::revoked($account, $label);
                }

                throw ShareException::retry('HTTP '.$response->status());
            }

            $rotated = $response->json('refresh_token');
            $account->putSecrets(['access_token' => $access, 'refresh_token' => is_string($rotated) && $rotated !== '' ? $rotated : $refresh]);
            $account->forceFill(['token_expires_at' => self::expiry($response), 'status' => Account::CONNECTED, 'error' => null, 'error_at' => null])->save();

            return $access;
        } finally {
            $lock->release();
        }
    }

    private static function revoked(Account $account, string $label): ShareException
    {
        $message = __('qalam-social-share::auto.errors.revoked', ['network' => $label]);
        $account->needsReconnect($message);

        return ShareException::reconnect($message);
    }

    private static function client(string $clientId, string $secret): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withHeaders(['User-Agent' => 'Qalam-Social-Share'])->asForm()->acceptJson()->withBasicAuth($clientId, $secret)->connectTimeout(5)->timeout(20)->withoutRedirecting();
    }

    private static function expiry(Response $response): \Illuminate\Support\Carbon
    {
        $seconds = (int) $response->json('expires_in');

        return now()->addSeconds($seconds > 0 ? $seconds : 7200);
    }
}
