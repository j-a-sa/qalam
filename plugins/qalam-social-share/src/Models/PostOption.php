<?php

namespace QalamSocialShare\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the editor chose for one post: the networks (null means the site's defaults), an optional
 * message of their own and an optional later time to share at.
 *
 * @property int $post_id
 * @property ?array $networks
 * @property ?string $message
 * @property ?\Illuminate\Support\Carbon $share_at
 */
class PostOption extends Model
{
    protected $table = 'qalam_social_share_posts';

    protected $primaryKey = 'post_id';

    public $incrementing = false;

    protected $fillable = ['post_id', 'networks', 'message', 'share_at'];

    protected function casts(): array
    {
        return ['networks' => 'array', 'share_at' => 'datetime'];
    }
}
