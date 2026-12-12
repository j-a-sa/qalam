<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts;

use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Models\Post;
use App\Search\SearchService;
use BackedEnum;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use UnitEnum;

class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static ?string $slug = 'posts';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public const TYPE = Post::TYPE_POST;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getModelLabel(): string
    {
        return __('content.posts.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.posts.plural');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('posts.view_any') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('posts.create') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('type', static::TYPE)
            ->withoutGlobalScopes([SoftDeletingScope::class]);

        $user = auth()->user();

        if ($user && ! $user->can('posts.edit_any')) {
            $query->where('author_id', $user->id);
        }

        return $query;
    }

    public static function getGlobalSearchResults(string $search): Collection
    {
        $ids = app(SearchService::class)->adminIds($search, 100);

        if ($ids === []) {
            return collect();
        }

        return static::getGlobalSearchEloquentQuery()
            ->whereNull('posts.deleted_at')
            ->whereIn('posts.id', $ids)
            ->get(['posts.id', 'posts.type', 'posts.title', 'posts.status', 'posts.author_id', 'posts.locale'])
            ->sortBy(fn (Post $post) => array_search($post->id, $ids, true))
            ->take(static::getGlobalSearchResultsLimit())
            ->map(fn (Post $post) => ($url = static::getGlobalSearchResultUrl($post)) === null ? null : new GlobalSearchResult(
                title: (string) $post->title,
                url: $url,
                details: [__('content.fields.status') => __('content.status.'.$post->status)],
            ))
            ->filter()
            ->values();
    }

    public static function form(Schema $schema): Schema
    {
        return PostForm::configure($schema, static::TYPE);
    }

    public static function table(Table $table): Table
    {
        return PostTable::configure($table, static::TYPE);
    }

    public static function getRelations(): array
    {
        return [RevisionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }
}
