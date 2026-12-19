<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Content\Permalinks;
use App\Core\Cache\PageCache;
use App\Core\Content\CustomCode;
use App\Core\Content\Feed;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;
use App\Search\SearchFilters;
use App\Search\SearchService;
use App\Support\Locales;
use App\Themes\LanguageLinks;
use App\Themes\Reading;
use App\Themes\ThemeManager;
use App\Themes\ThemeRenderer;
use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FrontendController extends Controller
{
    public const PER_PAGE = 10;

    public const MAX_PER_PAGE = 50;

    /** Posts on each listing page: the Reading setting, kept between 1 and MAX_PER_PAGE. */
    public static function perPage(): int
    {
        $value = app(Settings::class)->get('reading.posts_per_page');

        return is_numeric($value) ? max(1, min(self::MAX_PER_PAGE, (int) $value)) : self::PER_PAGE;
    }

    private ThemeRenderer $renderer;

    private Settings $settings;

    private function start(): void
    {
        $this->settings = app(Settings::class);
        $this->renderer = app(ThemeRenderer::class);
        app()->setLocale($this->siteLocale());
    }

    public function home(): Response
    {
        $this->start();

        if (Reading::mode() === Reading::PAGE && ($page = Reading::frontPage(app()->getLocale()))) {
            return $this->pageResponse($page, true);
        }

        return $this->homeResponse();
    }

    private function homeResponse(): Response
    {
        $posts = $this->listing(Hooks::applyTypedFilters(Builder::class, 'query.home.posts', Post::query(), null));

        return $this->renderer->render(['front-page', 'home', 'index'], (array) Hooks::applyTypedFilters('array', 'display.home.context', [
            'is_home' => true,
            'posts' => $posts->getCollection()->map(fn (Post $p) => ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => null],
        ], null));
    }

    public function feed(PageCache $cache): Response
    {
        $this->start();

        return response($cache->remember(request(), 'feed', fn () => $this->feedXml()), 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    private function feedXml(): string
    {
        $posts = Hooks::applyTypedFilters(Builder::class, 'query.feed.posts', Locales::scope(Post::query())
            ->published()
            ->where('type', Post::TYPE_POST)
            ->where('noindex', false)
            ->select(array_map(fn (string $c) => 'posts.'.$c, Post::LISTING_COLUMNS))
            ->with(['author', 'categories'])
            ->latest('published_at')
            ->limit(Feed::items()))
            ->get();
        $full = Feed::fullText();

        $identity = SiteIdentity::get();
        $title = $identity['title'];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel>'
            .'<title>'.e($title).'</title>'
            .'<link>'.e(ViewData::link('/')).'</link>'
            .'<description>'.e($identity['description'] !== '' ? $identity['description'] : $identity['tagline']).'</description>'
            .'<language>'.e(app()->getLocale()).'</language>'
            .'<atom:link href="'.e(ViewData::link('/feed')).'" rel="self" type="application/rss+xml"/>'
            .($posts->first() ? '<lastBuildDate>'.$posts->first()->published_at->toRssString().'</lastBuildDate>' : '');

        foreach ($posts as $post) {
            $link = ViewData::postUrl($post);
            $summary = $post->excerpt ?: str(ViewData::summaryText($post))->words(60)->toString();
            $xml .= '<item><title>'.e($post->title).'</title><link>'.e($link).'</link><guid isPermaLink="true">'.e($link).'</guid>'
                .'<pubDate>'.$post->published_at->toRssString().'</pubDate>'
                .($post->author ? '<dc:creator>'.e($post->author->name).'</dc:creator>' : '')
                .$post->categories->map(fn (Category $c) => '<category>'.e($c->name).'</category>')->implode('')
                .'<description>'.e($summary).'</description>'
                .($full ? '<content:encoded><![CDATA['.str_replace(']]>', ']]]]><![CDATA[>', (string) Hooks::applyTypedFilters('string|Stringable', 'post.content', (string) $post->content_html, $post)).']]></content:encoded>' : '')
                .'</item>';
        }

        return $xml.'</channel></rss>';
    }

    public function post(string $slug): Response
    {
        $this->start();
        $post = Post::query()->published()->ofType(Post::TYPE_POST)
            ->with(['author', 'categories', 'tags', 'featuredMedia', 'ogImage'])
            ->where('slug', $slug)
            ->first();

        if (! $post) {
            return $this->notFoundResponse();
        }

        $this->toOwnLanguage($post);
        app()->setLocale($post->locale);
        LanguageLinks::remember($post);
        CustomCode::forPage($post);
        $related = \App\Core\Content\RelatedPosts::forTheme($post);
        $data = ViewData::post($post);
        $data['content'] .= \App\Core\Content\RelatedPosts::html($related);

        return $this->renderer->render(['single-'.$post->slug, 'single', 'index'], (array) Hooks::applyTypedFilters('array', 'display.single.context', [
            'is_single' => true,
            'post' => $data,
            'related' => $related,
            'seo' => self::seoFor($post),
        ], $post));
    }

    public function fallback(Request $request): Response
    {
        $this->start();
        $path = trim(rawurldecode($request->path()), '/');

        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && $path !== '' && ! str_contains($path, '/')) {
            return $this->page($path);
        }

        return $this->notFoundResponse();
    }

    public function page(string $slug): Response
    {
        $this->start();
        $page = Post::query()->published()->ofType(Post::TYPE_PAGE)
            ->with(['featuredMedia', 'ogImage', 'children' => fn ($q) => $q->published()->orderBy('menu_order')->with(['author', 'featuredMedia'])])
            ->where('slug', $slug)
            ->first();

        if (! $page) {
            return $this->notFoundResponse();
        }

        if (Reading::isFrontPage($page)) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect()->to(ViewData::link('/', $page->locale), 301));
        }

        $this->toOwnLanguage($page);
        app()->setLocale($page->locale);

        if (Reading::isPostsPage($page)) {
            return $this->postsPageResponse($page);
        }

        return $this->pageResponse($page);
    }

    private function pageResponse(Post $page, bool $front = false): Response
    {
        app()->setLocale($page->locale);
        LanguageLinks::remember($page);
        CustomCode::forPage($page);

        return $this->renderer->render(
            array_filter([$front ? 'front-page' : null, $page->template ? 'page-'.$page->template : null, 'page-'.$page->slug, 'page', 'index']),
            (array) Hooks::applyTypedFilters('array', 'display.page.context', [
                'is_page' => true,
                'is_front_page' => $front,
                'post' => ViewData::post($page),
                'page' => ViewData::post($page),
                'children' => $page->children->map(fn (Post $p) => ViewData::post($p, false))->all(),
                'seo' => $front ? ['title' => $page->meta_title ?: null, 'canonical' => ViewData::link('/', $page->locale)] + self::seoFor($page) : self::seoFor($page),
            ], $page),
        );
    }

    private function postsPageResponse(Post $page): Response
    {
        $posts = $this->listing(Hooks::applyTypedFilters(Builder::class, 'query.home.posts', Post::query(), $page));

        return $this->renderer->render(['home', 'index'], (array) Hooks::applyTypedFilters('array', 'display.home.context', [
            'is_home' => true,
            'is_posts_page' => true,
            'page' => ViewData::post($page, false),
            'posts' => $posts->getCollection()->map(fn (Post $p) => ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => $page->meta_title ?: $page->title, 'description' => $page->meta_description, 'canonical' => ViewData::postUrl($page), 'noindex' => $page->noindex],
        ], $page));
    }

    public function category(string $slug): Response
    {
        $this->start();
        $category = Category::query()->where('slug', $slug)->first();

        if (! $category) {
            return $this->notFoundResponse();
        }

        $ids = $category->children()->pluck('id')->push($category->id);
        $posts = $this->listing(Hooks::applyTypedFilters(Builder::class, 'query.category.posts', Post::query()->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', $ids)), $category));

        return $this->renderer->render(['category-'.$category->slug, 'category', 'archive', 'index'], (array) Hooks::applyTypedFilters('array', 'display.category.context', [
            'is_archive' => true,
            'archive' => ['type' => 'category'] + ViewData::term($category, 'category'),
            'posts' => $posts->getCollection()->map(fn (Post $p) => ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => $category->name, 'description' => $category->description, 'alternates' => \App\Core\Content\TermTranslations::urls($category, 'category')],
        ], $category));
    }

    public function author(string $slug): Response
    {
        $this->start();
        $author = \App\Models\User::query()->where('slug', $slug)->first();
        $published = fn () => Post::query()->where('type', Post::TYPE_POST)->where('status', Post::PUBLISHED)->where('published_at', '<=', now());

        if (! $author || ! $published()->where('author_id', $author->id)->exists()) {
            return $this->notFoundResponse();
        }

        $posts = $this->listing(Hooks::applyTypedFilters(Builder::class, 'query.author.posts', Post::query()->where('author_id', $author->id), $author));

        return $this->renderer->render(['author', 'archive', 'index'], (array) Hooks::applyTypedFilters('array', 'display.author.context', [
            'is_archive' => true,
            'archive' => [
                'type' => 'author',
                'label' => __('frontend.author'),
                'id' => $author->id,
                'name' => $author->name,
                'slug' => $author->slug,
                'description' => (string) $author->bio,
                'url' => $author->authorUrl(),
            ],
            'posts' => $posts->getCollection()->map(fn (Post $p) => ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => $author->name, 'description' => $author->bio ? str($author->bio)->limit(160)->toString() : null],
        ], $author));
    }

    public function tag(string $slug): Response
    {
        $this->start();
        $tag = Tag::query()->where('slug', $slug)->first();

        if (! $tag) {
            return $this->notFoundResponse();
        }

        $posts = $this->listing(Hooks::applyTypedFilters(Builder::class, 'query.tag.posts', Post::query()->whereHas('tags', fn (Builder $q) => $q->whereKey($tag->id)), $tag));

        return $this->renderer->render(['tag-'.$tag->slug, 'tag', 'archive', 'index'], (array) Hooks::applyTypedFilters('array', 'display.tag.context', [
            'is_archive' => true,
            'archive' => ['type' => 'tag'] + ViewData::term($tag, 'tag'),
            'posts' => $posts->getCollection()->map(fn (Post $p) => ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => $tag->name, 'alternates' => \App\Core\Content\TermTranslations::urls($tag, 'tag')],
        ], $tag));
    }

    public function search(Request $request): Response
    {
        $this->start();
        $request->attributes->set('qalam.no_cache', true);
        $query = mb_substr(trim(qalam_query_string('q')), 0, 100);
        $filters = array_filter([
            'type' => qalam_query_string('type'),
            'category' => qalam_query_string('category'),
            'locale' => qalam_query_string('locale'),
            'from' => qalam_query_string('from'),
            'to' => qalam_query_string('to'),
        ], fn (string $value) => $value !== '');

        $result = app(SearchService::class)->search($query, $filters, self::perPage(), max(1, (int) qalam_query_string('page', '1')));
        $posts = $result['paginator']->appends(['q' => $query] + $filters);

        if ($posts->currentPage() > max(1, $posts->lastPage())) {
            return $this->notFoundResponse();
        }

        $request->attributes->set('qalam.paginated', true);
        $suggestion = $result['suggestion'];

        return $this->renderer->render(['search', 'index'], (array) Hooks::applyTypedFilters('array', 'display.search.context', [
            'is_search' => true,
            'search' => [
                'query' => $query,
                'total' => $posts->total(),
                'filters' => SearchFilters::forTheme($filters),
                'suggestion' => $suggestion === null ? null : [
                    'query' => $suggestion,
                    'url' => ViewData::link('/search').'?'.http_build_query(['q' => $suggestion] + $filters),
                ],
            ],
            'posts' => $posts->getCollection()->map(fn (Post $p) => ['snippet' => SearchFilters::snippet($p, $result['terms'])] + ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => __('frontend.search_results', ['query' => $query]), 'noindex' => true],
        ], $query));
    }

    public static function bootLocale(): string
    {
        $locale = (string) Hooks::applyTypedFilters('string', 'frontend.locale', Locales::fromRequest(request()) ?? Locales::default(), request());
        $locale = Locales::exists($locale) ? $locale : Locales::default();
        app()->setLocale($locale);

        return $locale;
    }

    /** Public API: plugin controllers return this for their own missing records (the theme's 404 page). */
    public function notFound(): Response
    {
        $this->start();

        return $this->notFoundResponse();
    }

    private function notFoundResponse(): Response
    {
        request()->attributes->set('qalam.no_cache', true);

        $alternative = Hooks::applyFilters('frontend.not_found', null, request());

        if ($alternative instanceof \Symfony\Component\HttpFoundation\Response) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException($alternative);
        }

        $request = request();

        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && ($moved = self::movedPermalink(trim(rawurldecode($request->path()), '/')))) {
            $query = $request->getQueryString();

            throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect()->to(ViewData::link($moved, Locales::fromRequest($request) ?? Locales::default()).($query ? '?'.$query : ''), 301));
        }

        Hooks::doAction('frontend.404', request());

        return $this->renderer->render(['404', 'index'], (array) Hooks::applyTypedFilters('array', 'display.404.context', [
            'is_404' => true,
            'posts' => [],
            'seo' => ['title' => __('frontend.not_found'), 'noindex' => true],
        ], request()), 404);
    }

    public function preview(Request $request, ThemeManager $themes): Response
    {
        $this->start();
        $request->attributes->set('qalam.no_cache', true);
        $data = json_decode((string) base64_decode(qalam_query_string('d'), true), true) ?: [];
        $theme = $themes->find((string) ($data['theme'] ?? '')) ?? $themes->active();

        $this->renderer->preview($theme, (array) ($data['custom'] ?? []));

        $response = $this->homeResponse();
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }

    private function listing(Builder $query, bool $postsOnly = true)
    {
        $query = Locales::scope($query);

        $posts = $query
            ->when($query->getQuery()->columns === null, fn (Builder $q) => $q->select(array_map(fn (string $c) => 'posts.'.$c, Post::LISTING_COLUMNS)))
            ->published()
            ->when($postsOnly, fn (Builder $q) => $q->where('type', Post::TYPE_POST))
            ->with(['author', 'categories', 'featuredMedia'])
            ->latest('published_at')
            ->paginate(self::perPage());

        // Pages past the end don't exist: a 404 (never cached) instead of an empty 200 for every ?page=N.
        if ($posts->currentPage() > max(1, $posts->lastPage())) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException($this->notFoundResponse());
        }

        request()->attributes->set('qalam.paginated', true);

        return $posts;
    }

    public static function seoFor(Post $post): array
    {
        $image = $post->ogImage ?? $post->featuredMedia;

        return (array) Hooks::applyTypedFilters('array', 'display.seo.data', [
            'title' => (string) Hooks::applyTypedFilters('string', 'display.seo.title', (string) ($post->meta_title ?: $post->title), $post),
            'description' => (string) Hooks::applyTypedFilters('string', 'display.seo.description', (string) ($post->meta_description ?: ($post->excerpt ?: str(ViewData::summaryText($post))->limit(160)->toString())), $post),
            'canonical' => ViewData::postUrl($post),
            'image' => $image?->url('large'),
            'type' => $post->type === Post::TYPE_POST ? 'article' : 'website',
            'noindex' => $post->noindex,
            'published_time' => $post->type === Post::TYPE_POST ? $post->published_at?->toIso8601String() : null,
            'modified_time' => $post->updated_at?->toIso8601String(),
            'locale' => $post->locale,
            'post_id' => $post->id,
            'post_type' => $post->type,
        ], $post);
    }

    private static function movedPermalink(string $path): ?string
    {
        $segments = explode('/', $path);

        if (count($segments) > 1 && Locales::exists($segments[0]) && in_array($segments[0], Locales::prefixed(), true)) {
            array_shift($segments);
        }

        return Permalinks::redirect(implode('/', $segments));
    }

    private function siteLocale(): string
    {
        return self::bootLocale();
    }

    private function toOwnLanguage(Post $post): void
    {
        if (! Locales::multilingual() || ($post->type === Post::TYPE_PAGE && ! Locales::localizes($post->slug))) {
            return;
        }

        $request = request();
        $own = in_array($post->locale, Locales::prefixed(), true) ? $post->locale : null;

        if ($own === Locales::fromRequest($request)) {
            return;
        }

        $target = ViewData::postUrl($post);

        if (rtrim(rawurldecode($target), '/') === rtrim(rawurldecode($request->url()), '/')) {
            return;
        }

        $query = $request->getQueryString();

        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect()->to($target.($query ? '?'.$query : ''), 301));
    }
}
