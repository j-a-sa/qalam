<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** The latest edited posts (and pages, for those who manage them), each linking to its editor. */
class RecentContent extends Widget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 3];

    protected string $view = 'admin.widgets.recent-content';

    public static function canView(): bool
    {
        return PostResource::canViewAny();
    }

    /** @return Collection<int, Post> */
    public function records(): Collection
    {
        $types = PageResource::canViewAny() ? [Post::TYPE_POST, Post::TYPE_PAGE] : [Post::TYPE_POST];
        $query = Post::query()->whereIn('type', $types)->latest('updated_at')->limit(5);
        $user = auth()->user();

        if ($user && ! $user->can('posts.edit_any')) {
            $query->where('author_id', $user->id);
        }

        return $query->get();
    }

    public function editUrl(Post $post): string
    {
        return $post->type === Post::TYPE_PAGE
            ? PageResource::getUrl('edit', ['record' => $post])
            : PostResource::getUrl('edit', ['record' => $post]);
    }

    public function allUrl(): string
    {
        return PostResource::getUrl('index');
    }

    public static function statusTone(string $status): string
    {
        return match ($status) {
            Post::PUBLISHED => 'success',
            Post::DRAFT, Post::SCHEDULED => 'warning',
            default => 'gray',
        };
    }
}
