<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tags;

use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Tags\Pages\CreateTag;
use App\Filament\Resources\Tags\Pages\EditTag;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\Tag;
use App\Plugins\Hooks;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TagResource extends Resource
{
    protected static ?string $model = Tag::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-hashtag';

    protected static ?int $navigationSort = 4;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getModelLabel(): string
    {
        return __('content.tags.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.tags.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(HookedComponents::schema(Hooks::applyTypedFilters('array', 'admin.tags.form', [
            TextInput::make('name')->label(__('content.fields.name'))->required()->maxLength(120),
            TextInput::make('slug')->label(__('content.fields.slug'))->helperText(__('content.help.slug'))->maxLength(190),
            Select::make('locale')
                ->label(__('content.fields.locale'))
                ->options(collect(config('qalam.locales'))->map(fn (array $l) => $l['name'])->all())
                ->default(fn () => qalam_setting('general.default_locale', config('app.locale')))
                ->required()
                ->native(false),
            \App\Core\Content\TermTranslations::field(Tag::class),
        ], $schema)));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => Hooks::applyTypedFilters(Builder::class, 'admin.tags.query', $query))
            ->columns(HookedComponents::columns(Hooks::applyTypedFilters('array', 'admin.tags.columns', [
                TextColumn::make('name')->label(__('content.fields.name'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('content.fields.slug')),
                TextColumn::make('posts_count')->counts('posts')->label(__('content.posts.plural')),
            ], $table)))
            ->filters(HookedComponents::filters(Hooks::applyTypedFilters('array', 'admin.tags.filters', [], $table)))
            ->recordActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.tags.actions', [EditAction::make(), DeleteAction::make()], $table)))
            ->toolbarActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.tags.bulk_actions', [], $table)))
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTags::route('/'),
            'create' => CreateTag::route('/create'),
            'edit' => EditTag::route('/{record}/edit'),
        ];
    }
}
