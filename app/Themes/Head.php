<?php

declare(strict_types=1);

namespace App\Themes;

use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\Storage;

class Head
{
    public function __construct(private readonly Settings $settings) {}

    public function render(Theme $theme, array $tokens, array $seo): string
    {
        $identity = SiteIdentity::get((string) ($seo['locale'] ?? app()->getLocale()));
        $siteTitle = $identity['title'];
        $title = filled($seo['title'] ?? null) && ($seo['title'] ?? null) !== $siteTitle
            ? $seo['title'].' — '.$siteTitle
            : $siteTitle;
        $description = (string) ($seo['description'] ?? ($identity['description'] !== '' ? $identity['description'] : $identity['tagline']));
        $canonical = $this->paginated((string) ($seo['canonical'] ?? url()->current()));
        $noindex = ($seo['noindex'] ?? false) || ! $this->settings->get('seo.allow_indexing', true);
        $locale = (string) ($seo['locale'] ?? app()->getLocale());

        $tags = [
            '<title>'.e($title).'</title>',
            app(\App\Branding\Signature::class)->meta(),
            '<meta name="description" content="'.e($description).'">',
            '<link rel="canonical" href="'.e($canonical).'">',
            $noindex ? '<meta name="robots" content="noindex, nofollow">' : null,
            '<meta property="og:site_name" content="'.e($siteTitle).'">',
            '<meta property="og:title" content="'.e($seo['title'] ?? $siteTitle).'">',
            '<meta property="og:description" content="'.e($description).'">',
            '<meta property="og:url" content="'.e($canonical).'">',
            '<meta property="og:type" content="'.e($seo['type'] ?? 'website').'">',
            '<meta property="og:locale" content="'.($locale === 'ar' ? 'ar_SA' : 'en_US').'">',
            filled($seo['image'] ?? null) ? '<meta property="og:image" content="'.e($seo['image']).'">' : null,
            '<meta name="twitter:card" content="'.(filled($seo['image'] ?? null) ? 'summary_large_image' : 'summary').'">',
            filled($seo['published_time'] ?? null) ? '<meta property="article:published_time" content="'.e($seo['published_time']).'">' : null,
            '<link rel="alternate" type="application/rss+xml" title="'.e($siteTitle).'" href="'.e(ViewData::link('/feed', $locale)).'">',
            ($privacy = \App\Core\Content\PrivacyPage::url($locale)) !== null ? '<link rel="privacy-policy" href="'.e($privacy).'">' : null,
            $this->favicon(),
            $this->fonts($theme, $tokens),
            $this->variables($tokens),
            ThemeAssets::PRELOAD_MARKER,
        ];

        return (string) Hooks::applyTypedFilters('string|Stringable', 'head.tags', implode("\n", array_filter($tags))."\n".LanguageLinks::hreflang($seo), $seo);
    }

    /** Page 2+ of a listing is its own page for search engines: keep ?page=N in its canonical URL. */
    private function paginated(string $canonical): string
    {
        $page = qalam_query_string('page');

        if (! request()->attributes->get('qalam.paginated') || ! preg_match('/^[1-9][0-9]*$/', $page) || (int) $page < 2) {
            return $canonical;
        }

        return $canonical.(str_contains($canonical, '?') ? '&' : '?').'page='.(int) $page;
    }

    private function favicon(): string
    {
        $favicon = $this->settings->get('general.favicon');

        if (is_string($favicon) && $favicon !== '' && rescue(fn () => Storage::disk('uploads')->exists($favicon), false, false)) {
            return '<link rel="icon" href="'.e(Storage::disk('uploads')->url($favicon)).'">';
        }

        return '<link rel="icon" href="'.e(asset('brand/favicon.svg')).'" type="image/svg+xml"><link rel="icon" href="'.e(asset('brand/favicon.ico')).'" sizes="any"><link rel="apple-touch-icon" href="'.e(asset('brand/apple-touch-icon.png')).'">';
    }

    /** The body font's regular weight is preloaded: it is needed for the first paint of every page. */
    private function fonts(Theme $theme, array $tokens): ?string
    {
        $faces = [];
        $preload = null;

        foreach (collect($tokens['fonts'] ?? [])->filter(fn ($f) => is_string($f) && isset(ThemeManager::FONTS[$f]))->unique() as $font) {
            $slug = ThemeManager::FONTS[$font];

            foreach ([400 => 'regular', 500 => 'medium', 700 => 'bold'] as $weight => $name) {
                foreach ($theme->chain() as $item) {
                    $relative = 'fonts/'.$slug.'/'.$name.'.woff2';

                    if (is_file($item->path.'/assets/'.$relative)) {
                        $url = app(ThemeManager::class)->assetUrl($theme, $relative);
                        $faces[] = '@font-face{font-family:"'.$font.'";font-style:normal;font-weight:'.$weight.';font-display:swap;src:url("'.e($url).'") format("woff2")}';

                        if ($weight === 400 && $font === ($tokens['fonts']['body'] ?? null)) {
                            $preload = '<link rel="preload" href="'.e($url).'" as="font" type="font/woff2" crossorigin>';
                            ThemeAssets::preload($url, 'font', ['type' => 'font/woff2']);
                        }

                        break;
                    }
                }
            }
        }

        return $faces === [] ? null : $preload.'<style>'.implode('', $faces).'</style>';
    }

    private function variables(array $tokens): string
    {
        $vars = [];

        foreach ($tokens['colors'] ?? [] as $key => $value) {
            if (is_string($value) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $value)) {
                $vars[] = '--q-'.str_replace('_', '-', $key).':'.$value;
            }
        }

        foreach ($tokens['fonts'] ?? [] as $key => $value) {
            if (is_string($value) && isset(ThemeManager::FONTS[$value])) {
                $vars[] = '--q-font-'.str_replace('_', '-', $key).':"'.$value.'","Segoe UI",Tahoma,"Noto Sans Arabic",system-ui,sans-serif';
            }
        }

        foreach ($tokens['layout'] ?? [] as $key => $value) {
            if (is_string($value) && preg_match('/^\d+(\.\d+)?(px|rem|em|%|ch)$/', $value)) {
                $vars[] = '--q-'.str_replace('_', '-', $key).':'.$value;
            }
        }

        return '<style>:root{'.implode(';', $vars).'}picture{display:contents}</style>';
    }
}
