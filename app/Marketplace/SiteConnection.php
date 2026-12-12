<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Core\Settings\Settings;
use App\Domain\SiteHost;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class SiteConnection
{
    public const TOKEN = 'market.site_token';

    public const CONNECTION = 'market.connection';

    public const PENDING = 'market.pending_connection';

    public function __construct(private readonly Settings $settings) {}

    public function connected(): bool
    {
        return is_string($this->settings->get(self::TOKEN)) && $this->settings->get(self::TOKEN) !== '';
    }

    public function connection(): ?array
    {
        if (! $this->connected()) {
            return null;
        }

        $connection = (array) $this->settings->get(self::CONNECTION, []);

        return [
            'account' => is_string($connection['account'] ?? null) ? $connection['account'] : '',
            'connected_at' => is_string($connection['connected_at'] ?? null) ? $connection['connected_at'] : null,
        ];
    }

    public function pending(): ?array
    {
        $pending = $this->settings->get(self::PENDING);

        if (! is_array($pending) || ! is_string($pending['approve_url'] ?? null) || ! is_string($pending['code'] ?? null) || ! is_string($pending['secret'] ?? null)) {
            return null;
        }

        $expires = is_string($pending['expires_at'] ?? null) ? $pending['expires_at'] : null;

        if ($expires !== null && now()->greaterThan($expires)) {
            $this->settings->set(self::PENDING, null);

            return null;
        }

        return ['approve_url' => $pending['approve_url'], 'expires_at' => $expires];
    }

    public function start(): ?string
    {
        $site = MarketClient::siteHash();

        if ($site === null) {
            return 'unreachable';
        }

        try {
            $response = MarketApi::request()->post(MarketApi::url('sites/connect'), [
                'site' => $site,
                'domain' => SiteHost::current(),
                'version' => (string) config('qalam.version'),
            ]);
        } catch (Throwable) {
            return 'unreachable';
        }

        if (! $response->successful()) {
            return 'server';
        }

        $code = $response->json('code');
        $secret = $response->json('secret');
        $approveUrl = $response->json('approve_url');
        $expiresIn = $response->json('expires_in');

        if (! is_string($code) || ! preg_match('/^[A-Za-z0-9_\-]{6,64}$/', $code) || ! is_string($secret) || $secret === '' || strlen($secret) > 255 || ! is_string($approveUrl) || ! self::trustedApproveUrl($approveUrl)) {
            return 'invalid_response';
        }

        $this->settings->set(self::PENDING, [
            'code' => Crypt::encryptString($code),
            'secret' => Crypt::encryptString($secret),
            'approve_url' => $approveUrl,
            'expires_at' => now()->addSeconds(is_int($expiresIn) && $expiresIn > 0 ? min($expiresIn, 86400) : 900)->toIso8601String(),
        ]);

        return null;
    }

    public function claim(): string
    {
        $pending = $this->settings->get(self::PENDING);

        if ($this->pending() === null) {
            return is_array($pending) ? 'expired' : 'none';
        }

        try {
            $code = Crypt::decryptString($pending['code']);
            $secret = Crypt::decryptString($pending['secret']);
        } catch (Throwable) {
            $this->settings->set(self::PENDING, null);

            return 'expired';
        }

        try {
            $response = MarketApi::request()->post(MarketApi::url('sites/connect/'.$code.'/claim'), ['secret' => $secret]);
        } catch (Throwable) {
            return 'unreachable';
        }

        if ($response->status() === 410) {
            $this->settings->set(self::PENDING, null);

            return 'expired';
        }

        if (! $response->successful()) {
            return 'server';
        }

        if ($response->json('status') === 'pending') {
            return 'pending';
        }

        $token = $response->json('token');
        $account = $response->json('account');

        if ($response->json('status') !== 'connected' || ! is_string($token) || ! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return 'invalid_response';
        }

        $this->settings->setMany([
            self::TOKEN => Crypt::encryptString($token),
            self::CONNECTION => [
                'account' => is_string($account) ? mb_substr(trim($account), 0, 120) : '',
                'connected_at' => now()->toIso8601String(),
            ],
            self::PENDING => null,
        ]);

        return 'connected';
    }

    public function cancel(): void
    {
        $this->settings->set(self::PENDING, null);
    }

    public function disconnect(): ?string
    {
        $stored = $this->settings->get(self::TOKEN);

        if (is_string($stored) && $stored !== '') {
            try {
                $token = Crypt::decryptString($stored);
            } catch (Throwable) {
                $token = null;
            }

            if ($token !== null) {
                try {
                    $response = MarketApi::request()->withToken($token)->post(MarketApi::url('sites/disconnect'));
                } catch (Throwable) {
                    return 'unreachable';
                }

                if ($response->serverError()) {
                    return 'server';
                }
            }
        }

        $this->settings->setMany([self::TOKEN => null, self::CONNECTION => null, self::PENDING => null]);

        return null;
    }

    private static function trustedApproveUrl(string $url): bool
    {
        if (strlen($url) > 500) {
            return false;
        }

        if (MarketApi::trustedDownload($url)) {
            return true;
        }

        $parts = parse_url($url);
        $market = parse_url((string) config('qalam.market_url'));

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['port'])
            && strtolower((string) ($parts['host'] ?? '')) !== ''
            && strtolower((string) ($parts['host'] ?? '')) === strtolower((string) ($market['host'] ?? ''));
    }
}
