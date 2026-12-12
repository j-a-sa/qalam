<?php

namespace QalamSocialShare\Auto;

use App\Models\Post;
use QalamSocialShare\Models\PostOption;
use QalamSocialShare\Models\Share;
use QalamSocialShare\Plugin;

/**
 * Optional: once on each chosen day, after the chosen time, shares one random published post that is
 * older than "reshare_older_days" and was not shared at all in the last "reshare_gap_days". A post
 * whose editor unticked every network is never reshared; one with saved networks goes only to those.
 */
final class Reshare
{
    public const CANDIDATES = 25;

    public const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public static function run(Plugin $plugin): int
    {
        if (Outbox::off() || ! $plugin->setting('reshare_enabled', false) || ! $plugin->setting('auto_enabled', true)) {
            return 0;
        }

        $days = array_map(fn ($day) => strtolower(trim($day)), explode(',', (string) $plugin->setting('reshare_days', 'sun, tue, thu')));
        $time = preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim((string) $plugin->setting('reshare_time', '10:00')), $m) ? [(int) $m[1], (int) $m[2]] : [10, 0];

        if (! in_array(self::DAYS[now()->dayOfWeek], $days, true) || now()->lt(now()->setTime($time[0], $time[1])) || Outbox::defaults() === []) {
            return 0;
        }

        if (Share::query()->where('origin', Share::RESHARE)->where('created_at', '>=', now()->startOfDay())->exists()) {
            return 0;
        }

        $older = max(1, (int) $plugin->setting('reshare_older_days', 30));
        $gap = max(1, (int) $plugin->setting('reshare_gap_days', 90));

        $candidates = Post::query()->published()
            ->whereIn('type', Outbox::types($plugin))
            ->where('published_at', '<=', now()->subDays($older))
            ->whereNotIn('id', Share::query()->select('post_id')->where('created_at', '>=', now()->subDays($gap)))
            ->inRandomOrder()
            ->limit(self::CANDIDATES)
            ->get();

        $saved = PostOption::query()->whereIn('post_id', $candidates->modelKeys())->get()->keyBy('post_id');

        foreach ($candidates as $post) {
            $chosen = $saved->get($post->getKey())?->networks;
            $networks = is_array($chosen) ? array_values(array_intersect(Outbox::defaults(), $chosen)) : Outbox::defaults();

            if ($networks !== []) {
                return Outbox::again($post, $networks, Share::RESHARE);
            }
        }

        return 0;
    }
}
