<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Concerns\HookedComponents;
use App\Models\Category;
use App\Plugins\Hooks;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getModelLabel(): string
    {
        return __('content.categories.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.categories.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(HookedComponents::schema(Hooks::applyTypedFilters('array', 'admin.categories.form', [
            TextInput::make('name')->label(__('content.fields.name'))->required()->maxLength(120),
            TextInput::make('slug')->label(__('content.fields.slug'))->helperText(__('content.help.slug'))->maxLength(190),
            Select::make('parent_id')
                ->label(__('content.fields.parent'))
                ->relationship('parent', 'name', fn (Builder $query, ?Category $record) => $query->when($record, fn (Builder $q) => $q->whereKeyNot($record->getKey())))
                ->searchable()
                ->preload(),
            Select::make('locale')
                ->label(__('content.fields.locale'))
                ->options(collect(config('qalam.locales'))->map(fn (array $l) => $l['name'])->all())
                ->default(fn () => qalam_setting('general.default_locale', config('app.locale')))
                ->required()
                ->native(false),
            \App\Core\Content\TermTranslations::field(Category::class),
            Textarea::make('description')->label(__('content.fields.description'))->rows(3)->columnSpanFull(),
        ], $schema)));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => Hooks::applyTypedFilters(Builder::class, 'admin.categories.query', $query))
            ->columns(HookedComponents::columns(Hooks::applyTypedFilters('array', 'admin.categories.columns', [
                TextColumn::make('name')->label(__('content.fields.name'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('content.fields.slug')),
                TextColumn::make('parent.name')->label(__('content.fields.parent')),
                TextColumn::make('posts_count')->counts('posts')->label(__('content.posts.plural')),
            ], $table)))
            ->filters(HookedComponents::filters(Hooks::applyTypedFilters('array', 'admin.categories.filters', [], $table)))
            ->recordActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.categories.actions', [EditAction::make(), DeleteAction::make()], $table)))
            ->toolbarActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.categories.bulk_actions', [], $table)))
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
