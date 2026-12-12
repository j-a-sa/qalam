<?php

declare(strict_types=1);

namespace App\Api\Webhooks;

use RuntimeException;

/** Webhooks go to public addresses only, pinned to the address that was checked, unless QALAM_WEBHOOKS_ALLOW_PRIVATE is set. */
final class UrlGuard
{
    public static function valid(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && isset($parts['scheme'], $parts['host']) && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    public static function resolve(string $url): ?string
    {
        if (! self::valid($url)) {
            throw new RuntimeException(__('api.webhooks.invalid_url'));
        }

        if (config('qalam.webhooks_allow_private')) {
            return null;
        }

        $parts = parse_url($url);
        $host = trim(strtolower((string) $parts['host']), '[]');
        $port = (int) ($parts['port'] ?? (strtolower((string) $parts['scheme']) === 'https' ? 443 : 80));
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::lookup($host);

        if ($ips === []) {
            throw new RuntimeException(__('api.webhooks.unresolved'));
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException(__('api.webhooks.private_address'));
            }
        }

        return $host.':'.$port.':'.(str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0]);
    }

    private static function lookup(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records)));
    }
}
