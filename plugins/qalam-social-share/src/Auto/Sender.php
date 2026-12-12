<?php

namespace QalamSocialShare\Auto;

use Illuminate\Support\Facades\Log;
use QalamSocialShare\Models\Account;
use QalamSocialShare\Models\Share;
use QalamSocialShare\Plugin;
use Throwable;

/**
 * The scheduled job: sends the shares that are due. Each row is claimed with a conditional update
 * before anything is sent, so two runs at once never send the same share. A failure waits longer each
 * time and is given up after MAX_ATTEMPTS with the reason kept for the admin.
 */
final class Sender
{
    /** Minutes to wait after the first, second and third failure. */
    public const BACKOFF = [2, 10, 60];

    public const MAX_ATTEMPTS = 4;

    public const BATCH = 10;

    public const STALE_MINUTES = 10;

    public const KEEP_DAYS = 90;

    public function __construct(private Plugin $plugin) {}

    public function run(int $limit = self::BATCH): int
    {
        if (Outbox::off()) {
            return 0;
        }

        $this->releaseStale();

        $sent = 0;
        $ids = Share::query()->where('status', Share::PENDING)->where('due_at', '<=', now())->orderBy('due_at')->orderBy('id')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            if (! $this->claim((int) $id)) {
                continue;
            }

            $share = Share::query()->find($id);

            if ($share && $this->deliver($share)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function claim(int $id): bool
    {
        return Share::query()->whereKey($id)->where('status', Share::PENDING)->where('due_at', '<=', now())
            ->update(['status' => Share::SENDING, 'claimed_at' => now()]) === 1;
    }

    private function deliver(Share $share): bool
    {
        $post = $share->post;

        if (! $post || ! Outbox::shareable($post)) {
            $share->forceFill(['status' => Share::SKIPPED, 'error' => $this->t('errors.not_public'), 'claimed_at' => null])->save();

            return false;
        }

        if (in_array($share->origin, [Share::PUBLISH, Share::RESHARE], true)) {
            $reason = match (true) {
                ! $this->plugin->setting('auto_enabled', true) => 'errors.auto_off',
                ! in_array($post->type, Outbox::types($this->plugin), true) => 'errors.type_off',
                default => null,
            };

            if ($reason !== null) {
                $share->forceFill(['status' => Share::SKIPPED, 'error' => $this->t($reason), 'claimed_at' => null])->save();

                return false;
            }
        }

        $channel = Channels::get($share->network);
        $account = Account::for($share->network);

        if (! $channel || ! $account) {
            $this->failed($share, null, ShareException::permanent($this->t('errors.not_connected')));

            return false;
        }

        if (! $account->usable()) {
            $this->failed($share, null, ShareException::permanent($this->t('errors.reconnect', ['network' => $channel->label()])));

            return false;
        }

        try {
            $message = Composer::forPost($post, $channel, $this->plugin, $share->message, $share->getKey().'|'.$share->created_at?->timestamp);
        } catch (Throwable $e) {
            $this->failed($share, $account, ShareException::retry($this->t('errors.unexpected', ['type' => class_basename($e)])));

            return false;
        }

        try {
            $outcome = $channel->send($account, $message);
        } catch (ShareException $e) {
            $this->failed($share, $account, $e);

            return false;
        } catch (Throwable $e) {
            $this->failed($share, $account, $channel->idempotent()
                ? ShareException::retry($this->t('errors.unexpected', ['type' => class_basename($e)]))
                : ShareException::permanent($this->t('errors.unconfirmed')));

            return false;
        }

        $share->forceFill([
            'status' => Share::SENT,
            'attempts' => $share->attempts + 1,
            'error' => null,
            'remote_id' => $outcome->id !== null ? mb_substr($outcome->id, 0, 190) : null,
            'remote_url' => $outcome->url !== null && mb_strlen($outcome->url) <= 500 ? $outcome->url : null,
            'sent_at' => now(),
            'claimed_at' => null,
        ])->save();
        $account->healthy();

        return true;
    }

    private function failed(Share $share, ?Account $account, ShareException $e): void
    {
        $attempts = $share->attempts + 1;
        $final = $e->permanent || $attempts >= self::MAX_ATTEMPTS;
        $reason = mb_substr($e->getMessage(), 0, 500);

        if ($e->reconnect && $account) {
            $account->needsReconnect($reason);
        }

        $share->forceFill([
            'status' => $final ? Share::FAILED : Share::PENDING,
            'attempts' => $attempts,
            'error' => $reason,
            'due_at' => $final ? $share->due_at : ($e->retryAfter !== null ? now()->addSeconds($e->retryAfter) : now()->addMinutes(self::BACKOFF[min($attempts, count(self::BACKOFF)) - 1])),
            'claimed_at' => null,
        ])->save();

        Log::warning('Social share failed', ['network' => $share->network, 'post' => $share->post_id, 'attempts' => $attempts, 'final' => $final, 'error' => $reason]);
    }

    /**
     * A share left "sending" (the process died mid-request) may or may not have reached the network.
     * It is marked failed instead of retried: a second post is worse than a missing one, and the admin
     * can retry it by hand.
     */
    private function releaseStale(): void
    {
        Share::query()->where('status', Share::SENDING)->where('claimed_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => Share::FAILED, 'error' => $this->t('errors.unconfirmed'), 'claimed_at' => null]);
    }

    /** Removes finished shares (sent, skipped or failed) once they are older than KEEP_DAYS, or the reshare gap if that is longer. */
    public function prune(): int
    {
        $days = max(self::KEEP_DAYS, (int) $this->plugin->setting('reshare_gap_days', 90));

        return Share::query()->whereIn('status', [Share::SENT, Share::SKIPPED, Share::FAILED])->where('updated_at', '<', now()->subDays($days))->delete();
    }

    private function t(string $key, array $replace = []): string
    {
        return (string) __('qalam-social-share::auto.'.$key, $replace);
    }
}
