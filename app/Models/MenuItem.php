<?php

declare(strict_types=1);

namespace App\Models;

use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    public const TYPES = ['custom', 'post', 'page', 'category', 'tag'];

    protected $fillable = ['menu_id', 'parent_id', 'sort', 'type', 'target_id', 'label', 'url', 'open_new_tab'];

    /** The resolved target, once looked up (or preloaded): href() and displayLabel() share one query. */
    private ?Model $resolvedTarget = null;

    private bool $targetResolved = false;

    protected function casts(): array
    {
        return ['open_new_tab' => 'boolean'];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort');
    }

    public function target(): ?Model
    {
        if (! $this->targetResolved) {
            $this->setTarget(match ($this->type) {
                'post', 'page' => Post::query()->find($this->target_id),
                'category' => Category::query()->find($this->target_id),
                'tag' => Tag::query()->find($this->target_id),
                default => null,
            });
        }

        return $this->resolvedTarget;
    }

    public function setTarget(?Model $target): void
    {
        $this->resolvedTarget = $target;
        $this->targetResolved = true;
    }

    /**
     * Loads the targets of all given items with one query per type. With $publishedOnly, posts and
     * pages that are not published (drafts, private, scheduled) resolve to null.
     *
     * @param  iterable<MenuItem>  $items
     */
    public static function preloadTargets(iterable $items, bool $publishedOnly = false): void
    {
        $items = collect($items);
        $models = ['post' => Post::class, 'page' => Post::class, 'category' => Category::class, 'tag' => Tag::class];

        foreach ($items->groupBy(fn (MenuItem $item) => $models[$item->type] ?? '') as $class => $group) {
            if ($class === '') {
                $group->each(fn (MenuItem $item) => $item->setTarget(null));

                continue;
            }

            $query = $class::query()->whereKey($group->pluck('target_id')->filter()->unique()->values());

            if ($publishedOnly && $class === Post::class) {
                $query->published();
            }

            $targets = $query->get()->keyBy('id');
            $group->each(fn (MenuItem $item) => $item->setTarget($targets->get($item->target_id)));
        }
    }

    /** False for an item pointing at content that is gone (or, after preloadTargets(publishedOnly), not public). */
    public function hasTarget(): bool
    {
        return ! in_array($this->type, ['post', 'page', 'category', 'tag'], true) || $this->target() !== null;
    }

    public function displayLabel(): string
    {
        if (filled($this->label)) {
            return $this->label;
        }

        $target = $this->target();

        return (string) ($target?->title ?? $target?->name ?? $this->url ?? '');
    }

    public function href(): string
    {
        $target = $this->target();

        return match ($this->type) {
            'post', 'page' => $target ? ViewData::postUrl($target) : '#',
            'category' => $target ? ViewData::link('/'.\App\Content\Permalinks::base('category').'/'.rawurlencode($target->slug), $target->locale) : '#',
            'tag' => $target ? ViewData::link('/'.\App\Content\Permalinks::base('tag').'/'.rawurlencode($target->slug)) : '#',
            default => (string) ($this->url ?: '#'),
        };
    }
}
