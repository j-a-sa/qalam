<?php

namespace QalamSeo\Models;

use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A post's focus keyphrase and its last SEO and readability scores (0-100). */
class PostSeo extends Model
{
    protected $table = 'qalam_seo_posts';

    protected $fillable = ['post_id', 'focus_keyphrase', 'keyphrase_key', 'seo_score', 'readability_score'];

    protected function casts(): array
    {
        return [
            'seo_score' => 'integer',
            'readability_score' => 'integer',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
