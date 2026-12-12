<?php

namespace QalamSecurity;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use QalamSecurity\Models\TrafficEntry;
use Throwable;

/**
 * Live traffic: page views (counted by a beacon in the page, so cached pages count too), pages not
 * found, visits from bots and visitors without JavaScript, firewall blocks and sign-ins. Off by default;
 * addresses are shortened before they are stored unless the admin turns that off.
 */
final class Traffic
{
    public static int $maxRows = 50000;

    public const PER_MINUTE = 120;

    public const RECORDED = 'qalam-security.traffic';

    public const MARKER = 'data-qalam-traffic';

    public static function enabled(): bool
    {
        return (bool) Config::get()['live_traffic'];
    }

    public static function record(string $kind, Request $request, int $status, ?string $path = null, ?string $referrer = null): void
    {
        if (! self::enabled() || $request->attributes->get(self::RECORDED)) {
            return;
        }

        $request->attributes->set(self::RECORDED, true);
        $ip = (string) $request->ip();
        $key = 'qalam-traffic:'.sha1($ip);

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            return;
        }

        RateLimiter::hit($key, 60);
        $agent = (string) $request->userAgent();

        try {
            TrafficEntry::query()->create([
                'kind' => $kind,
                'path' => mb_substr($path ?? '/'.ltrim($request->getPathInfo(), '/'), 0, 255),
                'status' => max(0, min(999, $status)),
                'ip' => $ip === '' ? null : (Config::get()['anonymize_ip'] ? self::anonymize($ip) : $ip),
                'user_agent' => mb_substr($agent, 0, 255) ?: null,
                'referrer' => $referrer !== null && $referrer !== '' ? mb_substr($referrer, 0, 255) : null,
                'user_id' => self::userId(),
                'is_bot' => self::bot($agent),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function bot(string $agent): bool
    {
        return trim($agent) === ''
            || (bool) preg_match('/(bot|crawl|spider|slurp|curl|wget|python|httpclient|okhttp|go-http|java\/|libwww|perl|ruby|php\/|headless|phantomjs|facebookexternalhit|scrapy|axios|node-fetch|lighthouse|uptime|monitor|preview|feedfetcher|validator)/i', $agent)
            || (bool) preg_match(Firewall::scanners(), $agent);
    }

    /** The last IPv4 octet, or the last 80 bits of an IPv6 address, set to zero. */
    public static function anonymize(string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return mb_substr($ip, 0, 45);
        }

        $keep = strlen($packed) === 4 ? 3 : 6;

        return (string) inet_ntop(substr($packed, 0, $keep).str_repeat("\0", strlen($packed) - $keep));
    }

    /** The rule that blocks the address a row shows: a shortened address blocks its whole range. */
    public static function blockRule(string $ip): ?string
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        if (strlen($packed) === 4) {
            return str_ends_with($packed, "\0") ? $ip.'/24' : $ip;
        }

        return substr($packed, 6) === str_repeat("\0", 10) ? $ip.'/48' : $ip;
    }

    public static function script(): string
    {
        if (! self::enabled() || Firewall::skipped(request())) {
            return '';
        }

        $url = json_encode(url('/qalam-security/traffic'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        return '<script nonce="'.\App\Core\Security\Csp::nonce().'" '.self::MARKER.'>(function(){try{if(navigator.sendBeacon){navigator.sendBeacon('.$url.',JSON.stringify({p:location.pathname,r:document.referrer}))}}catch(e){}})();</script>';
    }

    public static function strip(string $html): string
    {
        return (string) preg_replace('#<script[^>]* '.self::MARKER.'>.*?</script>#s', '', $html);
    }

    public static function prune(): void
    {
        $days = max(1, min(30, (int) Config::get()['traffic_days']));
        TrafficEntry::query()->where('created_at', '<', now()->subDays($days))->delete();
        $cutoff = TrafficEntry::query()->orderByDesc('id')->skip(self::$maxRows)->value('id');

        if ($cutoff !== null) {
            TrafficEntry::query()->where('id', '<=', $cutoff)->delete();
        }
    }

    private static function userId(): ?int
    {
        try {
            $id = auth()->id();
        } catch (Throwable) {
            return null;
        }

        return is_numeric($id) ? (int) $id : null;
    }
}
