<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\FieldValue;
use App\Core\Content\ContentRenderer;
use App\Core\Dates\DateSettings;
use App\Core\Dates\QalamDate;
use App\Core\Settings\Settings;
use App\Models\Media;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Themes\ViewData;

final class Values
{
    private static array $cache = [];

    /** Whether any post has field values: on sites (or requests) without any, listings run no query per post. */
    private static ?bool $any = null;

    public static function raw(Post|int|null $post): array
    {
        $id = $post instanceof Post ? $post->getKey() : $post;

        if (! $id) {
            return [];
        }

        if ($post instanceof Post && ContentTypes::fieldsFor($post->type) === []) {
            return [];
        }

        if ((self::$any ??= FieldValue::query()->exists()) === false) {
            return [];
        }

        return self::$cache[$id] ??= (array) (FieldValue::query()->where('post_id', $id)->first()?->values ?? []);
    }

    public static function store(Post $post, ?array $state): void
    {
        $allowed = ContentTypes::fieldsFor($post->type);
        $values = self::normalize($allowed, (array) $state);
        $filtered = Hooks::applyFilters('content.fields.saving', $values, $post);
        $values = is_array($filtered) ? self::normalize($allowed, $filtered) : $values;
        unset(self::$cache[$post->getKey()]);
        self::$any = null;

        if ($values === []) {
            FieldValue::query()->where('post_id', $post->getKey())->delete();
        } else {
            FieldValue::query()->updateOrCreate(['post_id' => $post->getKey()], ['values' => $values]);
        }

        unset(self::$cache[$post->getKey()]);
        Post::withTrashed()->whereKey($post->getKey())->update(['search_text' => self::searchText($post, $values)]);
        Hooks::doAction('content.fields.saved', $post, $values);
    }

    public static function searchText(Post $post, ?array $values = null): string
    {
        $values ??= $post->exists ? self::raw($post) : [];
        $words = [];

        array_walk_recursive($values, function ($value) use (&$words) {
            if (is_string($value) && ! is_numeric($value) && mb_strlen(trim($value)) > 1 && ! str_starts_with(ltrim($value), '{')) {
                $words[] = trim($value);
            }
        });

        $excerpt = trim($post->excerpt.' '.implode(' ', $words));

        return app(ContentRenderer::class)->searchText($post->title, $excerpt === '' ? null : $excerpt, $post->content_html);
    }

    /**
     * Keeps only the fields that exist, each in its stored shape: numbers, booleans, media ids, a list
     * of image ids, the editor's JSON for rich text, {url, text} for a link, HH:MM for a time,
     * {layout, values} rows for flexible content, {lat, lng, zoom, label} for a map.
     *
     * @param  array<string, array<string, mixed>>  $allowed
     */
    public static function normalize(array $allowed, array $state): array
    {
        $values = [];

        foreach ($state as $name => $value) {
            if (! isset($allowed[$name]) || $value === null || $value === '' || $value === []) {
                continue;
            }

            $values[$name] = match ($allowed[$name]['type'] ?? 'text') {
                'repeater' => self::rows($allowed[$name], $value),
                'relationship' => self::posts($allowed[$name], $value),
                'flexible' => self::flexible($allowed[$name], $value),
                'map' => self::map($value),
                'number' => is_numeric($value) ? $value + 0 : null,
                'checkbox' => (bool) $value,
                'image', 'file' => (int) (is_scalar($value) ? $value : 0) ?: null,
                'gallery' => array_values(array_unique(array_filter(array_map(fn ($id) => (int) (is_scalar($id) ? $id : 0), (array) $value)))) ?: null,
                'richtext' => is_array($value) ? self::cleanRichText($value) : null,
                'link' => self::link($value),
                'time' => is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $value) ? substr($value, 0, 5) : null,
                default => is_scalar($value) ? (string) $value : null,
            };
        }

        $values = array_filter($values, fn ($v) => $v !== null);

        return array_filter($values, fn ($v, $name) => FormBuilder::conditionMet($allowed[$name], fn (string $other) => $values[$other] ?? null), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, array<string, mixed>> a repeater's sub-fields by name, simple types only */
    public static function subfields(array $field): array
    {
        return collect((array) ($field['subfields'] ?? []))
            ->filter(fn ($f) => is_array($f) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', (string) ($f['name'] ?? '')) && in_array($f['type'] ?? 'text', \App\Content\Models\FieldGroup::SUBTYPES, true))
            ->keyBy('name')->all();
    }

    /** @return array<string, array{key: string, label: string, subfields: array<string, array<string, mixed>>}> a flexible field's layouts by key */
    public static function layouts(array $field): array
    {
        $locale = app()->getLocale();

        return collect((array) ($field['layouts'] ?? []))
            ->filter(fn ($l) => is_array($l) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', (string) ($l['key'] ?? '')))
            ->mapWithKeys(function (array $l) use ($locale) {
                $labels = array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', (array) ($l['label'] ?? [])));

                return [$l['key'] => ['key' => $l['key'], 'label' => $labels[$locale] ?? (reset($labels) ?: $l['key']), 'subfields' => self::subfields($l)]];
            })->filter(fn (array $l) => $l['subfields'] !== [])->all();
    }

    /**
     * Stored values as the post editor holds them: flexible rows as the builder's {type, data} items.
     *
     * @param  array<string, array<string, mixed>>  $fields
     */
    public static function toEditor(array $fields, array $values): array
    {
        foreach ($values as $name => $value) {
            if (($fields[$name]['type'] ?? null) === 'flexible' && is_array($value)) {
                $values[$name] = array_values(array_map(fn ($row) => ['type' => $row['layout'] ?? null, 'data' => (array) ($row['values'] ?? [])], array_filter($value, 'is_array')));
            }
        }

        return $values;
    }

    /** Rows of known layouts, each {layout, values} with only that layout's fields; from the editor ({type, data}) or stored. */
    private static function flexible(array $field, mixed $value): ?array
    {
        $layouts = self::layouts($field);
        $rows = [];

        foreach (array_slice(array_values((array) $value), 0, 50) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = $row['layout'] ?? $row['type'] ?? null;
            $data = $row['values'] ?? $row['data'] ?? null;

            if (! is_string($key) || ! isset($layouts[$key]) || ! is_array($data)) {
                continue;
            }

            $values = self::normalize($layouts[$key]['subfields'], $data);

            if ($values !== []) {
                $rows[] = ['layout' => $key, 'values' => $values];
            }
        }

        return $rows === [] ? null : $rows;
    }

    /** A point on the map: latitude and longitude in range, zoom 1-19 (15 when missing), an optional label. */
    public static function map(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $number = fn (mixed $v) => is_numeric($v) && is_finite((float) $v) ? (float) $v : null;
        $lat = $number($value['lat'] ?? null);
        $lng = $number($value['lng'] ?? null);

        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        $zoom = $number($value['zoom'] ?? null);
        $label = is_scalar($value['label'] ?? null) ? mb_substr(trim((string) $value['label']), 0, 120) : '';
        $map = ['lat' => round($lat, 7), 'lng' => round($lng, 7), 'zoom' => $zoom === null ? 15 : max(1, min(19, (int) round($zoom)))];

        return $label === '' ? $map : $map + ['label' => $label];
    }

    /** A map as themes use it: the point, an OpenStreetMap embed address around it and a link to the full map. */
    public static function presentMap(mixed $value): ?array
    {
        if (! $map = self::map($value)) {
            return null;
        }

        ['lat' => $lat, 'lng' => $lng, 'zoom' => $zoom] = $map;
        $width = 360 / (2 ** $zoom) * 1.25;
        $height = $width * 0.6 * max(0.05, cos(deg2rad($lat)));
        $f = fn (float $n) => rtrim(rtrim(sprintf('%.6F', $n), '0'), '.');
        $bbox = implode(',', [$f(max(-180, $lng - $width)), $f(max(-90, $lat - $height)), $f(min(180, $lng + $width)), $f(min(90, $lat + $height))]);

        return [
            'lat' => $lat,
            'lng' => $lng,
            'zoom' => $zoom,
            'label' => $map['label'] ?? '',
            'embed_url' => 'https://www.openstreetmap.org/export/embed.html?bbox='.$bbox.'&layer=mapnik&marker='.$f($lat).','.$f($lng),
            'url' => 'https://www.openstreetmap.org/?mlat='.$f($lat).'&mlon='.$f($lng).'#map='.$zoom.'/'.$f($lat).'/'.$f($lng),
        ];
    }

    private static function rows(array $field, mixed $value): ?array
    {
        $sub = self::subfields($field);
        $rows = array_values(array_filter(array_map(
            fn ($row) => is_array($row) ? self::normalize($sub, $row) : [],
            array_slice(array_values((array) $value), 0, 50),
        )));

        return $rows === [] ? null : $rows;
    }

    /** Ids of existing posts of the allowed types, in the order picked: one id, or a list when several are allowed. */
    private static function posts(array $field, mixed $value): int|array|null
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($id) => (int) (is_scalar($id) ? $id : 0), (array) $value))));
        $types = (array) ($field['post_types'] ?? []) ?: ['post'];
        $found = $ids === [] ? [] : Post::query()->whereIn('type', $types)->whereKey($ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ids = array_values(array_filter($ids, fn ($id) => in_array($id, $found, true)));

        if (! ($field['multiple'] ?? false)) {
            return $ids[0] ?? null;
        }

        return $ids === [] ? null : array_slice($ids, 0, 50);
    }

    /** Editor JSON with every link or source that is not http(s), mailto, tel or a path on this site removed. */
    public static function cleanRichText(array $node): ?array
    {
        $safe = fn (mixed $url) => is_string($url) && (preg_match('#^(https?:|mailto:|tel:)#i', trim($url)) || preg_match('#^/(?![/\\\\])#', trim($url)) || preg_match('#^\\#[\\w\\-]*$#', trim($url)));

        if (isset($node['attrs']) && is_array($node['attrs'])) {
            foreach (['href', 'src'] as $key) {
                if (array_key_exists($key, $node['attrs']) && $node['attrs'][$key] !== null && ! $safe($node['attrs'][$key])) {
                    return null;
                }
            }
        }

        if (isset($node['marks']) && is_array($node['marks'])) {
            $node['marks'] = array_values(array_filter($node['marks'], fn ($mark) => ! is_array($mark) || ! isset($mark['attrs']['href']) || $safe($mark['attrs']['href'])));
        }

        if (isset($node['content']) && is_array($node['content'])) {
            $node['content'] = array_values(array_filter(array_map(fn ($child) => is_array($child) ? self::cleanRichText($child) : null, $node['content'])));
        }

        return $node;
    }

    /** A link is an https/http address (or a path on this site) with optional text. */
    private static function link(mixed $value): ?array
    {
        $url = trim((string) (is_array($value) ? ($value['url'] ?? '') : (is_scalar($value) ? $value : '')));
        $text = trim((string) (is_array($value) && is_scalar($value['text'] ?? null) ? $value['text'] : ''));
        $safe = (bool) preg_match('#^https?://[^\s]+$#i', $url) || (bool) preg_match('#^/(?![/\\\\])#', $url);

        return $url !== '' && $safe ? ['url' => mb_substr($url, 0, 500), 'text' => mb_substr($text, 0, 120)] : null;
    }

    public static function forTheme(Post $post): array
    {
        $raw = self::raw($post);

        return $raw === [] ? [] : self::present(ContentTypes::fieldsFor($post->type), $raw, $post->locale);
    }

    /**
     * Values as themes use them: images as {url, srcset, alt...}, files as {url, name, size, type},
     * a gallery as a list of images, rich text as HTML, a select also as its label, flexible content
     * as rows like a repeater's with their `layout` key, a map as {lat, lng, zoom, label, embed_url, url}.
     */
    public static function present(array $fields, array $raw, ?string $locale = null): array
    {
        $out = [];

        foreach ($fields as $name => $field) {
            if (! array_key_exists($name, $raw)) {
                continue;
            }

            $value = $raw[$name];
            $out[$name] = match ($field['type'] ?? 'text') {
                'image' => ($media = Media::query()->find((int) $value)) ? ViewData::image($media, $locale) : null,
                'file' => ($media = Media::query()->find((int) $value)) ? ['url' => $media->url(), 'name' => (string) $media->original_name, 'size' => (int) $media->size, 'type' => (string) $media->mime] : null,
                'gallery' => Media::query()->whereKey((array) $value)->get()->sortBy(fn (Media $m) => array_search($m->id, (array) $value, true))
                    ->map(fn (Media $m) => ViewData::image($m, $locale))->values()->all(),
                'richtext' => is_array($value) ? (string) app(ContentRenderer::class)->tryRender($value) : '',
                'repeater' => array_map(fn ($row) => self::present(self::subfields($field), (array) $row, $locale), (array) $value),
                'relationship' => self::presentPosts($value, (bool) ($field['multiple'] ?? false)),
                'flexible' => self::presentFlexible($field, $value, $locale),
                'map' => self::presentMap($value),
                default => $value,
            };

            if (($field['type'] ?? '') === 'select') {
                $out[$name.'_label'] = \App\Content\Models\FieldGroup::options($field['options'] ?? '')[$value] ?? $value;
            }

            if (($field['type'] ?? '') === 'date' && is_string($value) && $value !== '') {
                $out[$name.'_label'] = self::formatDate($field, $value, $locale);
            }
        }

        return $out;
    }

    /** Flexible rows as repeater rows, each with the key of its layout; rows of removed layouts are skipped. */
    private static function presentFlexible(array $field, mixed $value, ?string $locale): array
    {
        $layouts = self::layouts($field);

        return array_values(array_filter(array_map(
            fn ($row) => is_array($row) && is_string($row['layout'] ?? null) && isset($layouts[$row['layout']])
                ? ['layout' => $row['layout']] + self::present($layouts[$row['layout']]['subfields'], (array) ($row['values'] ?? []), $locale)
                : null,
            (array) $value,
        )));
    }

    /**
     * Linked published posts as themes get any post in a listing (title, url, image, excerpt), in any
     * language: members-only rules apply through the same filters as listings (post.summary_text).
     */
    private static function presentPosts(mixed $value, bool $multiple): ?array
    {
        $ids = array_map('intval', (array) $value);
        $posts = Post::query()->published()->whereKey($ids)->with(['author', 'featuredMedia'])->get()
            ->sortBy(fn (Post $p) => array_search($p->id, $ids, true))
            ->map(fn (Post $p) => ViewData::post($p, false))->values()->all();

        return $multiple ? $posts : ($posts[0] ?? null);
    }

    public static function formatDate(array $field, string $value, ?string $locale = null): string
    {
        $calendar = $field['calendar'] ?? null;
        $settings = app(Settings::class)->group('datetime');

        if (in_array($calendar, ['gregorian', 'hijri'], true)) {
            $settings['calendar'] = $calendar;
        }

        return app(QalamDate::class)->format($value, false, $locale, DateSettings::fromArray($settings));
    }

    public static function forget(): void
    {
        self::$cache = [];
        self::$any = null;
    }
}
