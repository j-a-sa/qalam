<?php

namespace QalamBackup\Remote;

use App\Core\Backup\Remote\Remote;
use Closure;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use QalamBackup\Config;
use RuntimeException;

/**
 * A cloud drive reached through the provider's REST API with the site owner's own OAuth 2 app.
 * Only the refresh token is stored (encrypted, in the plugin settings); access tokens live in
 * memory for one run and are refreshed when they expire or the provider answers 401.
 */
abstract class OAuthRemote implements Remote
{
    public int $chunkSize = 8388608;

    protected string $folder;

    private ?string $accessToken = null;

    private int $expiresAt = 0;

    public function __construct(protected array $config)
    {
        $this->folder = self::folderPath((string) ($config['folder'] ?? ''));

        if (! Config::connected($config) || (string) $config['password'] === '') {
            throw new RuntimeException(__('qalam-backup::messages.oauth_not_connected', ['provider' => static::label()]));
        }
    }

    abstract public static function label(): string;

    abstract protected static function authorizeEndpoint(array $config): string;

    abstract protected static function tokenEndpoint(array $config): string;

    abstract protected static function authorizeParameters(): array;

    /** Extra fields for the token endpoint (Microsoft wants the scope again). */
    protected static function tokenParameters(): array
    {
        return [];
    }

    /** The provider's consent page for this site's app, with PKCE (S256) and the signed state. */
    public static function authorizationUrl(array $config, string $redirectUri, string $state, string $verifier): string
    {
        $query = array_merge([
            'client_id' => (string) $config['username'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], static::authorizeParameters());

        return static::authorizeEndpoint($config).'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** Swaps an authorization code for a refresh token. */
    public static function exchange(array $config, string $code, string $redirectUri, string $verifier): string
    {
        $response = self::tokenRequest($config, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ]);
        $refresh = (string) $response->json('refresh_token', '');

        if ($refresh === '') {
            throw new RuntimeException(__('qalam-backup::messages.oauth_no_refresh', ['provider' => static::label()]));
        }

        return $refresh;
    }

    /** "Qalam backups" or "Sites/Qalam backups": trimmed, without empty, "." or ".." parts. */
    public static function folderPath(string $folder): string
    {
        $parts = array_filter(array_map('trim', explode('/', str_replace('\\', '/', $folder))), fn ($p) => $p !== '' && $p !== '.' && $p !== '..');

        return $parts === [] ? 'Qalam backups' : implode('/', $parts);
    }

    public function close(): void
    {
        $this->accessToken = null;
    }

    /** Sends an authorised API request, refreshing the access token once if the provider says it expired. */
    protected function api(Closure $send): Response
    {
        $response = $this->attempt(fn () => $send($this->client()));

        if ($response->status() === 401) {
            $this->accessToken = null;
            $response = $this->attempt(fn () => $send($this->client()));
        }

        return $response;
    }

    protected function client(int $timeout = 60): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->connectTimeout(15)->timeout($timeout);
    }

    protected function attempt(Closure $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException|GuzzleException $e) {
            throw new RuntimeException(__('qalam-backup::messages.oauth_unreachable', ['provider' => static::label()]), 0, $e);
        }
    }

    /** A translated error with the provider's own reason and the HTTP status, never a token or URL. */
    protected function failure(string $key, Response $response): RuntimeException
    {
        $reason = static::reason($response);

        return new RuntimeException(__('qalam-backup::messages.'.$key).' '.static::label().': '.($reason !== '' ? $reason.' ' : '').'(HTTP '.$response->status().')');
    }

    protected static function reason(Response $response): string
    {
        $json = $response->json();

        if (! is_array($json)) {
            return '';
        }

        $reason = $json['error_description'] ?? $json['error_summary'] ?? $json['error']['message'] ?? $json['error'] ?? '';

        return is_string($reason) ? mb_substr(trim(preg_replace('~https?://\S+~', '', $reason) ?? ''), 0, 160) : '';
    }

    protected function accessToken(): string
    {
        if ($this->accessToken !== null && time() < $this->expiresAt) {
            return $this->accessToken;
        }

        $response = self::tokenRequest($this->config, ['grant_type' => 'refresh_token', 'refresh_token' => (string) $this->config['oauth_token']]);
        $token = (string) $response->json('access_token', '');

        if ($token === '') {
            throw new RuntimeException(__('qalam-backup::messages.oauth_expired', ['provider' => static::label()]));
        }

        $this->accessToken = $token;
        $this->expiresAt = time() + max(60, (int) $response->json('expires_in', 3600)) - 60;
        $rotated = (string) $response->json('refresh_token', '');

        if ($rotated !== '' && $rotated !== (string) $this->config['oauth_token']) {
            $this->config['oauth_token'] = $rotated;
            Config::save(['oauth_token' => $rotated]);
        }

        return $token;
    }

    protected static function tokenRequest(array $config, array $fields): Response
    {
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(15)->timeout(30)->post(static::tokenEndpoint($config), array_merge($fields, [
                'client_id' => (string) $config['username'],
                'client_secret' => (string) $config['password'],
            ], static::tokenParameters()));
        } catch (ConnectionException|GuzzleException $e) {
            throw new RuntimeException(__('qalam-backup::messages.oauth_unreachable', ['provider' => static::label()]), 0, $e);
        }

        if ($response->status() === 400 || $response->status() === 401) {
            $reason = static::reason($response);

            throw new RuntimeException(__('qalam-backup::messages.oauth_expired', ['provider' => static::label()]).($reason !== '' ? ' ('.$reason.')' : ''));
        }

        if (! $response->successful()) {
            throw new RuntimeException(__('qalam-backup::messages.oauth_unreachable', ['provider' => static::label()]).' (HTTP '.$response->status().')');
        }

        return $response;
    }

}
