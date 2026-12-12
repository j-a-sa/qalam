<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    public const LOCATIONS = ['primary', 'footer'];

    protected $fillable = ['name', 'location', 'locale'];

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('sort');
    }

    public function rootItems(): HasMany
    {
        return $this->hasMany(MenuItem::class)->whereNull('parent_id')->orderBy('sort');
    }

    public static function forLocation(string $location, ?string $locale = null): ?self
    {
        return static::query()
            ->with('rootItems.children')
            ->where('location', $location)
            ->where('locale', $locale ?? app()->getLocale())
            ->first();
    }

    /**
     * Every item of the menu as a tree (any depth) from a single query, with the `children`
     * relation filled in and the targets batch-loaded.
     *
     * @return \Illuminate\Support\Collection<int, MenuItem> the root items
     */
    public function tree(bool $publishedOnly = false): \Illuminate\Support\Collection
    {
        $items = $this->items()->orderBy('id')->get();
        MenuItem::preloadTargets($items, $publishedOnly);

        $byParent = $items->groupBy(fn (MenuItem $item) => (string) $item->parent_id);
        $items->each(fn (MenuItem $item) => $item->setRelation('children', ($byParent->get((string) $item->id) ?? collect())->values()));

        return ($byParent->get('') ?? collect())->values();
    }
}
