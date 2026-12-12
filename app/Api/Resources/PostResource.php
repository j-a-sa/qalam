<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Support\PostAccess;
use App\Content\Frontend;
use App\Content\Values;
use App\Core\Content\Translations;
use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Http\Request;

/** @property Post $resource */
final class PostResource extends ApiResource
{
    protected function resourceName(): string
    {
        return match ($this->resource->type) {
            Post::TYPE_PAGE => 'page',
            Post::TYPE_POST => 'post',
            default => 'entry',
        };
    }

    protected function payload(Request $request): array
    {
        $post = $this->resource;
        $editor = PostAccess::isEditor($request, $post);
        $raw = $editor || PostAccess::isPreview($request, $post);
        $listing = $request->attributes->get('api.listing') === true;

        return [
            'id' => $post->id,
            'type' => $post->type,
            'status' => $post->status,
            'locale' => $post->locale,
            'direction' => $post->direction,
            'translation_group' => $post->translation_group,
            'title' => $post->title,
            'slug' => $post->slug,
            'url' => ViewData::postUrl($post),
            'excerpt' => $post->excerpt,
            'content' => [
                'html' => PostAccess::html($post, $raw),
                'document' => $this->when($editor && ! $listing, fn () => $post->content),
            ],
            'author_id' => $post->author_id,
            'parent_id' => $post->parent_id,
            'template' => $post->template,
            'menu_order' => $post->menu_order,
            'featured_media_id' => $post->featured_media_id,
            'seo' => [
                'title' => $post->meta_title,
                'description' => $post->meta_description,
                'og_image_id' => $post->og_image_id,
                'noindex' => (bool) $post->noindex,
            ],
            'published_at' => self::date($post->published_at),
            'created_at' => self::date($post->created_at),
            'updated_at' => self::date($post->updated_at),
            'author' => $this->whenLoaded('author', fn () => $post->author ? new UserResource($post->author) : null),
            'categories' => $this->whenLoaded('categories', fn () => TermResource::collection($post->categories)),
            'tags' => $this->whenLoaded('tags', fn () => TermResource::collection($post->tags)),
            'featured_media' => $this->whenLoaded('featuredMedia', fn () => $post->featuredMedia ? new MediaResource($post->featuredMedia) : null),
            'parent' => $this->whenLoaded('parent', fn () => $post->parent && ($editor || $post->parent->isPublished()) ? new self($post->parent) : null),
            'fields' => $this->when(! $listing || $this->includes($request, 'fields'), fn () => (object) ($raw || ! Frontend::locked($post) ? Values::forTheme($post) : [])),
            'translations' => $this->when($this->includes($request, 'translations'), fn () => Translations::of($post, ! $editor)
                ->except($post->locale)
                ->map(fn (Post $translation) => [
                    'id' => $translation->id,
                    'locale' => $translation->locale,
                    'title' => $translation->title,
                    'slug' => $translation->slug,
                    'status' => $translation->status,
                    'url' => ViewData::postUrl($translation),
                ])
                ->values()
                ->all()),
        ];
    }
}
