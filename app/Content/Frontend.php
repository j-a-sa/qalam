<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\ContentType;
use App\Content\Models\FieldGroup;
use App\Http\Controllers\FrontendController;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class Frontend
{
    public static function resolve(mixed $value, Request $request): mixed
    {
        if ($value instanceof Response || ! $request->isMethod('GET')) {
            return $value;
        }

        $segments = array_values(array_filter(explode('/', trim(rawurldecode($request->path()), '/')), 'strlen'));

        if ($response = Taxonomies::resolve($segments, $request)) {
            return $response;
        }

        $type = ContentTypes::byBase($segments[0] ?? null);

        if (! $type || count($segments) > 2) {
            return $value;
        }

        if (count($segments) === 1) {
            return $type->has_archive ? self::archive($type, $request) : $value;
        }

        return self::single($type, $segments[1]) ?? $value;
    }

    public static function single(ContentType $type, string $slug): ?Response
    {
        $post = Post::query()->published()->where('type', $type->slug)->where('slug', $slug)
            ->with(['author', 'featuredMedia', 'ogImage'])->first();

        if (! $post) {
            return null;
        }

        app()->setLocale($post->locale);
        request()->attributes->set('qalam.no_cache', false);

        return app(ThemeRenderer::class)->render([...$type->templates(), 'single-'.$type->slug, 'single', 'index'], [
            'is_single' => true,
            'post' => ViewData::post($post),
            'post_type' => self::typeData($type),
            'seo' => FrontendController::seoFor($post),
        ]);
    }

    public static function archive(ContentType $type, Request $request): Response
    {
        $locale = FrontendController::bootLocale();
        $query = Locales::scope(Post::query(), $locale)
            ->published()
            ->where('type', $type->slug)
            ->with(['author', 'featuredMedia'])
            ->latest('published_at');
        $posts = Hooks::applyTypedFilters(Builder::class, 'query.archive.posts', $query, $type)->paginate(max(1, min(100, (int) $type->per_page)));

        if ($posts->isEmpty() && $posts->currentPage() > 1) {
            return app(FrontendController::class)->notFound();
        }

        $request->attributes->set('qalam.no_cache', false);

        return app(ThemeRenderer::class)->render([...array_map(fn (string $t) => 'archive-'.$t, $type->templates()), 'archive-'.$type->slug, 'archive', 'index'], [
            'is_archive' => true,
            'archive' => ['type' => 'post_type'] + self::typeData($type),
            'post_type' => self::typeData($type),
            'posts' => $posts->getCollection()->map(fn (Post $p) => ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => $type->plural, 'description' => $type->description, 'canonical' => ViewData::link('/'.Permalinks::type($type->slug))],
        ]);
    }

    public static function typeData(ContentType $type): array
    {
        return (array) Hooks::applyTypedFilters('array', 'display.type.data', [
            'name' => $type->plural,
            'singular' => $type->name,
            'slug' => $type->slug,
            'description' => (string) $type->description,
            'icon' => (string) $type->icon,
            'url' => ViewData::link('/'.Permalinks::type($type->slug)),
        ], $type);
    }

    public static function url(string $url, Post $post): string
    {
        return ContentTypes::type($post->type) ? ViewData::link('/'.Permalinks::type($post->type).'/'.rawurlencode($post->slug), $post->locale) : $url;
    }

    /**
     * True when Qalam Memberships restricts this post and the visitor may not read it: its field
     * values are part of the post and stay hidden too (this filter runs after the members gate).
     */
    public static function locked(Post $post): bool
    {
        try {
            $active = class_exists(\QalamMemberships\Access::class) && app(\App\Plugins\PluginManager::class)->isActive('qalam-memberships');
        } catch (\Throwable) {
            $active = false;
        }

        if (! $active) {
            return false;
        }

        try {
            $rule = \QalamMemberships\Access::rule($post->id);

            return $rule !== null && ! \QalamMemberships\Access::allows(\QalamMemberships\Access::member(), $rule->plan_ids);
        } catch (\Throwable $e) {
            report($e);

            return true;
        }
    }

    public static function display(string $html, Post $post): string
    {
        if (self::locked($post)) {
            return $html;
        }

        $groups = ContentTypes::groupsFor($post->type)->where('show_on_frontend', true);
        $values = Values::forTheme($post);

        if ($groups->isEmpty() || $values === []) {
            return $html;
        }

        $sections = $groups->map(fn (FieldGroup $g) => [
            'title' => $g->title,
            'rows' => collect((array) $g->fields)
                ->filter(fn ($f) => array_key_exists($f['name'] ?? '', $values) && $values[$f['name']] !== null && $values[$f['name']] !== false && $values[$f['name']] !== [])
                ->map(fn ($f) => ['label' => $f['label'] ?? $f['name'], 'type' => $f['type'] ?? 'text', 'value' => $values[$f['name']], 'text' => $values[$f['name'].'_label'] ?? null, 'subfields' => array_values(Values::subfields($f)), 'layouts' => array_map(fn (array $l) => array_values($l['subfields']), Values::layouts($f))])
                ->values()->all(),
        ])->filter(fn ($s) => $s['rows'] !== [])->values()->all();

        return $sections === [] ? $html : $html.view('content.display', ['sections' => $sections])->render();
    }

    public static function sitemap(array $urls): array
    {
        foreach (ContentTypes::types() as $type) {
            if ($type->has_archive) {
                $urls[] = ['loc' => ViewData::link('/'.Permalinks::type($type->slug)), 'lastmod' => null];
            }

            Post::query()->published()->where('type', $type->slug)->where('noindex', false)->select(['id', 'type', 'slug', 'locale', 'updated_at'])
                ->orderBy('id')->each(function (Post $post) use (&$urls) {
                    $urls[] = ['loc' => ViewData::postUrl($post), 'lastmod' => $post->updated_at];
                });
        }

        return $urls;
    }
}
