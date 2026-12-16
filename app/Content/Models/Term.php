<?php

declare(strict_types=1);

namespace App\Content\Models;

use App\Core\Arabic\ArabicText;
use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Term extends Model
{
    protected $table = 'qalam_terms';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saving(function (Term $term) {
            $base = ArabicText::slug((string) ($term->slug ?: $term->name)) ?: 'term';
            $slug = $base;
            $i = 2;

            while (static::query()->where('taxonomy_id', $term->taxonomy_id)->where('slug', $slug)->when($term->exists, fn ($q) => $q->whereKeyNot($term->getKey()))->exists()) {
                $slug = $base.'-'.$i++;
            }

            $term->slug = mb_substr($slug, 0, 120);
        });
    }

    public function taxonomy(): BelongsTo
    {
        return $this->belongsTo(Taxonomy::class);
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'qalam_term_post');
    }
}
