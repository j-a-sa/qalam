<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Taxonomies;

use App\Content\Models\ContentType;
use App\Content\Models\Taxonomy;
use App\Filament\Concerns\InAdminHub;
use App\Filament\Resources\Content\Taxonomies\Pages\CreateTaxonomy;
use App\Filament\Resources\Content\Taxonomies\Pages\EditTaxonomy;
use App\Filament\Resources\Content\Taxonomies\Pages\ListTaxonomies;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class TaxonomyResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Taxonomy::class;

    protected static ?string $slug = 'taxonomies';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 77;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('fields.taxonomies');
    }

    public static function getModelLabel(): string
    {
        return __('fields.taxonomy');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fields.taxonomies');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('fields.'.$key);

        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label($t('singular'))->placeholder($t('taxonomy_singular_example'))->required()->maxLength(80),
                TextInput::make('plural')->label($t('plural'))->placeholder($t('taxonomy_plural_example'))->required()->maxLength(80),
                TextInput::make('slug')->label($t('slug'))->helperText($t('taxonomy_slug_help'))->required()->maxLength(30)
                    ->extraInputAttributes(['dir' => 'ltr'])
                    ->rule('regex:/^[a-z][a-z0-9-]{1,29}$/')
                    ->notIn(fn () => [...ContentType::RESERVED, ...ContentType::query()->pluck('slug')->all()])
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit')
                    ->dehydrateStateUsing(fn (?string $state) => Str::lower(trim((string) $state))),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
                CheckboxList::make('types')->label($t('taxonomy_types'))->helperText($t('taxonomy_types_help'))
                    ->options(fn () => ContentType::query()->orderBy('sort')->pluck('plural', 'slug')->all())
                    ->required()->columns(3)->columnSpanFull(),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
            Section::make($t('terms'))->schema([
                Repeater::make('terms')
                    ->label($t('terms'))
                    ->hiddenLabel()
                    ->relationship()
                    ->orderColumn('sort')
                    ->columns(2)
                    ->defaultItems(0)
                    ->addActionLabel($t('add_term'))
                    ->itemLabel(fn (array $state) => $state['name'] ?? null)
                    ->schema([
                        TextInput::make('name')->label($t('term_name'))->required()->maxLength(120),
                        TextInput::make('slug')->label($t('slug'))->helperText($t('term_slug_help'))->maxLength(120)->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('description')->label($t('description'))->maxLength(500)->columnSpanFull(),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('fields.'.$key);

        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('plural')->label($t('plural'))->searchable(),
                TextColumn::make('slug')->label($t('slug'))->formatStateUsing(fn (string $state) => '/'.$state.'/'),
                TextColumn::make('types')->label($t('taxonomy_types'))->badge()
                    ->formatStateUsing(fn (string $state) => ContentType::query()->where('slug', $state)->value('plural') ?? $state),
                TextColumn::make('terms_count')->label($t('terms'))->counts('terms'),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxonomies::route('/'),
            'create' => CreateTaxonomy::route('/create'),
            'edit' => EditTaxonomy::route('/{record}/edit'),
        ];
    }
}
