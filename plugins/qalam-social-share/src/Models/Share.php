<?php

namespace QalamSocialShare\Models;

use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One post going to one network. The unique (post, network, round) key is what stops a post from being
 * shared twice: publishing always uses round 0, and only an explicit "share again" opens a new round.
 *
 * @property int $post_id
 * @property string $network
 * @property int $round
 * @property string $origin
 * @property string $status
 * @property int $attempts
 * @property ?\Illuminate\Support\Carbon $due_at
 * @property ?string $message
 * @property ?string $error
 * @property ?string $remote_id
 * @property ?string $remote_url
 * @property ?\Illuminate\Support\Carbon $claimed_at
 * @property ?\Illuminate\Support\Carbon $sent_at
 */
class Share extends Model
{
    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const PUBLISH = 'publish';

    public const MANUAL = 'manual';

    public const RESHARE = 'reshare';

    protected $table = 'qalam_social_share_queue';

    protected $fillable = ['post_id', 'network', 'round', 'origin', 'status', 'attempts', 'due_at', 'message', 'error', 'remote_id', 'remote_url', 'claimed_at', 'sent_at'];

    protected function casts(): array
    {
        return [
            'round' => 'integer',
            'attempts' => 'integer',
            'due_at' => 'datetime',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class)->withTrashed();
    }

    /** A link is only shown when the network returned a plain http(s) address. */
    public function link(): ?string
    {
        return is_string($this->remote_url) && preg_match('~^https?://[^\s<>"\']+$~i', $this->remote_url) ? $this->remote_url : null;
    }
}
