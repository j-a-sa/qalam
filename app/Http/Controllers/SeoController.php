<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ViewData;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    /** Search engines read at most 50,000 addresses per file; smaller files are also lighter to build. */
    public const PER_FILE = 5000;

    public function sitemap(Request $request, PageCache $cache): Response
    {
        return response($cache->remember($request, 'sitemap', fn () => $this->sitemapXml()), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** One part of a large sitemap: "site" (home, categories, tags, plugin pages) or a numbered file of posts. */
    public function sitemapPart(Request $request, PageCache $cache, string $part): Response
    {
        $files = $this->postFiles();

        if ($files <= 1 || ($part !== 'site' && (! ctype_digit($part) || (int) $part < 1 || (int) $part > $files))) {
            abort(404);
        }

        $xml = $cache->remember($request, 'sitemap-'.$part, fn () => $this->urlset($part === 'site' ? $this->siteUrls() : $this->postUrls((int) $part)));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * The sitemap at /sitemap.xml: one file while the site has up to PER_FILE posts, otherwise an index
     * of /sitemap-site.xml and /sitemap-1.xml, /sitemap-2.xml... with PER_FILE posts each.
     */
    public function sitemapXml(): string
    {
        $files = $this->postFiles();

        if ($files <= 1) {
            return $this->urlset([...$this->siteUrls(), ...$this->postUrls(1)]);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $xml .= '<sitemap><loc>'.e(url('/sitemap-site.xml')).'</loc></sitemap>';

        for ($i = 1; $i <= $files; $i++) {
            $xml .= '<sitemap><loc>'.e(url('/sitemap-'.$i.'.xml')).'</loc></sitemap>';
        }

        return $xml.'</sitemapindex>';
    }

    /** Every address the sitemap lists, file by file (for the rebuild tool). */
    public function sitemapFiles(): array
    {
        $files = $this->postFiles();

        if ($files <= 1) {
            return [$this->sitemapXml()];
        }

        $out = [$this->urlset($this->siteUrls())];

        for ($i = 1; $i <= $files; $i++) {
            $out[] = $this->urlset($this->postUrls($i));
        }

        return $out;
    }

    public function sitemapUrls(): array
    {
        $urls = $this->siteUrls();

        for ($i = 1; $i <= $this->postFiles(); $i++) {
            $urls = [...$urls, ...$this->postUrls($i)];
        }

        return array_values(array_unique(array_filter(array_map(fn ($url) => is_array($url) ? (string) ($url['loc'] ?? '') : '', $urls))));
    }

    private function perFile(): int
    {
        return max(1, (int) config('qalam.sitemap_per_file', self::PER_FILE));
    }

    private function postFiles(): int
    {
        return max(1, (int) ceil($this->sitemapPosts()->count() / $this->perFile()));
    }

    private function sitemapPosts(): \Illuminate\Database\Eloquent\Builder
    {
        return Hooks::applyTypedFilters(\Illuminate\Database\Eloquent\Builder::class, 'query.sitemap.posts', Post::query()->published()->where('noindex', false));
    }

    private function postUrls(int $file): array
    {
        $urls = [];

        $posts = $this->sitemapPosts()
            ->orderByDesc('published_at')->orderByDesc('id')
            ->skip(($file - 1) * $this->perFile())
            ->limit($this->perFile())
            ->get(['id', 'type', 'slug', 'locale', 'translation_group', 'updated_at']);
        $versions = $this->postVersions($posts);

        foreach ($posts as $post) {
            if (\App\Themes\Reading::isFrontPage($post)) {
                continue;
            }

            $urls[] = ['loc' => ViewData::postUrl($post), 'lastmod' => $post->updated_at, 'alternates' => $versions[$post->translation_group] ?? []];
        }

        return $urls;
    }

    private function siteUrls(): array
    {
        $home = [];

        foreach (Locales::multilingual() ? Locales::enabled() : [] as $code) {
            $home[$code] = ViewData::link('/', $code);
        }

        $urls = [['loc' => ViewData::link('/'), 'lastmod' => Post::query()->published()->max('updated_at'), 'alternates' => $home]];

        foreach (Locales::prefixed() as $code) {
            $urls[] = ['loc' => ViewData::link('/', $code), 'lastmod' => null, 'alternates' => $home];
        }

        foreach (['category' => Category::query(), 'tag' => Tag::query()->whereHas('posts', fn ($q) => $q->published())] as $taxonomy => $query) {
            $terms = $query->get(['id', 'slug', 'locale', 'translation_group', 'updated_at']);
            $address = fn ($term) => ViewData::link('/'.\App\Content\Permalinks::base($taxonomy).'/'.rawurlencode($term->slug), $term->locale);
            $groups = [];

            foreach ($terms->whereNotNull('translation_group')->groupBy('translation_group') as $group => $members) {
                foreach ($members as $member) {
                    if (Locales::isEnabled((string) $member->locale)) {
                        $groups[$group][(string) $member->locale] = $address($member);
                    }
                }
            }

            foreach ($terms as $term) {
                $urls[] = ['loc' => $address($term), 'lastmod' => $term->updated_at, 'alternates' => $groups[$term->translation_group] ?? []];
            }
        }

        return Hooks::applyTypedFilters('array', 'sitemap.urls', $urls);
    }

    /**
     * The published versions of the posts' translation groups, as hreflang => address, in one query.
     *
     * @return array<string, array<string, string>>
     */
    private function postVersions(\Illuminate\Support\Collection $posts): array
    {
        $groups = $posts->pluck('translation_group')->filter()->unique()->values();

        if (! Locales::multilingual() || $groups->isEmpty()) {
            return [];
        }

        $versions = [];

        Post::query()->published()->where('noindex', false)->whereIn('translation_group', $groups)
            ->get(['id', 'type', 'slug', 'locale', 'translation_group'])
            ->each(function (Post $version) use (&$versions) {
                if (Locales::isEnabled((string) $version->locale)) {
                    $versions[$version->translation_group][(string) $version->locale] = ViewData::postUrl($version);
                }
            });

        return $versions;
    }

    private function urlset(array $urls): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">';

        foreach ($urls as $url) {
            // Plugins may add entries without a lastmod (or with one Carbon can't read).
            if (! is_array($url) || ! is_string($url['loc'] ?? null) || $url['loc'] === '') {
                continue;
            }

            $alternates = '';

            foreach (\App\Themes\LanguageLinks::withDefault(array_filter((array) ($url['alternates'] ?? []), 'is_string')) as $locale => $href) {
                $alternates .= '<xhtml:link rel="alternate" hreflang="'.e((string) $locale).'" href="'.e($href).'"/>';
            }

            $xml .= '<url><loc>'.e($url['loc']).'</loc>'.$this->lastmod($url['lastmod'] ?? null).$alternates.'</url>';
        }

        return $xml.'</urlset>';
    }

    private function lastmod(mixed $value): string
    {
        if (blank($value) || ! (is_string($value) || $value instanceof \DateTimeInterface)) {
            return '';
        }

        try {
            return '<lastmod>'.\Carbon\Carbon::parse($value)->toAtomString().'</lastmod>';
        } catch (\Throwable) {
            return '';
        }
    }

    public function robots(Settings $settings): Response
    {
        $lines = ['User-agent: *'];

        if (! $settings->get('seo.allow_indexing', true)) {
            $lines[] = 'Disallow: /';
        } else {
            $lines[] = 'Disallow: /admin';
            $lines[] = 'Disallow: /install';
            $lines[] = 'Disallow: /search';

            foreach (Locales::prefixed() as $code) {
                $lines[] = 'Disallow: /'.$code.'/search';
            }
            $lines[] = '';
            $lines[] = 'Sitemap: '.url('/sitemap.xml');
        }

        $lines = (array) Hooks::applyFilters('robots.lines', $lines, (bool) $settings->get('seo.allow_indexing', true));

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
