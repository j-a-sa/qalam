<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\FieldGroup;
use App\Models\Media;
use App\Models\Post;
use Filament\Forms\Components\Builder as BlockBuilder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

final class FormBuilder
{
    public static function components(string $formType, string $position): array
    {
        $groups = $formType === ContentTypes::ENTRY
            ? ContentTypes::groups()->filter(fn (FieldGroup $g) => $g->position === $position && array_intersect((array) $g->locations, ContentTypes::types()->keys()->all()) !== [])
            : ContentTypes::groupsFor($formType, $position);

        if ($groups->isEmpty()) {
            return [];
        }

        return [
            Group::make($groups->map(fn (FieldGroup $group) => self::section($group, $formType))->values()->all())
                ->statePath('qalam_fields')
                ->dehydrated(false)
                ->afterStateHydrated(function (Group $component, ?Post $record) {
                    if ($record) {
                        $component->state(array_replace((array) $component->getState(), Values::toEditor(ContentTypes::fieldsFor($record->type), Values::raw($record))));
                    }
                })
                ->saveRelationshipsUsing(fn (Post $record, ?array $state) => Values::store($record, array_replace(Values::raw($record), (array) $state))),
        ];
    }

    public static function section(FieldGroup $group, string $formType): Section
    {
        $controllers = collect((array) $group->fields)->pluck('show_when_field')->filter()->unique()->all();
        $section = Section::make($group->title)
            ->columns(2)
            ->schema(collect((array) $group->fields)->map(fn (array $field) => self::field($field, in_array($field['name'] ?? null, $controllers, true)))->filter()->values()->all());

        if ($formType === ContentTypes::ENTRY) {
            $section->visible(fn (Get $get, ?Post $record) => in_array($record?->type ?? $get('../type') ?? $get('type'), (array) $group->locations, true));
        }

        return $section;
    }

    public static function field(array $field, bool $live = false): ?Component
    {
        $component = self::input($field);

        if (! $component) {
            return null;
        }

        if ($live && method_exists($component, 'live')) {
            $component->live();
        }

        if (filled($field['show_when_field'] ?? null)) {
            $component->visible(fn (Get $get) => self::conditionMet($field, fn (string $name) => $get($name)));
        }

        return $component;
    }

    /**
     * Whether a field with "show only when" is shown: the other field has the given value (for Yes/No,
     * 1 or 0; for a several-choice field, one of them), or any value when none is given.
     */
    public static function conditionMet(array $field, callable $value): bool
    {
        $other = (string) ($field['show_when_field'] ?? '');

        if ($other === '') {
            return true;
        }

        $current = $value($other);
        $expected = trim((string) ($field['show_when_value'] ?? ''));

        if ($expected === '') {
            return ! in_array($current, [null, '', false, []], true);
        }

        if (is_bool($current)) {
            return $current === in_array(mb_strtolower($expected), ['1', 'true', 'yes', 'نعم'], true);
        }

        if (is_array($current)) {
            return in_array($expected, array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $current), true);
        }

        return is_scalar($current) && (string) $current === $expected;
    }

    private static function input(array $field): ?Component
    {
        $name = (string) ($field['name'] ?? '');

        if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name)) {
            return null;
        }

        $label = (string) ($field['label'] ?? $name);
        $required = (bool) ($field['required'] ?? false);
        $span = ($field['width'] ?? 'full') === 'half' ? 1 : 'full';

        if (($field['type'] ?? 'text') === 'link') {
            return Fieldset::make($label)->statePath($name)->columns(2)->columnSpan($span)->schema([
                TextInput::make('url')->label(__('fields.link_url'))->required($required)->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])
                    ->rule('regex:#^(https?://\S+|/(?![/\\\\])\S*)$#i')->helperText(filled($field['help'] ?? null) ? (string) $field['help'] : null),
                TextInput::make('text')->label(__('fields.link_text'))->maxLength(120),
            ]);
        }

        if (($field['type'] ?? 'text') === 'repeater') {
            $sub = collect((array) ($field['subfields'] ?? []))
                ->filter(fn ($f) => is_array($f) && in_array($f['type'] ?? 'text', FieldGroup::SUBTYPES, true))
                ->map(fn (array $f) => self::input($f))->filter()->values()->all();

            return $sub === [] ? null : Repeater::make($name)->label($label)->schema($sub)->columns(2)->maxItems(50)->collapsible()->reorderable()
                ->helperText(filled($field['help'] ?? null) ? (string) $field['help'] : null)->required($required)->columnSpan('full')
                ->addActionLabel(__('fields.add_row'));
        }

        if (($field['type'] ?? 'text') === 'flexible') {
            $blocks = collect(Values::layouts($field))
                ->map(fn (array $layout) => Block::make($layout['key'])->label($layout['label'])->columns(2)
                    ->schema(collect($layout['subfields'])->map(fn (array $f) => self::input($f))->filter()->values()->all()))
                ->values()->all();

            return $blocks === [] ? null : BlockBuilder::make($name)->label($label)->blocks($blocks)->maxItems(50)->collapsible()->reorderable()
                ->helperText(filled($field['help'] ?? null) ? (string) $field['help'] : null)->required($required)->columnSpan('full')
                ->addActionLabel(__('fields.add_row'));
        }

        if (($field['type'] ?? 'text') === 'map') {
            $point = fn (Get $get) => filled($get('lat')) || filled($get('lng'));

            return Fieldset::make($label)->statePath($name)->columns(2)->columnSpan('full')->schema([
                TextInput::make('lat')->label(__('fields.map_lat'))->numeric()->minValue(-90)->maxValue(90)->extraInputAttributes(['dir' => 'ltr'])->live(onBlur: true)
                    ->required(fn (Get $get) => $required || $point($get))
                    ->helperText(fn (Get $get) => new HtmlString('<a href="'.e(self::mapLink($get('lat'), $get('lng'), $get('zoom'))).'" target="_blank" rel="noopener noreferrer">'.e(__('fields.map_pick')).'</a>'.(filled($field['help'] ?? null) ? ' · '.e((string) $field['help']) : ''))),
                TextInput::make('lng')->label(__('fields.map_lng'))->numeric()->minValue(-180)->maxValue(180)->extraInputAttributes(['dir' => 'ltr'])->live(onBlur: true)
                    ->required(fn (Get $get) => $required || $point($get)),
                TextInput::make('zoom')->label(__('fields.map_zoom'))->integer()->minValue(1)->maxValue(19)->default(15)->live(onBlur: true),
                TextInput::make('label')->label(__('fields.map_label'))->maxLength(120),
            ]);
        }

        if (($field['type'] ?? 'text') === 'relationship') {
            return self::posts(Select::make($name), (array) ($field['post_types'] ?? []), (bool) ($field['multiple'] ?? false))
                ->label($label)->helperText(filled($field['help'] ?? null) ? (string) $field['help'] : null)->required($required)->columnSpan($span);
        }

        $component = match ($field['type'] ?? 'text') {
            'textarea' => Textarea::make($name)->rows(4)->maxLength(5000),
            'number' => TextInput::make($name)->numeric(),
            'url' => TextInput::make($name)->url()->maxLength(500)->extraInputAttributes(['dir' => 'ltr']),
            'email' => TextInput::make($name)->email()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
            'date' => DatePicker::make($name)->native(false)->format('Y-m-d')->displayFormat('Y-m-d'),
            'time' => TimePicker::make($name)->seconds(false)->format('H:i'),
            'select' => Select::make($name)->options(FieldGroup::options($field['options'] ?? ''))->native(false),
            'checkbox' => Toggle::make($name)->inline(false),
            'image' => self::media(Select::make($name), true),
            'gallery' => self::media(Select::make($name)->multiple()->maxItems(40), true),
            'file' => self::media(Select::make($name), false),
            'richtext' => RichEditor::make($name)->json()->toolbarButtons([['bold', 'italic', 'underline', 'link'], ['h3', 'bulletList', 'orderedList', 'blockquote']]),
            'color' => ColorPicker::make($name),
            default => TextInput::make($name)->maxLength(500),
        };

        return $component
            ->label($label)
            ->helperText(filled($field['help'] ?? null) ? (string) $field['help'] : null)
            ->required($required)
            ->columnSpan(in_array($field['type'] ?? 'text', ['richtext', 'gallery'], true) ? 'full' : $span);
    }

    /** OpenStreetMap at the entered point (or the whole map) for finding coordinates. */
    public static function mapLink(mixed $lat, mixed $lng, mixed $zoom): string
    {
        $map = Values::map(['lat' => $lat, 'lng' => $lng, 'zoom' => $zoom]);

        return $map ? (string) Values::presentMap($map)['url'] : 'https://www.openstreetmap.org/';
    }

    /** A searchable pick of one or more posts of the given types. */
    private static function posts(Select $select, array $types, bool $multiple): Select
    {
        $query = fn () => Post::query()->whereIn('type', $types === [] ? ['post'] : $types);
        $label = fn (Post $p) => $p->title ?: '#'.$p->id;

        return $select
            ->multiple($multiple)
            ->maxItems($multiple ? 50 : null)
            ->options(fn () => $query()->latest('id')->limit(50)->get()->mapWithKeys(fn (Post $p) => [$p->id => $label($p)])->all())
            ->getSearchResultsUsing(fn (string $search) => $query()->where('title', 'like', '%'.$search.'%')->limit(50)->get()->mapWithKeys(fn (Post $p) => [$p->id => $label($p)])->all())
            ->getOptionLabelUsing(fn ($value) => ($p = $query()->find($value)) ? $label($p) : null)
            ->getOptionLabelsUsing(fn (array $values) => $query()->whereKey($values)->get()->mapWithKeys(fn (Post $p) => [$p->id => $label($p)])->all())
            ->searchable();
    }

    /** A searchable pick from the media library: images only, or any uploaded file. */
    private static function media(Select $select, bool $images): Select
    {
        $query = fn () => Media::query()->when($images, fn (Builder $q) => $q->where('mime', 'like', 'image/%'));
        $label = fn (Media $m) => $m->altText() ?: $m->original_name;

        return $select
            ->options(fn () => $query()->latest('id')->limit(50)->get()->mapWithKeys(fn (Media $m) => [$m->id => $label($m)])->all())
            ->getSearchResultsUsing(fn (string $search) => $query()->where('original_name', 'like', '%'.$search.'%')->limit(50)->get()->mapWithKeys(fn (Media $m) => [$m->id => $label($m)])->all())
            ->getOptionLabelUsing(fn ($value) => ($m = $query()->find($value)) ? $label($m) : null)
            ->getOptionLabelsUsing(fn (array $values) => $query()->whereKey($values)->get()->mapWithKeys(fn (Media $m) => [$m->id => $label($m)])->all())
            ->searchable();
    }
}
