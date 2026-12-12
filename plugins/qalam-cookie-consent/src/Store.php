<?php

namespace QalamCookieConsent;

use App\Core\Settings\Settings;

final class Store
{
    public const KEY = 'plugin.qalam-cookie-consent-scan';

    public const BROWSER_LIMIT = 300;

    public const NAME = '/^[A-Za-z0-9!#$%&\'*+\-.^_`|~]{1,128}$/';

    /** @return array{result: ?array, browser: array<string, string>, overrides: array<string, array>} */
    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'result' => is_array($stored['result'] ?? null) ? $stored['result'] : null,
            'browser' => is_array($stored['browser'] ?? null) ? $stored['browser'] : [],
            'overrides' => is_array($stored['overrides'] ?? null) ? $stored['overrides'] : [],
        ];
    }

    private static function put(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }

    public static function saveResult(array $result): void
    {
        self::put(['result' => $result]);
    }

    /**
     * Cookie names an administrator's browser saw. Only new names are written, so browsing the site
     * does not rewrite the settings (and empty the page cache) on every page.
     *
     * @param  list<string>  $names
     */
    public static function seen(array $names): int
    {
        $browser = self::get()['browser'];
        $new = 0;

        foreach (array_unique($names) as $name) {
            if (! is_string($name) || ! preg_match(self::NAME, $name) || isset($browser[$name]) || count($browser) >= self::BROWSER_LIMIT) {
                continue;
            }

            $browser[$name] = now()->toIso8601String();
            $new++;
        }

        if ($new > 0) {
            self::put(['browser' => $browser]);
        }

        return $new;
    }

    public static function override(string $name, array $values): void
    {
        if (! preg_match(self::NAME, $name)) {
            return;
        }

        $overrides = self::get()['overrides'];
        $overrides[$name] = [
            'category' => in_array($values['category'] ?? null, ['necessary', ...Plugin::CATEGORIES], true) ? $values['category'] : 'necessary',
            'provider' => mb_substr(trim((string) ($values['provider'] ?? '')), 0, 120),
            'purpose' => ['ar' => mb_substr(trim((string) ($values['purpose_ar'] ?? '')), 0, 500), 'en' => mb_substr(trim((string) ($values['purpose_en'] ?? '')), 0, 500)],
            'duration' => ['ar' => mb_substr(trim((string) ($values['duration_ar'] ?? '')), 0, 80), 'en' => mb_substr(trim((string) ($values['duration_en'] ?? '')), 0, 80)],
        ];

        self::put(['overrides' => $overrides]);
    }

    public static function forget(string $name): void
    {
        $stored = self::get();
        unset($stored['overrides'][$name], $stored['browser'][$name]);
        self::put(['overrides' => $stored['overrides'], 'browser' => $stored['browser']]);
    }

    /**
     * Every cookie the scan, the browser reports or the banner itself account for, classified by the
     * admin's override first and the catalogue second. Unknown cookies get the category "unclassified".
     *
     * @return list<array{name: string, provider: string, category: string, purpose: array, duration: array, sources: list<string>, overridden: bool}>
     */
    public static function rows(): array
    {
        $stored = self::get();
        $sources = [Plugin::COOKIE => ['banner' => true]];

        foreach ((array) ($stored['result']['cookies'] ?? []) as $cookie) {
            foreach ((array) ($cookie['sources'] ?? []) as $source) {
                $sources[(string) $cookie['name']][(string) $source] = true;
            }
        }

        foreach (array_keys($stored['browser']) as $name) {
            $sources[(string) $name]['browser'] = true;
        }

        $rows = [];

        foreach ($sources as $name => $from) {
            $name = (string) $name;
            $override = $stored['overrides'][$name] ?? null;
            $known = Catalogue::cookie($name);
            $entry = is_array($override) ? $override : $known;

            $rows[] = [
                'name' => $name,
                'provider' => (string) (($entry['provider'] ?? '') !== '' ? $entry['provider'] : ($known['provider'] ?? '')),
                'category' => (string) ($entry['category'] ?? 'unclassified'),
                'purpose' => (array) ($entry['purpose'] ?? []),
                'duration' => (array) ($entry['duration'] ?? []),
                'sources' => array_keys($from),
                'overridden' => is_array($override),
            ];
        }

        usort($rows, fn (array $a, array $b) => [self::order($a['category']), strtolower($a['name'])] <=> [self::order($b['category']), strtolower($b['name'])]);

        return $rows;
    }

    /** @return array<string, list<array>> Classified cookies by category, for visitors. */
    public static function byCategory(): array
    {
        $groups = [];

        foreach (self::rows() as $row) {
            if ($row['category'] !== 'unclassified') {
                $groups[$row['category']][] = $row;
            }
        }

        return $groups;
    }

    public static function order(string $category): int
    {
        return ['necessary' => 0, 'analytics' => 1, 'marketing' => 2][$category] ?? 3;
    }

    public static function text(array $pair, ?string $locale = null): string
    {
        $locale = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
        $other = $locale === 'en' ? 'ar' : 'en';

        return (string) (($pair[$locale] ?? '') !== '' ? $pair[$locale] : ($pair[$other] ?? ''));
    }
}
