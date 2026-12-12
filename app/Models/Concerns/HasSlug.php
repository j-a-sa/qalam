<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Core\Arabic\ArabicText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

trait HasSlug
{
    public static function bootHasSlug(): void
    {
        static::saving(function (self $model) {
            $source = filled($model->slug) ? (string) $model->slug : (string) $model->{$model->slugSource()};
            $model->slug = $model->uniqueSlug(ArabicText::slug($source) ?: 'item');
        });
    }

    protected function slugSource(): string
    {
        return property_exists($this, 'slugFrom') ? $this->slugFrom : 'name';
    }

    protected function slugScope(Builder $query): Builder
    {
        return $query;
    }

    public function uniqueSlug(string $base): string
    {
        $slug = $base;
        $i = 2;

        while ($this->reservedSlug($slug) || $this->slugExists($slug)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** Slugs this model may never use (e.g. paths answered by fixed routes). */
    protected function reservedSlug(string $slug): bool
    {
        return false;
    }

    private function slugExists(string $slug): bool
    {
        $query = static::query();

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            $query->withTrashed();
        }

        return $this->slugScope($query)
            ->where('slug', $slug)
            ->when($this->exists, fn (Builder $q) => $q->whereKeyNot($this->getKey()))
            ->exists();
    }
}
