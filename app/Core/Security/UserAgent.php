<?php

declare(strict_types=1);

namespace App\Core\Security;

/** A short, readable name for a browser string: "Chrome on Windows". */
final class UserAgent
{
    private const BROWSERS = ['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser/' => 'Samsung Internet', 'Firefox/' => 'Firefox', 'FxiOS/' => 'Firefox', 'CriOS/' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'];

    private const SYSTEMS = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'];

    public static function describe(?string $agent): string
    {
        $agent = (string) $agent;

        if ($agent === '') {
            return __('security.devices.unknown');
        }

        $browser = self::first(self::BROWSERS, $agent);
        $system = self::first(self::SYSTEMS, $agent);

        return match (true) {
            $browser !== null && $system !== null => __('security.devices.browser_on', ['browser' => $browser, 'system' => $system]),
            $browser !== null => $browser,
            $system !== null => $system,
            default => mb_substr($agent, 0, 60),
        };
    }

    private static function first(array $map, string $agent): ?string
    {
        foreach ($map as $needle => $name) {
            if (str_contains($agent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
