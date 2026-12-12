<?php

namespace QalamSocialShare\Auto;

use App\Core\Content\BulkContent;
use App\Models\Post;
use App\Plugins\Hooks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use QalamSocialShare\Models\Account;
use QalamSocialShare\Models\PostOption;
use QalamSocialShare\Models\Share;
use QalamSocialShare\Plugin;
use Throwable;

/**
 * Decides what goes into the queue. Publishing a post only adds rows here; the scheduled job sends
 * them. The unique (post, network, round) key makes adding the same share twice a no-op, whatever
 * runs at the same time.
 */
final class Outbox
{
    /** Seconds a new share waits, so the editor's own choices (saved right after the post) apply first. */
    public const SETTLE = 20;

    /** A post published with a date older than this is old content, not news: it is not shared by itself. */
    public const FRESH_HOURS = 48;

    /** Minutes before the same post can be shared by hand again. */
    public const AGAIN_MINUTES = 10;

    /** @var array<int, true> posts published in this request */
    private static array $fresh = [];

    public static function off(): bool
    {
        return (bool) config('qalam.demo.enabled');
    }

    /** @return list<string> */
    public static function types(Plugin $plugin): array
    {
        $types = array_values(array_filter(array_map(fn ($type) => strtolower(trim($type)), explode(',', (string) $plugin->setting('auto_types', Post::TYPE_POST)))));

        return $types !== [] ? $types : [Post::TYPE_POST];
    }

    /** Only what any visitor can read is shared: published, its date reached, not in the trash. */
    public static function shareable(Post $post): bool
    {
        if (! $post->exists || $post->trashed() || ! $post->isPublished()) {
            return false;
        }

        return (bool) Hooks::applyFilters('social_share.shareable', true, $post);
    }

    /** @return Collection<string, Account> */
    public static function accounts(): Collection
    {
        return Account::query()->whereIn('network', Channels::keys())->orderBy('id')->get()->keyBy('network');
    }

    /** @return list<string> the networks a new post goes to when the editor chose nothing */
    public static function defaults(): array
    {
        return self::accounts()->filter(fn (Account $account) => $account->auto && $account->usable())->keys()->all();
    }

    /** @return list<string> what the post form shows as chosen */
    public static function chosen(?Post $post): array
    {
        $stored = $post?->exists ? PostOption::query()->find($post->getKey())?->networks : null;

        return is_array($stored) ? array_values(array_intersect($stored, self::accounts()->keys()->all())) : self::defaults();
    }

    /** Called when a post is published (now, or when its scheduled time comes). */
    public static function published(Post $post, Plugin $plugin): int
    {
        if (self::off() || BulkContent::active() || ! $plugin->setting('auto_enabled', true)) {
            return 0;
        }

        if (! in_array($post->type, self::types($plugin), true) || ! self::shareable($post) || $post->published_at->lt(now()->subHours(self::FRESH_HOURS))) {
            return 0;
        }

        self::$fresh[(int) $post->getKey()] = true;

        $options = PostOption::query()->find($post->getKey());
        $due = now()->addSeconds(self::SETTLE);

        return self::enqueue($post, is_array($options?->networks) ? $options->networks : self::defaults(), Share::PUBLISH, 0, $options?->share_at?->isAfter($due) ? $options->share_at : $due, $options?->message);
    }

    /**
     * @param  list<string>  $networks
     */
    public static function enqueue(Post $post, array $networks, string $origin, int $round, Carbon $due, ?string $message): int
    {
        $rows = [];

        foreach (array_intersect(self::accounts()->keys()->all(), $networks) as $network) {
            $rows[] = [
                'post_id' => $post->getKey(),
                'network' => $network,
                'round' => $round,
                'origin' => $origin,
                'status' => Share::PENDING,
                'attempts' => 0,
                'due_at' => $due,
                'message' => filled($message) ? mb_substr((string) $message, 0, Composer::CUSTOM_MAX) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        return $rows === [] ? 0 : DB::table((new Share)->getTable())->insertOrIgnore($rows);
    }

    /**
     * Saves the editor's choices for a post and applies them to shares that have not gone out yet.
     *
     * @param  array{networks?: mixed, message?: mixed, share_at?: mixed}  $state
     */
    public static function apply(Post $post, array $state): void
    {
        $networks = array_values(array_intersect(Channels::keys(), array_map('strval', (array) ($state['networks'] ?? []))));
        $message = trim((string) ($state['message'] ?? ''));
        $message = $message !== '' ? mb_substr($message, 0, Composer::CUSTOM_MAX) : null;
        $shareAt = self::time($state['share_at'] ?? null);

        PostOption::query()->updateOrCreate(['post_id' => $post->getKey()], ['networks' => $networks, 'message' => $message, 'share_at' => $shareAt]);

        if (self::off() || ! self::shareable($post)) {
            return;
        }

        $waiting = fn () => Share::query()->where('post_id', $post->getKey())->where('status', Share::PENDING)->where('attempts', 0);

        $waiting()->where('origin', Share::PUBLISH)->whereNotIn('network', $networks)->update(['status' => Share::SKIPPED, 'error' => __('qalam-social-share::auto.errors.not_chosen')]);
        $waiting()->where('origin', Share::PUBLISH)->update(['message' => $message] + ($shareAt?->isFuture() ? ['due_at' => $shareAt] : []));

        if (isset(self::$fresh[(int) $post->getKey()])) {
            $due = now()->addSeconds(self::SETTLE);
            self::enqueue($post, $networks, Share::PUBLISH, 0, $shareAt?->isAfter($due) ? $shareAt : $due, $message);
        }
    }

    private static function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Posts created in bulk as "scheduled" are published later, outside the bulk run. An empty saved
     * choice keeps them from being announced then; an editor can still pick networks on the post.
     */
    public static function bulkSaved(Post $post): void
    {
        if (BulkContent::active() && $post->wasRecentlyCreated && $post->status === Post::SCHEDULED) {
            PostOption::query()->firstOrCreate(['post_id' => $post->getKey()], ['networks' => []]);
        }
    }

    public static function againKey(Post $post): string
    {
        return 'qalam-social-share.again.'.$post->getKey();
    }

    /** Whether this post was shared by hand within the last AGAIN_MINUTES. */
    public static function cooling(Post $post): bool
    {
        return Cache::has(self::againKey($post));
    }

    /**
     * Shares a published post once more (or for the first time): now, or at the editor's "share at" time
     * when that is still ahead. Networks that still have this post waiting are left alone.
     *
     * @param  list<string>|null  $networks
     */
    public static function again(Post $post, ?array $networks = null, string $origin = Share::MANUAL): int
    {
        if (self::off() || ! self::shareable($post)) {
            return 0;
        }

        if ($origin === Share::MANUAL && ! Cache::add(self::againKey($post), 1, self::AGAIN_MINUTES * 60)) {
            return 0;
        }

        $options = PostOption::query()->find($post->getKey());
        $networks ??= is_array($options?->networks) ? $options->networks : self::defaults();
        $busy = Share::query()->where('post_id', $post->getKey())->whereIn('status', [Share::PENDING, Share::SENDING])->pluck('network')->all();
        $round = (int) Share::query()->where('post_id', $post->getKey())->max('round') + 1;

        $count = self::enqueue($post, array_values(array_diff($networks, $busy)), $origin, $round, $origin === Share::MANUAL && $options?->share_at?->isFuture() ? $options->share_at : now(), $options?->message);

        if ($origin === Share::MANUAL && $count === 0) {
            Cache::forget(self::againKey($post));
        }

        return $count;
    }

    /** Puts a failed share back in the queue with a fresh set of attempts. */
    public static function retry(Share $share): bool
    {
        if (self::off()) {
            return false;
        }

        return Share::query()->whereKey($share->getKey())->where('status', Share::FAILED)
            ->update(['status' => Share::PENDING, 'attempts' => 0, 'error' => null, 'due_at' => now(), 'claimed_at' => null]) === 1;
    }

    public static function forgetRequest(): void
    {
        self::$fresh = [];
    }
}
