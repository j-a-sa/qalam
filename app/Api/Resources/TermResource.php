<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Models\Category;
use App\Themes\ViewData;
use Illuminate\Http\Request;

final class TermResource extends ApiResource
{
    protected function resourceName(): string
    {
        return $this->resource instanceof Category ? 'category' : 'tag';
    }

    protected function payload(Request $request): array
    {
        $term = $this->resource;
        $category = $term instanceof Category;

        return [
            'id' => $term->id,
            'taxonomy' => $category ? 'category' : 'tag',
            'locale' => $term->locale,
            'name' => $term->name,
            'slug' => $term->slug,
            'description' => $this->when($category, fn () => $term->description),
            'parent_id' => $this->when($category, fn () => $term->parent_id),
            'url' => ViewData::link('/'.\App\Content\Permalinks::base($category ? 'category' : 'tag').'/'.rawurlencode((string) $term->slug), $term->locale),
            'posts_count' => $this->when(isset($term->posts_count), fn () => (int) $term->posts_count),
        ];
    }
}
