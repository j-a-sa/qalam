<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Models\Category;
use App\Models\Tag;
use App\Support\Locales;
use App\Themes\ViewData;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Categories and tags in different languages that are the same term: they share a `translation_group`,
 * one term per language, like posts (Translations). Used for hreflang, the sitemap and the language switcher.
 */
final class TermTranslations
{
    /** @return Collection<string, Category|Tag> the term and its linked versions, by language */
    public static function of(Category|Tag $term): Collection
    {
        if (! $term->translation_group) {
            return collect([(string) $term->locale => $term]);
        }

        return $term::query()
            ->where('translation_group', $term->translation_group)
            ->get()
            ->keyBy('locale')
            ->put((string) $term->locale, $term);
    }

    /** @return array<string, string> language code => address of each version, for enabled languages */
    public static function urls(Category|Tag $term, string $taxonomy): array
    {
        $urls = [];

        foreach (self::of($term) as $locale => $version) {
            if (Locales::isEnabled((string) $locale)) {
                $urls[(string) $locale] = ViewData::link('/'.\App\Content\Permalinks::base($taxonomy).'/'.rawurlencode($version->slug), (string) $locale);
            }
        }

        return $urls;
    }

    /**
     * Makes the two terms versions of each other. Members of the second term's group in a language the
     * first already has leave it. False when they cannot be versions of each other.
     */
    public static function link(Category|Tag $term, Category|Tag $translation): bool
    {
        if ($term->is($translation) || $term::class !== $translation::class || $term->locale === $translation->locale) {
            return false;
        }

        $group = $term->translation_group ?: $translation->translation_group ?: (string) Str::ulid();
        $members = self::of($term);

        foreach (self::of($translation) as $locale => $member) {
            if (! isset($members[$locale])) {
                $members[$locale] = $member;
            } elseif (! $member->is($members[$locale])) {
                $member->forceFill(['translation_group' => null])->saveQuietly();
            }
        }

        foreach ($members as $member) {
            $member->forceFill(['translation_group' => $group])->saveQuietly();
        }

        return true;
    }

    /** Takes the term out of its group; a group left with one term is dissolved. */
    public static function unlink(Category|Tag $term): void
    {
        if (! $term->translation_group) {
            return;
        }

        $rest = $term::query()->where('translation_group', $term->translation_group)->whereKeyNot($term->getKey())->get();
        $term->forceFill(['translation_group' => null])->saveQuietly();

        if ($rest->count() === 1) {
            $rest->first()->forceFill(['translation_group' => null])->saveQuietly();
        }
    }

    /** The "Translation of" field for the category and tag forms, shown on a multilingual site. */
    public static function field(string $model): Select
    {
        return Select::make('translation_of')
            ->label(__('content.fields.translation_of'))
            ->helperText(__('content.help.term_translation'))
            ->options(function (Get $get, $record) use ($model) {
                return $model::query()
                    ->where('locale', '!=', (string) $get('locale'))
                    ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                    ->orderBy('name')
                    ->limit(500)
                    ->get(['id', 'name', 'locale'])
                    ->mapWithKeys(fn ($term) => [$term->id => $term->name.' ('.Locales::name((string) $term->locale).')'])
                    ->all();
            })
            ->searchable()
            ->afterStateHydrated(fn (Select $component, $record) => $component->state($record ? self::of($record)->except((string) $record->locale)->first()?->getKey() : null))
            ->dehydrated(false)
            ->saveRelationshipsUsing(function ($record, $state) use ($model) {
                $current = self::of($record)->except((string) $record->locale)->first()?->getKey();

                if ((string) $state === (string) $current) {
                    return;
                }

                self::unlink($record);
                $other = $state ? $model::query()->find($state) : null;

                if ($other) {
                    self::link($record->refresh(), $other);
                }
            })
            ->visible(fn () => Locales::multilingual());
    }
}
