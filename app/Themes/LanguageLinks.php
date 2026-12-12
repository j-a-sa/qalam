<?php

declare(strict_types=1);

namespace App\Themes;

use App\Core\Content\Translations;
use App\Models\Post;
use App\Support\Locales;

/**
 * What a multilingual site adds to every page: hreflang tags, the language switcher, the
 * "also available in" notice and the browser-language suggestion. Silent on a single-language site.
 */
final class LanguageLinks
{
    private const NOTICE_SHOWN = 'qalam.languages.notice';

    private const POST = 'qalam.languages.post';

    private const VERSIONS = 'qalam.languages.versions';

    public static function remember(Post $post): void
    {
        request()->attributes->set(self::POST, $post);
    }

    /** @return array<string, string> language code => address of each published version of the post */
    public static function versions(?int $postId): array
    {
        if (! $postId) {
            return [];
        }

        $attributes = request()->attributes;
        $known = (array) $attributes->get(self::VERSIONS, []);

        if (! array_key_exists($postId, $known)) {
            $current = $attributes->get(self::POST);
            $post = $current instanceof Post && (int) $current->getKey() === $postId ? $current : Post::query()->find($postId);
            $known[$postId] = [];

            foreach ($post ? Translations::of($post) : [] as $locale => $version) {
                if (Locales::isEnabled((string) $locale) && $version->isPublished()) {
                    $known[$postId][(string) $locale] = ViewData::postUrl($version);
                }
            }

            $attributes->set(self::VERSIONS, $known);
        }

        return $known[$postId];
    }

    /** @return array<string, array{code: string, name: string, url: string, current: bool, translated: bool}> */
    public static function alternates(array $context): array
    {
        $current = app()->getLocale();
        $postId = is_numeric($context['post']['id'] ?? null) ? (int) $context['post']['id'] : null;
        $translated = self::versions($postId);
        $path = Locales::strip('/'.request()->path());
        $links = [];

        foreach (Locales::enabled() as $locale) {
            $url = $translated[$locale] ?? null;

            if ($url === null && $locale !== $current) {
                if ($postId !== null && Locales::setting('translated_only', false)) {
                    continue;
                }

                $url = $postId !== null ? Locales::url('/', $locale) : Locales::switchUrl($path, $locale);
            }

            $links[$locale] = [
                'code' => $locale,
                'name' => Locales::name($locale),
                'url' => $url ?? Locales::switchUrl($path, $locale),
                'current' => $locale === $current,
                'translated' => isset($translated[$locale]),
            ];
        }

        return $links;
    }

    /**
     * The hreflang links of a page, with x-default for the default language. A post or a category or tag
     * lists its linked versions (none when it has no other version); any other indexable page (the home
     * page, archives) lists the same address in every enabled language.
     */
    public static function hreflang(array $seo): string
    {
        return collect(self::alternateUrls($seo))
            ->map(fn ($url, $locale) => '<link rel="alternate" hreflang="'.e($locale).'" href="'.e($url).'">'."\n")
            ->implode('');
    }

    /** @return array<string, string> hreflang code (or x-default) => address */
    public static function alternateUrls(array $seo): array
    {
        if (! Locales::multilingual() || ! empty($seo['noindex'])) {
            return [];
        }

        if (! empty($seo['post_id'])) {
            $tags = self::versions((int) $seo['post_id']);
        } elseif (is_array($seo['alternates'] ?? null)) {
            $tags = array_filter($seo['alternates'], fn ($url, $locale) => is_string($url) && Locales::isEnabled((string) $locale), ARRAY_FILTER_USE_BOTH);
        } else {
            $path = Locales::strip('/'.request()->path());
            $tags = [];

            foreach (Locales::enabled() as $locale) {
                $tags[$locale] = Locales::switchUrl($path, $locale);
            }
        }

        return self::withDefault($tags);
    }

    /** @param array<string, string> $tags */
    public static function withDefault(array $tags): array
    {
        if (count($tags) < 2) {
            return [];
        }

        $default = Locales::default();

        if (isset($tags[$default])) {
            $tags['x-default'] = $tags[$default];
        }

        return $tags;
    }

    /** The HTML core adds to a theme region (header, footer, before_content, body_end). */
    public static function region(string $name, array $context): string
    {
        if (! Locales::multilingual()) {
            return '';
        }

        $position = Locales::setting('switcher', 'header');

        return match ($name) {
            'header' => $position === 'header' ? self::switcher($context, 'header') : '',
            'footer' => $position === 'footer' ? self::switcher($context, 'footer') : '',
            'before_content' => self::notice($context),
            'body_end' => ($position === 'floating' ? self::switcher($context, 'floating') : '').self::suggestion($context),
            default => '',
        };
    }

    public static function switcher(array $context, string $variant): string
    {
        $links = self::alternates($context);

        return count($links) > 1 ? view('frontend.language-switcher', ['links' => $links, 'variant' => $variant])->render() : '';
    }

    public static function notice(array $context): string
    {
        if (! Locales::setting('notice', true) || empty($context['post']['id'])) {
            return '';
        }

        $others = array_values(array_filter(self::alternates($context), fn (array $link) => $link['translated'] && ! $link['current']));

        if ($others === []) {
            return '';
        }

        request()->attributes->set(self::NOTICE_SHOWN, true);

        return view('frontend.language-notice', ['links' => $others])->render();
    }

    public static function suggestion(array $context): string
    {
        if (! Locales::setting('suggest', true) || request()->attributes->get(self::NOTICE_SHOWN)) {
            return '';
        }

        $links = [];

        foreach (self::alternates($context) as $link) {
            if (! $link['current']) {
                $links[$link['code']] = [
                    'url' => $link['url'],
                    'text' => __('frontend.languages.suggest', ['language' => $link['name']], $link['code']),
                    'dir' => qalam_dir($link['code']),
                ];
            }
        }

        return $links === [] ? '' : view('frontend.language-suggest', ['links' => $links, 'current' => app()->getLocale()])->render();
    }
}
