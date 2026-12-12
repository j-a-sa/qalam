<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Abilities;
use App\Api\Support\Viewer;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** @property Menu $resource */
final class MenuResource extends ApiResource
{
    protected function resourceName(): string
    {
        return 'menu';
    }

    protected function payload(Request $request): array
    {
        $menu = $this->resource;
        $editor = Viewer::can($request, Abilities::CONTENT_READ, 'update', $menu);
        $items = $menu->relationLoaded('items') ? $menu->items : $menu->items()->get();
        MenuItem::preloadTargets($items, publishedOnly: ! $editor);

        return [
            'id' => $menu->id,
            'name' => $menu->name,
            'location' => $menu->location,
            'locale' => $menu->locale,
            'items' => self::tree($items->groupBy(fn (MenuItem $item) => (int) $item->parent_id), 0, $editor),
            'updated_at' => self::date($menu->updated_at),
        ];
    }

    private static function tree(Collection $byParent, int $parent, bool $editor, int $depth = 0): array
    {
        if ($depth > 5) {
            return [];
        }

        return $byParent->get($parent, collect())
            ->filter(fn (MenuItem $item) => $editor || $item->hasTarget())
            ->map(fn (MenuItem $item) => [
                'id' => $item->id,
                'type' => $item->type,
                'target_id' => $item->target_id,
                'label' => $item->displayLabel(),
                'url' => $item->href(),
                'open_new_tab' => (bool) $item->open_new_tab,
                'children' => self::tree($byParent, (int) $item->id, $editor, $depth + 1),
            ])
            ->values()
            ->all();
    }
}
