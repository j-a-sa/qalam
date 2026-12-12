<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Content\ContentTypes;
use App\Content\Models\ContentType;
use App\Content\Permalinks;
use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Http\JsonResponse;

final class TypeController
{
    public function index(): JsonResponse
    {
        $types = [
            $this->builtIn(Post::TYPE_POST, __('content.posts.singular'), __('content.posts.plural'), 'posts', '/'.Permalinks::base('post'), ['editor', 'excerpt', 'thumbnail', 'categories', 'tags', 'revisions']),
            $this->builtIn(Post::TYPE_PAGE, __('content.pages.singular'), __('content.pages.plural'), 'pages', null, ['editor', 'excerpt', 'thumbnail', 'revisions']),
        ];

        foreach (ContentTypes::types() as $slug => $type) {
            $types[] = $this->custom($slug, $type);
        }

        return response()->json(['data' => $types], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function builtIn(string $slug, string $name, string $plural, string $segment, ?string $base, array $supports): array
    {
        return [
            'slug' => $slug,
            'name' => $name,
            'plural' => $plural,
            'description' => null,
            'icon' => null,
            'built_in' => true,
            'supports' => $supports,
            'has_archive' => $base !== null,
            'url' => $base === null ? null : ViewData::link($base),
            'endpoint' => url('/api/v1/'.$segment),
            'fields' => $this->fields($slug),
        ];
    }

    private function custom(string $slug, ContentType $type): array
    {
        return [
            'slug' => $slug,
            'name' => (string) $type->name,
            'plural' => (string) $type->plural,
            'description' => $type->description ? (string) $type->description : null,
            'icon' => $type->icon ?: null,
            'built_in' => false,
            'supports' => array_values(array_filter(ContentType::SUPPORTS, fn (string $feature) => $type->allows($feature))),
            'has_archive' => (bool) $type->has_archive,
            'url' => $type->has_archive ? ViewData::link('/'.Permalinks::type($slug)) : null,
            'endpoint' => url('/api/v1/content/'.$slug),
            'fields' => $this->fields($slug),
        ];
    }

    private function fields(string $type): array
    {
        return array_values(array_map(fn (array $field) => [
            'name' => (string) ($field['name'] ?? ''),
            'label' => (string) ($field['label'] ?? $field['name'] ?? ''),
            'type' => (string) ($field['type'] ?? 'text'),
            'required' => (bool) ($field['required'] ?? false),
        ], ContentTypes::fieldsFor($type)));
    }
}
