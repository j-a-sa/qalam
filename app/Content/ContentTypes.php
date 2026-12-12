<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\ContentType;
use App\Content\Models\FieldGroup;
use Illuminate\Support\Collection;
use Throwable;

final class ContentTypes
{
    public const ENTRY = 'qalam-entry';

    /** The location of field groups shown on the Site options page instead of a post form. */
    public const OPTIONS = 'qalam-options';

    public const SLUG = '/^[a-z][a-z0-9-]{1,29}$/';

    private static ?Collection $types = null;

    private static ?Collection $groups = null;

    private static array $registered = [];

    public static function forget(): void
    {
        self::$types = null;
        self::$groups = null;
    }

    /**
     * Registers a content type from code, usually in a plugin's register(). Options: name and plural
     * (a string or ['ar' => ..., 'en' => ...]), description, icon (a Heroicon name), supports (any of
     * ContentType::SUPPORTS; ContentType::DEFAULT_SUPPORTS when missing), has_archive, per_page, sort and templates (extra
     * template names tried before single-{slug} and archive-{slug}). A type the site owner created
     * with the same slug wins.
     */
    public static function register(string $slug, array $options): void
    {
        if (! preg_match(self::SLUG, $slug) || in_array($slug, ContentType::RESERVED, true)) {
            throw new \InvalidArgumentException(__('fields.errors.type_slug', ['slug' => $slug]));
        }

        $supports = $options['supports'] ?? null;

        self::$registered[$slug] = [
            'labels' => [
                'name' => $options['name'] ?? $slug,
                'plural' => $options['plural'] ?? $options['name'] ?? $slug,
                'description' => $options['description'] ?? null,
            ],
            'name' => $slug,
            'plural' => $slug,
            'description' => null,
            'icon' => $options['icon'] ?? null,
            'supports' => is_array($supports) ? array_values(array_intersect($supports, ContentType::SUPPORTS)) : null,
            'has_archive' => (bool) ($options['has_archive'] ?? true),
            'per_page' => max(1, min(100, (int) ($options['per_page'] ?? 12))),
            'sort' => (int) ($options['sort'] ?? 100),
            'templates' => array_values(array_filter((array) ($options['templates'] ?? []), 'is_string')),
        ];
        self::$types = null;
    }

    public static function unregister(string $slug): void
    {
        unset(self::$registered[$slug]);
        self::$types = null;
    }

    public static function types(): Collection
    {
        if (self::$types === null) {
            try {
                $stored = ContentType::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get()->keyBy('slug');
            } catch (Throwable) {
                $stored = collect();
            }

            foreach (self::$registered as $slug => $definition) {
                if (! $stored->has($slug)) {
                    $stored->put($slug, (new ContentType)->forceFill(['slug' => $slug, 'is_active' => true, 'registered' => true] + $definition));
                }
            }

            self::$types = $stored->sortBy(fn (ContentType $type) => [(int) $type->sort, (int) $type->id])->keyBy('slug');
        }

        return self::$types;
    }

    public static function byBase(?string $base): ?ContentType
    {
        return $base === null ? null : self::types()->first(fn (ContentType $type, string $slug) => Permalinks::type($slug) === $base);
    }

    public static function allows(?string $type, string $feature): bool
    {
        $definition = self::type($type);

        return $definition !== null && $definition->allows($feature);
    }

    public static function type(?string $slug): ?ContentType
    {
        return $slug === null ? null : self::types()->get($slug);
    }

    public static function groups(): Collection
    {
        if (self::$groups === null) {
            try {
                self::$groups = FieldGroup::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
            } catch (Throwable) {
                self::$groups = collect();
            }
        }

        return self::$groups;
    }

    public static function groupsFor(?string $type, ?string $position = null): Collection
    {
        return self::groups()
            ->filter(fn (FieldGroup $g) => $type !== null && in_array($type, (array) $g->locations, true))
            ->when($position, fn (Collection $c) => $c->where('position', $position))
            ->values();
    }

    public static function fieldsFor(?string $type): array
    {
        return self::groupsFor($type)->flatMap(fn (FieldGroup $g) => (array) $g->fields)->keyBy('name')->all();
    }

    public static function locations(): array
    {
        return ['post' => __('content.posts.plural'), 'page' => __('content.pages.plural')]
            + self::types()->map(fn (ContentType $type) => $type->plural)->all()
            + [self::OPTIONS => __('fields.site_options')];
    }
}
