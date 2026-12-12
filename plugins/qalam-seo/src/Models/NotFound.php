<?php

namespace QalamSeo\Models;

use Illuminate\Database\Eloquent\Model;

class NotFound extends Model
{
    public const LIMIT = 2000;

    protected $table = 'qalam_seo_404s';

    protected $fillable = ['path', 'hits', 'referrer', 'last_seen_at'];

    protected function casts(): array
    {
        return [
            'hits' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }
}
