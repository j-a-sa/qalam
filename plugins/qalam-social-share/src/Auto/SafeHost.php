<?php

namespace QalamSocialShare\Auto;

use Closure;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Vets the two addresses an admin types in (the Mastodon server and the webhook) against SSRF: HTTPS
 * only, no credentials, and every address the host resolves to must be public. The address that was
 * checked is then pinned for the connection, so a second DNS answer cannot point it somewhere else.
 */
final class SafeHost
{
    public const MAX_BYTES = 1048576;

    private const BLOCKED = ['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '64:ff9b::/96', '64:ff9b:1::/48', '2002::/16', '2001::/32', 'fec0::/10'];

    private static ?Closure $resolver = null;

    /** Replaces DNS resolution (tests). */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    public static function allowed(string $url): bool
    {
        return self::target($url) !== null;
    }

    /**
     * The address to call, rebuilt from the parts that were checked so the HTTP client cannot read the
     * typed text differently. Only port 443 is accepted.
     *
     * @return array{host: string, port: int, ip: string, url: string}|null
     */
    public static function target(string $url): ?array
    {
        if (preg_match('/[\s\x00-\x1F\x7F\\\\]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return null;
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));
        $literal = filter_var($host, FILTER_VALIDATE_IP) !== false;

        if (! $literal && ! preg_match('/^[a-z0-9]([a-z0-9\-.]{0,251}[a-z0-9])?$/', $host)) {
            return null;
        }

        $ips = $literal ? [$host] : self::resolve($host);

        if ($ips === []) {
            return null;
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || IpUtils::checkIp($ip, self::BLOCKED)) {
                return null;
            }
        }

        $path = (string) ($parts['path'] ?? '/');
        $rebuilt = 'https://'.(str_contains($host, ':') ? '['.$host.']' : $host).($path !== '' ? $path : '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        return ['host' => $host, 'port' => 443, 'ip' => $ips[0], 'url' => $rebuilt];
    }

    /**
     * Guzzle options that connect to the checked address only: no redirects, no proxy, and an answer
     * larger than MAX_BYTES is cut off instead of buffered.
     *
     * @param  array{host: string, port: int, ip: string}  $target
     */
    public static function pin(array $target): array
    {
        $ip = str_contains($target['ip'], ':') ? '['.$target['ip'].']' : $target['ip'];

        return [
            'allow_redirects' => false,
            'proxy' => '',
            'on_headers' => function ($response) {
                if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                    throw new RuntimeException('Response too large');
                }
            },
            'curl' => [
                CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$ip],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_NOPROGRESS => false,
                CURLOPT_XFERINFOFUNCTION => fn ($handle, $downloadTotal, $downloaded) => $downloadTotal > self::MAX_BYTES || $downloaded > self::MAX_BYTES ? 1 : 0,
            ],
        ];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return array_values(array_filter((array) (self::$resolver)($host), fn ($ip) => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP)));
        }

        $ips = [];

        foreach ([DNS_A, DNS_AAAA] as $type) {
            foreach ((array) @dns_get_record($host, $type) as $record) {
                $ips[] = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
            }
        }

        return array_values(array_filter($ips));
    }
}
