<?php

namespace QalamSecurity;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Blocks visitors by IP address (single addresses or ranges such as 203.0.113.0/24) and by
 * country. The country comes from Cloudflare's CF-IPCountry header, so country blocking only
 * works on sites behind Cloudflare; without the header nobody is blocked by country.
 */
final class Blocker
{
    /** @return list<string> valid IPv4/IPv6 addresses and CIDR ranges, one per line */
    public static function ips(mixed $text): array
    {
        $lines = is_array($text) ? $text : (preg_split('/[\s,]+/', (string) $text) ?: []);
        $valid = [];

        foreach ($lines as $line) {
            $line = trim((string) $line);
            [$ip, $bits] = array_pad(explode('/', $line, 2), 2, null);

            if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                continue;
            }

            $max = str_contains($ip, ':') ? 128 : 32;

            if ($bits !== null && (! ctype_digit($bits) || (int) $bits < 1 || (int) $bits > $max)) {
                continue;
            }

            $valid[] = $line;
        }

        return array_values(array_unique($valid));
    }

    /** @return list<string> two-letter country codes */
    public static function countries(mixed $value): array
    {
        $codes = is_array($value) ? $value : (preg_split('/[\s,]+/', (string) $value) ?: []);

        return array_values(array_unique(array_filter(array_map(fn ($c) => strtoupper(trim((string) $c)), $codes), fn (string $c) => (bool) preg_match('/^[A-Z]{2}$/', $c) && ! in_array($c, ['XX', 'T1'], true))));
    }

    public static function country(Request $request): ?string
    {
        $code = strtoupper(trim((string) $request->headers->get('CF-IPCountry')));

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }

    /** Why this request is blocked ("ip" or "country"), or null. */
    public static function reason(Request $request, ?array $config = null): ?string
    {
        $config ??= Config::get();
        $ip = (string) $request->ip();
        $ips = self::ips($config['blocked_ips'] ?? '');

        if ($ips !== [] && $ip !== '' && IpUtils::checkIp($ip, $ips)) {
            return 'ip';
        }

        $countries = self::countries($config['blocked_countries'] ?? []);
        $country = $countries === [] ? null : self::country($request);

        return $country !== null && in_array($country, $countries, true) ? 'country' : null;
    }
}
