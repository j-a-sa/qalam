<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Entries;

use App\Content\ContentTypes;
use App\Content\Models\ContentType;
use App\Filament\Resources\Content\Entries\Pages\CreateEntry;
use App\Filament\Resources\Content\Entries\Pages\EditEntry;
use App\Filament\Resources\Content\Entries\Pages\ListEntries;
use App\Filament\Resources\Posts\PostForm;
use App\Filament\Resources\Posts\PostResource;
use App\Filament\Resources\Posts\PostTable;
use App\Models\Post;
use Filament\Navigation\NavigationItem;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class EntryResource extends PostResource
{
    protected static ?string $slug = 'entries';

    protected static ?int $navigationSort = 10;

    public const TYPE = ContentTypes::ENTRY;

    public static function getModelLabel(): string
    {
        return __('fields.entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fields.entries');
    }

    public static function canViewAny(): bool
    {
        return ContentTypes::types()->isNotEmpty() && parent::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = Post::query()
            ->whereIn('type', ContentTypes::types()->keys()->all() ?: ['-'])
            ->withoutGlobalScopes([SoftDeletingScope::class]);

        $user = auth()->user();

        if ($user && ! $user->can('posts.edit_any')) {
            $query->where('author_id', $user->id);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return PostForm::configure($schema, ContentTypes::ENTRY);
    }

    public static function table(Table $table): Table
    {
        $table = PostTable::configure($table, ContentTypes::ENTRY);

        return $table->pushColumns([
            TextColumn::make('type')->label(__('fields.type'))->badge()
                ->formatStateUsing(fn (string $state) => ContentTypes::type($state)?->name ?? $state)
                ->toggleable(),
        ]);
    }

    public static function getNavigationItems(): array
    {
        if (! static::canViewAny()) {
            return [];
        }

        return ContentTypes::types()->values()->map(fn (ContentType $type, int $i) => NavigationItem::make($type->plural)
            ->group(static::getNavigationGroup())
            ->icon($type->icon ?: 'heroicon-o-rectangle-stack')
            ->sort(static::getNavigationSort() + $i)
            ->url(ListEntries::getUrl(['tab' => $type->slug]))
            ->isActiveWhen(fn () => request()->routeIs(static::getRouteBaseName().'.*') && (request()->query('tab', request()->query('type')) === $type->slug
                || (($record = request()->route('record')) && Post::query()->whereKey($record)->value('type') === $type->slug))))
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEntries::route('/'),
            'create' => CreateEntry::route('/create'),
            'edit' => EditEntry::route('/{record}/edit'),
        ];
    }
}
