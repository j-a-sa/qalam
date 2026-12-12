<?php

declare(strict_types=1);

namespace App\Core\Settings;

use App\Plugins\Hooks;
use App\Support\Locales;

/**
 * The public site title, tagline, description (the default meta description) and footer text. Every place
 * that shows them reads them here: a multilingual site has them in each language (Settings, Languages),
 * falling back to the general ones, and a plugin can change them with one filter:
 *
 *   Hooks::filter('site.identity', fn (array $identity, string $locale) => [...$identity, 'title' => '...']);
 */
class SiteIdentity
{
    /** Each field => [its general setting, its per-language group in Settings, Languages]. */
    public const FIELDS = [
        'title' => ['general.site_title', 'site_titles'],
        'tagline' => ['general.tagline', 'taglines'],
        'description' => ['seo.meta_description', 'descriptions'],
        'footer' => ['general.footer_text', 'footers'],
    ];

    /** @return array{title: string, tagline: string, description: string, footer: string} */
    public static function get(?string $locale = null): array
    {
        $settings = app(Settings::class);
        $locale ??= app()->getLocale();
        $translated = Locales::multilingual() && Locales::isEnabled($locale);
        $identity = [];

        foreach (self::FIELDS as $field => [$key, $group]) {
            $value = trim((string) $settings->get($key, $field === 'title' ? config('app.name') : ''));

            if ($translated) {
                $local = trim((string) Locales::setting($group.'.'.$locale, ''));
                $value = $local !== '' ? $local : $value;
            }

            $identity[$field] = $value;
        }

        $filtered = Hooks::applyFilters('site.identity', $identity, $locale);

        if (! is_array($filtered)) {
            return $identity;
        }

        foreach (array_keys(self::FIELDS) as $field) {
            $identity[$field] = (string) ($filtered[$field] ?? $identity[$field]);
        }

        return $identity;
    }

    public static function title(?string $locale = null): string
    {
        return self::get($locale)['title'];
    }

    public static function tagline(?string $locale = null): string
    {
        return self::get($locale)['tagline'];
    }

    public static function description(?string $locale = null): string
    {
        return self::get($locale)['description'];
    }

    public static function footer(?string $locale = null): string
    {
        return self::get($locale)['footer'];
    }
}
