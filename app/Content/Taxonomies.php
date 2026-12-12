<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\Taxonomy;
use App\Content\Models\Term;
use App\Http\Controllers\FrontendController;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use App\Themes\ViewData;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Custom taxonomies for custom content types (e.g. "City" and "Property type" for Properties):
 * terms are chosen in the entry sidebar, listed in themes as post.terms.{taxonomy}, and each
 * term has an archive at /{taxonomy}/{term}.
 */
final class Taxonomies
{
    private static ?Collection $all = null;

    public static function forget(): void
    {
        self::$all = null;
    }

    public static function all(): Collection
    {
        if (self::$all === null) {
            try {
                self::$all = Taxonomy::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get()->keyBy('slug');
            } catch (Throwable) {
                self::$all = collect();
            }
        }

        return self::$all;
    }

    public static function find(?string $slug): ?Taxonomy
    {
        return $slug === null ? null : self::all()->get($slug);
    }

    public static function forType(?string $type): Collection
    {
        return self::all()->filter(fn (Taxonomy $t) => $type !== null && in_array($type, (array) $t->types, true));
    }

    public static function formGroup(): ?Group
    {
        $taxonomies = self::all();

        if ($taxonomies->isEmpty()) {
            return null;
        }

        return Group::make([
            Section::make(__('fields.taxonomies'))->schema($taxonomies->map(fn (Taxonomy $taxonomy) => Select::make((string) $taxonomy->id)
                ->label($taxonomy->plural)
                ->multiple()
                ->searchable()
                ->preload()
                ->options(fn () => Term::query()->where('taxonomy_id', $taxonomy->id)->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                ->createOptionForm([TextInput::make('name')->label(__('fields.term_name'))->required()->maxLength(120)])
                ->createOptionUsing(fn (array $data) => Term::query()->create(['taxonomy_id' => $taxonomy->id, 'name' => strip_tags((string) $data['name'])])->getKey())
                ->visible(fn (Get $get, ?Post $record) => in_array($record?->type ?? $get('../type') ?? $get('type'), (array) $taxonomy->types, true)))
                ->values()->all()),
        ])
            ->statePath('qalam_terms')
            ->dehydrated(false)
            ->afterStateHydrated(function (Group $component, ?Post $record) {
                if ($record) {
                    $component->state(self::selected($record));
                }
            })
            ->saveRelationshipsUsing(fn (Post $record, ?array $state) => self::sync($record, (array) $state));
    }

    /** @return array<string, list<int>> term ids per taxonomy id */
    public static function selected(Post $post): array
    {
        return Term::query()->join('qalam_term_post', 'qalam_term_post.term_id', '=', 'qalam_terms.id')
            ->where('qalam_term_post.post_id', $post->id)
            ->get(['qalam_terms.id', 'qalam_terms.taxonomy_id'])
            ->groupBy('taxonomy_id')
            ->mapWithKeys(fn (Collection $terms, $taxonomyId) => [(string) $taxonomyId => $terms->pluck('id')->map(fn ($id) => (int) $id)->all()])
            ->all();
    }

    /** Keeps only terms of taxonomies that belong to the post's type. */
    public static function sync(Post $post, array $state): void
    {
        $allowed = self::forType($post->type)->pluck('id')->all();
        $requested = collect($state)->only(array_map('strval', $allowed))->flatten()->map(fn ($id) => (int) $id)->filter()->unique()->all();
        $ids = $requested === [] ? [] : Term::query()->whereIn('id', $requested)->whereIn('taxonomy_id', $allowed)->pluck('id')->all();

        DB::transaction(function () use ($post, $ids) {
            DB::table('qalam_term_post')->where('post_id', $post->id)->delete();
            DB::table('qalam_term_post')->insert(array_map(fn ($id) => ['term_id' => $id, 'post_id' => $post->id], $ids));
        });
    }

    /** post.terms in themes: {slug: {name, items: [{name, slug, url}]}} for each taxonomy of the type. */
    public static function forTheme(Post $post): array
    {
        $taxonomies = self::forType($post->type);

        if ($taxonomies->isEmpty()) {
            return [];
        }

        $terms = Term::query()->join('qalam_term_post', 'qalam_term_post.term_id', '=', 'qalam_terms.id')
            ->where('qalam_term_post.post_id', $post->id)
            ->orderBy('qalam_terms.sort')->orderBy('qalam_terms.name')
            ->get(['qalam_terms.*'])
            ->groupBy('taxonomy_id');

        return $taxonomies->mapWithKeys(fn (Taxonomy $taxonomy) => [$taxonomy->slug => [
            'name' => $taxonomy->plural,
            'items' => ($terms[$taxonomy->id] ?? collect())->map(fn (Term $term) => self::termData($taxonomy, $term, $post->locale))->values()->all(),
        ]])->all();
    }

    public static function resolve(array $segments, Request $request): ?Response
    {
        $taxonomy = count($segments) === 2 ? self::find($segments[0]) : null;
        $term = $taxonomy ? Term::query()->where('taxonomy_id', $taxonomy->id)->where('slug', $segments[1])->first() : null;

        if (! $term) {
            return null;
        }

        $locale = FrontendController::bootLocale();
        $types = ContentTypes::types()->filter(fn ($type, string $slug) => in_array($slug, (array) $taxonomy->types, true));
        $perPage = (int) ($types->first()?->per_page ?? 12);
        $query = Locales::scope(Post::query(), $locale)
            ->published()
            ->whereIn('type', $types->keys()->all())
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('qalam_term_post')->whereColumn('qalam_term_post.post_id', 'posts.id')->where('qalam_term_post.term_id', $term->id))
            ->with(['author', 'featuredMedia'])
            ->latest('published_at');
        $posts = Hooks::applyTypedFilters(Builder::class, 'query.taxonomy.posts', $query, $taxonomy, $term)->paginate(max(1, min(100, $perPage)));

        if ($posts->isEmpty() && $posts->currentPage() > 1) {
            return app(FrontendController::class)->notFound();
        }

        $request->attributes->set('qalam.no_cache', false);
        $data = self::termData($taxonomy, $term, $locale);

        return app(ThemeRenderer::class)->render(['taxonomy-'.$taxonomy->slug, 'archive', 'index'], [
            'is_archive' => true,
            'archive' => ['type' => 'taxonomy', 'label' => $taxonomy->name, 'taxonomy' => $taxonomy->slug, 'description' => (string) $term->description] + $data,
            'posts' => $posts->getCollection()->map(fn (Post $p) => ViewData::post($p, false))->all(),
            'pagination' => ViewData::pagination($posts),
            'seo' => ['title' => $term->name, 'description' => $term->description, 'canonical' => $data['url']],
        ]);
    }

    public static function sitemap(array $urls): array
    {
        foreach (self::all() as $taxonomy) {
            $used = Term::query()->where('taxonomy_id', $taxonomy->id)
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('qalam_term_post')->join('posts', 'posts.id', '=', 'qalam_term_post.post_id')
                    ->whereColumn('qalam_term_post.term_id', 'qalam_terms.id')->where('posts.status', Post::PUBLISHED)->whereNull('posts.deleted_at'))
                ->get();

            foreach ($used as $term) {
                $urls[] = ['loc' => self::termData($taxonomy, $term)['url'], 'lastmod' => null];
            }
        }

        return $urls;
    }

    private static function termData(Taxonomy $taxonomy, Term $term, ?string $locale = null): array
    {
        return [
            'name' => $term->name,
            'slug' => $term->slug,
            'url' => ViewData::link('/'.$taxonomy->slug.'/'.rawurlencode($term->slug), $locale),
        ];
    }
}
