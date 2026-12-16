<?php

declare(strict_types=1);

namespace App\Content\Models;

use App\Content\Taxonomies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Taxonomy extends Model
{
    protected $table = 'qalam_taxonomies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['types' => 'array', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saved(fn () => Taxonomies::forget());
        static::deleted(fn () => Taxonomies::forget());
    }

    public function terms(): HasMany
    {
        return $this->hasMany(Term::class)->orderBy('sort')->orderBy('name');
    }
}
