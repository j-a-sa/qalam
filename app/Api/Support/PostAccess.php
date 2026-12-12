<?php

declare(strict_types=1);

namespace App\Api\Support;

use App\Core\Content\ContentRenderer;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use Illuminate\Http\Request;
use Throwable;

final class PostAccess
{
    public static function canManageType(?User $user, string $type): bool
    {
        if ($user === null) {
            return false;
        }

        return $type === Post::TYPE_PAGE ? $user->can('pages.manage') : ($user->can('posts.view_any') || $user->can('posts.edit_own'));
    }

    public static function isEditor(Request $request, Post $post): bool
    {
        $user = Viewer::reader($request);

        return $user !== null && $user->can('update', $post);
    }

    public static function isPreview(Request $request, Post $post): bool
    {
        return $request->attributes->get('api.preview') === (int) $post->getKey();
    }

    public static function html(Post $post, bool $raw): string
    {
        $html = (string) ($post->content_html ?? app(ContentRenderer::class)->render($post->content));

        if ($raw) {
            return $html;
        }

        try {
            return (string) Hooks::applyTypedFilters('string|Stringable', 'post.content', $html, $post);
        } catch (Throwable $e) {
            report($e);

            return '';
        }
    }
}
