<?php

namespace QalamSecurity;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * A small web application firewall. It looks for well-known attack patterns (SQL injection, script
 * injection, path traversal, command injection), vulnerability scanners and probes for WordPress
 * logins or leaked files, in the address and, for public forms, in the submitted values. The
 * dashboard and its Livewire requests, and payment webhooks, are left alone. An address that trips
 * the rules repeatedly is banned for an hour, unless it cannot be told apart from other visitors
 * (a private address, or a proxy Qalam is not set to trust) or the hit came from another site's page.
 */
final class Firewall
{
    public const BAN_HITS = 10;

    public const BAN_MINUTES = 60;

    /** @return array<string, string> rule => pattern, checked against the decoded address */
    public static function addressRules(): array
    {
        return self::bodyRules() + [
            'xss' => '/(<\s*script\b|\bon(error|load|mouseover|focus|toggle)\s*=|<\s*(iframe|svg|object|embed)\b)/i',
            'remote' => '/\b(wget|curl)\s+https?:\/\//i',
        ];
    }

    /** @return array<string, string> rule => pattern, also checked against submitted form values */
    public static function bodyRules(): array
    {
        return [
            'sqli' => '/(\bunion\b[\s\/\*\(]+(all[\s\/\*]+)?select\b|\binformation_schema\b|\b(sleep|benchmark|pg_sleep)\s*\(\s*\d+\s*[,)]|\b(and|or)\b\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+[\'"]?\s*(--|#|\/\*)|;\s*(drop|truncate|alter)\s+table\b|\bload_file\s*\(|\binto\s+(out|dump)file\b)/i',
            'traversal' => '/((\.\.[\/\x5c]){2,}|\/etc\/(passwd|shadow)|\bwin\.ini\b|\b(php|data|expect|phar|zip):\/\/)/i',
            'rce' => '/(\b(system|passthru|shell_exec|proc_open|popen|pcntl_exec|base64_decode|eval)\s*\(\s*[\'"$]|\$\{jndi:|<\?php\s)/i',
        ];
    }

    public static function scanners(): string
    {
        return '/(sqlmap|nikto|nmap|masscan|wpscan|acunetix|nessus|dirbuster|gobuster|zgrab|nuclei|havij|netsparker|jorgee)/i';
    }

    public static function probes(): string
    {
        return '#^/(wp-login\.php|wp-admin(/|$)|wp-config|xmlrpc\.php|\.env($|\.)|\.git/|\.aws/|phpmyadmin|pma/|vendor/phpunit|cgi-bin/|boaform/|server-status)#i';
    }

    /** The dashboard, Livewire (whatever its hashed prefix), webhooks and the theme preview. */
    public static function skipped(Request $request): bool
    {
        $path = ltrim($request->path(), '/');

        return $path === 'admin' || str_starts_with($path, 'admin/') || str_starts_with($path, 'livewire')
            || str_starts_with($path, 'payments/webhook/') || $path === 'qalam-preview';
    }

    /** The rule this request breaks, or null. */
    public static function check(Request $request): ?string
    {
        if (self::skipped($request)) {
            return null;
        }

        $path = '/'.ltrim(self::decode($request->getPathInfo()), '/');

        if (preg_match(self::probes(), $path)) {
            return 'probe';
        }

        if (preg_match(self::scanners(), (string) $request->userAgent())) {
            return 'scanner';
        }

        $address = $path.'?'.self::decode((string) $request->getQueryString());

        foreach (self::addressRules() as $rule => $pattern) {
            if (preg_match($pattern, $address)) {
                return $rule;
            }
        }

        if ($request->isMethod('POST')) {
            foreach (self::values($request->request->all()) as $value) {
                foreach (self::bodyRules() as $rule => $pattern) {
                    if (preg_match($pattern, $value)) {
                        return $rule;
                    }
                }
            }
        }

        return null;
    }

    public static function banned(string $ip): bool
    {
        return $ip !== '' && Cache::has('qalam-firewall-ban:'.sha1($ip));
    }

    /**
     * Whether hits may count towards a ban for this request: a public address that is the visitor's
     * own (not a proxy in front of Qalam that it does not trust), and not a request another site's
     * page made the visitor's browser send.
     */
    public static function bannable(Request $request): bool
    {
        $ip = (string) $request->ip();

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $forwarded = $request->headers->has('CF-Connecting-IP') || $request->headers->has('X-Forwarded-For');

        if ($forwarded && $ip === (string) $request->server('REMOTE_ADDR')) {
            return false;
        }

        $site = strtolower((string) $request->headers->get('Sec-Fetch-Site'));
        $dest = strtolower((string) $request->headers->get('Sec-Fetch-Dest'));

        return ! ($site === 'cross-site' && $dest !== '' && $dest !== 'document');
    }

    /** Counts a hit; the tenth within ten minutes bans the address for an hour. */
    public static function hit(Request $request, string $rule): void
    {
        $ip = (string) $request->ip();

        if ($ip !== '' && Cache::add('qalam-firewall-log:'.sha1($ip.$rule), 1, now()->addMinute())) {
            Cache::add('qalam-firewall-log-minute', 0, now()->addMinute());

            if ((int) Cache::increment('qalam-firewall-log-minute') <= 30) {
                \App\Core\Audit\Audit::record('security.firewall', null, ['rule' => $rule]);
            }
        }

        if ($ip === '' || ! self::bannable($request)) {
            return;
        }

        $key = 'qalam-firewall-hits:'.sha1($ip);
        Cache::add($key, 0, now()->addMinutes(10));
        $hits = (int) Cache::increment($key);

        if ($hits >= self::BAN_HITS && Cache::add('qalam-firewall-ban:'.sha1($ip), 1, now()->addMinutes(self::BAN_MINUTES))) {
            \App\Core\Audit\Audit::record('security.firewall_ban', null, ['ip' => $ip]);
        }
    }

    private static function decode(string $value): string
    {
        for ($i = 0; $i < 3; $i++) {
            $decoded = rawurldecode(str_replace('+', ' ', $value));

            if ($decoded === $value) {
                break;
            }

            $value = $decoded;
        }

        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @return list<string> every scalar value of a nested input array, at most 200 of them, passwords left out */
    private static function values(array $input): array
    {
        $out = [];

        array_walk_recursive($input, function ($value, $key) use (&$out) {
            if (count($out) < 200 && is_string($value) && $value !== '' && ! in_array($key, ['_token', '_t'], true) && ! preg_match('/pass/i', (string) $key)) {
                $out[] = mb_substr($value, 0, 20000);
            }
        });

        return $out;
    }
}
