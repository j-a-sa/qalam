<?php

namespace QalamSeo\Ai;

use App\Models\Category;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Core\Settings\Settings;
use App\Themes\ViewData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Documents
{
    public const VERSION_KEY = 'qalam-seo.ai.version';

    private static function plugin(): \QalamSeo\Plugin
    {
        return app(PluginManager::class)->instance('qalam-seo');
    }

    private static function siteTitle(): string
    {
        $title = qalam_setting('general.site_title', config('app.name'));

        return is_array($title) ? (string) reset($title) : (string) $title;
    }

    public static function post(Post $post): string
    {
        $lines = ['# '.$post->title, ''];
        $meta = array_filter([
            $post->published_at ? 'Published: '.$post->published_at->toDateString() : null,
            $post->updated_at ? 'Updated: '.$post->updated_at->toDateString() : null,
            'URL: '.ViewData::postUrl($post),
            'Language: '.$post->locale,
        ]);
        $lines[] = '> '.implode(' · ', $meta);
        $lines[] = '';

        if ($post->excerpt) {
            $lines[] = $post->excerpt;
            $lines[] = '';
        }

        $lines[] = Markdown::fromHtml((string) Hooks::applyFilters('post.content', (string) $post->content_html, $post));

        return implode("\n", $lines);
    }

    public static function index(): string
    {
        $plugin = self::plugin();
        $tagline = (string) qalam_setting('general.tagline', '');
        $summary = trim((string) $plugin->setting('ai_summary', ''));
        $gated = self::gatedIds();
        $out = ['# '.self::siteTitle(), ''];

        if ($tagline !== '') {
            $out[] = '> '.$tagline;
            $out[] = '';
        }

        if ($summary !== '') {
            $out[] = $summary;
            $out[] = '';
        }

        $pages = Post::query()->published()->ofType(Post::TYPE_PAGE)->where('noindex', false)->orderBy('menu_order')->limit(30)->get();

        if ($pages->isNotEmpty()) {
            $out[] = '## Pages';
            $out[] = '';

            foreach ($pages as $page) {
                $out[] = self::link($page, $gated);
            }

            $out[] = '';
        }

        $posts = Post::query()->published()->ofType(Post::TYPE_POST)->where('noindex', false)->latest('published_at')->limit(max(1, min(500, (int) $plugin->setting('ai_posts_limit', 50))))->get();

        if ($posts->isNotEmpty()) {
            $out[] = '## Posts';
            $out[] = '';

            foreach ($posts as $post) {
                $out[] = self::link($post, $gated);
            }

            $out[] = '';
        }

        $categories = Category::query()->orderBy('name')->limit(50)->get();

        if ($categories->isNotEmpty()) {
            $out[] = '## Categories';
            $out[] = '';

            foreach ($categories as $category) {
                $out[] = '- ['.$category->name.']('.url('/category/'.rawurlencode($category->slug)).')';
            }

            $out[] = '';
        }

        if ($plugin->setting('ai_full_text', true)) {
            $out[] = '## Optional';
            $out[] = '';
            $out[] = '- [Full text]('.url('/llms-full.txt').'): every post in one file';
        }

        return trim(implode("\n", $out))."\n";
    }

    public static function full(): string
    {
        $parts = ['# '.self::siteTitle(), ''];
        $gated = self::gatedIds();

        Post::query()->published()->where('noindex', false)->whereIn('type', [Post::TYPE_POST, Post::TYPE_PAGE])
            ->when($gated !== [], fn ($q) => $q->whereNotIn('id', $gated))
            ->latest('published_at')->limit(300)->get()
            ->each(function (Post $post) use (&$parts) {
                $parts[] = '---';
                $parts[] = '';
                $parts[] = self::post($post);
            });

        return implode("\n", $parts);
    }

    /** Builds a document once per hour (or until a post or setting changes) instead of on every hit. */
    public static function cached(string $name, \Closure $build): string
    {
        $key = 'qalam-seo.ai.'.$name.'.'.md5(json_encode([
            (int) Cache::get(self::VERSION_KEY, 0),
            app()->getLocale(),
            array_intersect_key((array) app(Settings::class)->get('plugin.qalam-seo', []), array_flip(['ai_summary', 'ai_posts_limit', 'ai_full_text', 'ai_markdown'])),
            qalam_setting('general.site_title'),
            qalam_setting('general.tagline'),
            self::rulesStamp(),
            // The documents hold absolute links built from the request's address: never serve one
            // built for another host (core 0.2.13 also pins links to the site address).
            request()->getSchemeAndHttpHost(),
        ]));

        return (string) Cache::remember($key, 3600, $build);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 0) + 1);
    }

    /**
     * Posts restricted by qalam-memberships (directly or through a translation sibling).
     *
     * @return list<int>
     */
    public static function gatedIds(): array
    {
        if (! app(PluginManager::class)->isActive('qalam-memberships') || ! Schema::hasTable('qalam_member_rules')) {
            return [];
        }

        $ids = DB::table('qalam_member_rules')->pluck('post_id')->map(fn ($id) => (int) $id)->filter()->all();

        if ($ids === []) {
            return [];
        }

        $groups = Post::query()->whereIn('id', $ids)->whereNotNull('translation_group')->pluck('translation_group')->all();

        if ($groups !== []) {
            $ids = array_merge($ids, Post::query()->whereIn('translation_group', $groups)->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return array_values(array_unique($ids));
    }

    private static function rulesStamp(): ?string
    {
        if (! app(PluginManager::class)->isActive('qalam-memberships') || ! Schema::hasTable('qalam_member_rules')) {
            return null;
        }

        return DB::table('qalam_member_rules')->count().'|'.DB::table('qalam_member_rules')->max('updated_at');
    }

    private static function link(Post $post, array $gated = []): string
    {
        $markdown = self::plugin()->setting('ai_markdown', true);
        $url = ViewData::postUrl($post).($markdown ? '.md' : '');
        // Never summarise the raw body of a member-only post; the excerpt is public by design.
        $note = $post->excerpt ?: (in_array((int) $post->id, $gated, true) ? '' : \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $post->content_html)) ?? ''), 140));

        return '- ['.str_replace([']', '['], '', $post->title).']('.$url.')'.($note !== '' ? ': '.$note : '');
    }
}
