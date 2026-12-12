<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Groups;

use App\Content\ContentTypes;
use App\Content\Models\FieldGroup;
use App\Filament\Concerns\InAdminHub;
use App\Filament\Resources\Content\Groups\Pages\CreateFieldGroup;
use App\Filament\Resources\Content\Groups\Pages\EditFieldGroup;
use App\Filament\Resources\Content\Groups\Pages\ListFieldGroups;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class FieldGroupResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = FieldGroup::class;

    protected static ?string $slug = 'field-groups';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?int $navigationSort = 77;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('fields.groups');
    }

    public static function getModelLabel(): string
    {
        return __('fields.group');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fields.groups');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function fieldTypes(): array
    {
        return collect(FieldGroup::TYPES)->mapWithKeys(fn ($type) => [$type => __('fields.field_types.'.$type)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('fields.'.$key);

        return $schema->columns(3)->components([
            Section::make()->columnSpan(2)->schema([
                TextInput::make('title')->label($t('group_title'))->required()->maxLength(120),
                Repeater::make('fields')
                    ->label($t('fields'))
                    ->required()
                    ->minItems(1)
                    ->maxItems(40)
                    ->reorderable()
                    ->collapsible()
                    ->columns(2)
                    ->addActionLabel($t('add_field'))
                    ->itemLabel(fn (array $state) => filled($state['label'] ?? null) ? $state['label'].' · '.($state['name'] ?? '') : null)
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                        $names = collect((array) $value)->pluck('name')->filter();

                        if ($names->count() !== $names->unique()->count()) {
                            $fail($t('duplicate_names'));
                        }
                    })
                    ->schema([
                        TextInput::make('label')->label($t('label'))->required()->maxLength(120)->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                                if (blank($get('name'))) {
                                    $slug = Str::of(Str::ascii((string) $state))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(40, '')->toString();
                                    $set('name', preg_match('/^[a-z]/', $slug) ? $slug : '');
                                }
                            }),
                        TextInput::make('name')->label($t('field_name'))->helperText($t('field_name_help'))->required()->maxLength(40)
                            ->rule('regex:/^[a-z][a-z0-9_]{0,39}$/')->extraInputAttributes(['dir' => 'ltr']),
                        Select::make('type')->label($t('field_type'))->options(static::fieldTypes())->required()->default('text')->native(false)->live(),
                        Radio::make('width')->label($t('width'))->options(['full' => $t('full'), 'half' => $t('half')])->default('full')->inline(),
                        Radio::make('calendar')->label(__('fields.calendar.label'))->options(['site' => __('fields.calendar.site'), 'gregorian' => __('fields.calendar.gregorian'), 'hijri' => __('fields.calendar.hijri')])->default('site')->inline()
                            ->visible(fn (Get $get) => $get('type') === 'date'),
                        Textarea::make('options')->label($t('options'))->helperText($t('options_help'))->rows(3)->maxLength(3000)->columnSpanFull()
                            ->visible(fn (Get $get) => $get('type') === 'select')->required(fn (Get $get) => $get('type') === 'select'),
                        static::subfields()
                            ->visible(fn (Get $get) => $get('type') === 'repeater')->required(fn (Get $get) => $get('type') === 'repeater'),
                        Repeater::make('layouts')->label($t('layouts'))->columnSpanFull()->columns(3)->minItems(1)->maxItems(20)
                            ->visible(fn (Get $get) => $get('type') === 'flexible')->required(fn (Get $get) => $get('type') === 'flexible')
                            ->addActionLabel($t('add_layout'))->collapsible()->reorderable()
                            ->itemLabel(fn (array $state) => filled($state['key'] ?? null) ? ($state['label'][app()->getLocale()] ?? $state['key']).' · '.$state['key'] : null)
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                                $keys = collect((array) $value)->pluck('key')->filter();

                                if ($keys->count() !== $keys->unique()->count()) {
                                    $fail($t('duplicate_layouts'));
                                }
                            })
                            ->schema([
                                TextInput::make('key')->label($t('layout_key'))->required()->maxLength(40)->rule('regex:/^[a-z][a-z0-9_]{0,39}$/')->extraInputAttributes(['dir' => 'ltr']),
                                TextInput::make('label.ar')->label($t('layout_label_ar'))->maxLength(120)->required(fn (Get $get) => blank($get('label.en'))),
                                TextInput::make('label.en')->label($t('layout_label_en'))->maxLength(120)->extraInputAttributes(['dir' => 'ltr'])->required(fn (Get $get) => blank($get('label.ar'))),
                                static::subfields()->required(),
                            ]),
                        CheckboxList::make('post_types')->label($t('post_types'))->columnSpanFull()
                            ->options(fn () => collect(ContentTypes::locations())->except(ContentTypes::OPTIONS)->all())
                            ->visible(fn (Get $get) => $get('type') === 'relationship')->required(fn (Get $get) => $get('type') === 'relationship'),
                        Toggle::make('multiple')->label($t('multiple'))->inline(false)->visible(fn (Get $get) => $get('type') === 'relationship'),
                        TextInput::make('help')->label($t('help'))->maxLength(200),
                        Toggle::make('required')->label($t('required'))->inline(false),
                        Select::make('show_when_field')->label($t('show_when_field'))->native(false)->placeholder($t('always'))
                            ->options(fn (Get $get) => collect((array) $get('../../fields'))
                                ->filter(fn ($f) => is_array($f) && filled($f['name'] ?? null) && ($f['name'] ?? null) !== $get('name') && ! in_array($f['type'] ?? 'text', ['repeater', 'relationship', 'flexible', 'map', 'gallery', 'richtext', 'image', 'file', 'link'], true))
                                ->mapWithKeys(fn ($f) => [$f['name'] => ($f['label'] ?? $f['name']).' · '.$f['name']])->all())
                            ->live(),
                        TextInput::make('show_when_value')->label($t('show_when_value'))->helperText($t('show_when_value_help'))->maxLength(120)
                            ->visible(fn (Get $get) => filled($get('show_when_field'))),
                    ]),
            ]),
            Section::make($t('placement'))->columnSpan(1)->schema([
                CheckboxList::make('locations')->label($t('locations'))->options(fn () => ContentTypes::locations())->required(),
                Radio::make('position')->label($t('position'))->options(['main' => $t('main'), 'side' => $t('side')])->default('main')->required(),
                Toggle::make('show_on_frontend')->label($t('show_on_frontend'))->helperText($t('show_on_frontend_help')),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
        ]);
    }

    /** The fields of a repeater row or a flexible layout: simple types only. */
    public static function subfields(): Repeater
    {
        $t = fn (string $key) => __('fields.'.$key);

        return Repeater::make('subfields')->label($t('subfields'))->columnSpanFull()->columns(3)->minItems(1)->maxItems(15)
            ->addActionLabel($t('add_field'))
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                $names = collect((array) $value)->pluck('name')->filter();

                if ($names->count() !== $names->unique()->count()) {
                    $fail($t('duplicate_names'));
                }
            })
            ->schema([
                TextInput::make('label')->label($t('label'))->required()->maxLength(120),
                TextInput::make('name')->label($t('field_name'))->required()->maxLength(40)->rule('regex:/^[a-z][a-z0-9_]{0,39}$/')->extraInputAttributes(['dir' => 'ltr']),
                Select::make('type')->label($t('field_type'))->options(fn () => collect(FieldGroup::SUBTYPES)->mapWithKeys(fn ($type) => [$type => __('fields.field_types.'.$type)])->all())->required()->default('text')->native(false)->live(),
                Textarea::make('options')->label($t('options'))->helperText($t('options_help'))->rows(2)->maxLength(3000)->columnSpanFull()
                    ->visible(fn (Get $get) => $get('type') === 'select')->required(fn (Get $get) => $get('type') === 'select'),
            ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('fields.'.$key);

        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('title')->label($t('group_title'))->searchable(),
                TextColumn::make('locations')->label($t('locations'))->badge()
                    ->formatStateUsing(fn (string $state) => ContentTypes::locations()[$state] ?? $state),
                TextColumn::make('fields')->label($t('fields'))->state(fn (FieldGroup $record) => count((array) $record->fields)),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([ReplicateAction::make()->iconButton(), EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFieldGroups::route('/'),
            'create' => CreateFieldGroup::route('/create'),
            'edit' => EditFieldGroup::route('/{record}/edit'),
        ];
    }
}
