<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What an editor had typed in a post or page and not saved yet (one per editor and post). */
class PostAutosave extends Model
{
    public const CREATED_AT = null;

    protected $fillable = ['post_id', 'user_id', 'title', 'excerpt', 'content', 'based_on'];

    protected function casts(): array
    {
        return ['content' => 'array', 'based_on' => 'datetime'];
    }
}
