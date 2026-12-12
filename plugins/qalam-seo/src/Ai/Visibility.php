<?php

namespace QalamSeo\Ai;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Themes\ViewData;
use Illuminate\Http\Request;
use QalamSeo\Plugin;

/**
 * Visibility to AI assistants (formerly Qalam AI Visibility): llms.txt and llms-full.txt, a Markdown
 * copy of each post and page at its address plus ".md", and robots.txt rules for AI crawlers.
 */
final class Visibility
{
    public function __construct(private readonly Plugin $plugin) {}

    public function register(): void
    {
        Hooks::filter('robots.lines', fn (array $lines, bool $indexing = true) => Crawlers::robots($lines, $indexing, (bool) $this->plugin->setting('ai_allow_search', true), (bool) $this->plugin->setting('ai_allow_training', true)));
        Hooks::filter('frontend.intercept', fn ($response, Request $request) => $response ?? $this->markdown($request), 15);
        Hooks::filter('head.tags', fn (string $tags, array $seo = []) => $tags.$this->alternate($seo), 50);
        Hooks::action('post.saved', fn () => Documents::flush());
        Hooks::action('post.deleted', fn () => Documents::flush());
    }

    public function markdown(Request $request): mixed
    {
        $path = rawurldecode($request->path());

        if (! $this->plugin->setting('ai_markdown', true) || ! $request->isMethod('GET') || ! str_ends_with($path, '.md')) {
            return null;
        }

        $path = substr($path, 0, -3);
        $post = null;
        $locale = null;

        if (preg_match('~^([a-z]{2,3}(?:-[A-Za-z]{2})?)/(.+)$~', $path, $m) && array_key_exists($m[1], (array) config('qalam.locales'))) {
            [$locale, $path] = [$m[1], $m[2]];
        }

        $query = fn (string $type, string $slug) => Post::query()->published()->ofType($type)->where('slug', $slug)
            ->when($locale, fn ($q) => $q->where('locale', $locale))->first();

        if (preg_match('~^blog/([^/]+)$~', $path, $m)) {
            $post = $query(Post::TYPE_POST, $m[1]);
        } elseif (preg_match('~^([^/]+)$~', $path, $m)) {
            $post = $query(Post::TYPE_PAGE, $m[1]);
        }

        if (! $post || $post->noindex) {
            return null;
        }

        return response(Documents::post($post), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
            'Link' => '<'.ViewData::postUrl($post).'>; rel="canonical"',
        ]);
    }

    public function alternate(array $seo): string
    {
        if (! $this->plugin->setting('ai_markdown', true) || empty($seo['post_id']) || ! empty($seo['noindex']) || empty($seo['canonical'])) {
            return '';
        }

        return '<link rel="alternate" type="text/markdown" href="'.e($seo['canonical'].'.md').'">';
    }
}
