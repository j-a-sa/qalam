<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Models\Post;
use Illuminate\Support\Facades\Cache;

/**
 * Publishes scheduled posts whose time has come. The cron job runs it every minute
 * (qalam:publish-scheduled); without cron, page requests run it lazily, at most once per THROTTLE_SECONDS
 * (see PublishDuePosts middleware), so scheduled posts still appear on sites without a cron job.
 */
class ScheduledPublisher
{
    public const THROTTLE_SECONDS = 60;

    public const CACHE_KEY = 'qalam.scheduled_publish_checked';

    public function publishDue(): int
    {
        $count = 0;

        Post::query()
            ->where('status', Post::SCHEDULED)
            ->where('published_at', '<=', now())
            ->lazyById(100)
            ->each(function (Post $post) use (&$count) {
                // Claim the row with a conditional update first: when cron and a lazy page-request run
                // (or two of either) race, only the one that actually flips the status goes on, so
                // post.published (notifications, newsletters, pings...) fires exactly once.
                $claimed = Post::query()
                    ->whereKey($post->getKey())
                    ->where('status', Post::SCHEDULED)
                    ->update(['status' => Post::PUBLISHED]);

                if ($claimed !== 1) {
                    return;
                }

                // The model still holds the old status, so this normal save runs the usual model events
                // (post.saved, post.published, page cache flush) for the winner only.
                $post->status = Post::PUBLISHED;
                $post->save();
                $count++;
            });

        return $count;
    }

    /** publishDue(), unless it already ran (here or in another request) within the last minute. */
    public function publishDueThrottled(): int
    {
        // Cache::add is atomic: only one request per window gets true.
        if (! Cache::add(self::CACHE_KEY, time(), self::THROTTLE_SECONDS)) {
            return 0;
        }

        return $this->publishDue();
    }
}
