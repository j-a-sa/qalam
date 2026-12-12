<?php

declare(strict_types=1);

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class PageResource extends PostResource
{
    protected static ?string $slug = 'pages';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document';

    protected static ?int $navigationSort = 2;

    public const TYPE = Post::TYPE_PAGE;

    public static function getModelLabel(): string
    {
        return __('content.pages.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.pages.plural');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return Post::query()
            ->where('type', static::TYPE)
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
