<?php

declare(strict_types=1);

namespace App\Api\Webhooks;

use App\Models\Media;
use App\Models\Post;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Plugins\Hooks;
use App\Themes\ViewData;
use Illuminate\Support\Str;
use Throwable;

/** Outgoing webhooks: core events, events plugins add through "api.webhook_events", and Webhooks::dispatch() for both. */
final class Webhooks
{
    public const CORE_EVENTS = ['post.published', 'post.updated', 'post.deleted', 'media.uploaded', 'form.submitted'];

    /** @return array<string, string> event => label */
    public static function events(): array
    {
        $events = [];

        foreach (self::CORE_EVENTS as $event) {
            $events[$event] = __('api.webhooks.events.'.str_replace('.', '_', $event));
        }

        foreach ((array) Hooks::applyTypedFilters('array', 'api.webhook_events', []) as $event => $label) {
            if (is_string($event) && preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)+$/', $event) === 1) {
                $events[$event] ??= (string) $label;
            }
        }

        return $events;
    }

    public static function register(): void
    {
        Hooks::action('post.published', fn ($post = null) => $post instanceof Post ? self::dispatch('post.published', self::post($post)) : null);
        Hooks::action('post.updated', fn ($post = null) => $post instanceof Post ? self::dispatch('post.updated', self::post($post)) : null);
        Hooks::action('post.deleted', fn ($post = null) => $post instanceof Post ? self::dispatch('post.deleted', self::post($post)) : null);
        Hooks::action('media.uploaded', fn ($media = null) => $media instanceof Media ? self::dispatch('media.uploaded', self::media($media)) : null);
        Hooks::action('qalam-forms.submitted', fn ($form = null, $data = []) => self::dispatch('form.submitted', self::form($form, $data)));
    }

    public static function dispatch(string $event, array $data): int
    {
        try {
            $webhooks = Webhook::query()->where('active', true)->get()->filter(fn (Webhook $webhook) => $webhook->listensTo($event));
        } catch (Throwable) {
            return 0;
        }

        foreach ($webhooks as $webhook) {
            self::send($webhook, $event, $data);
        }

        return $webhooks->count();
    }

    public static function send(Webhook $webhook, string $event, array $data): WebhookDelivery
    {
        $uuid = (string) Str::uuid();
        $delivery = $webhook->deliveries()->create([
            'event' => $event,
            'uuid' => $uuid,
            'payload' => ['id' => $uuid, 'event' => $event, 'created_at' => now()->format(DATE_ATOM), 'site' => url('/'), 'data' => $data],
            'status' => WebhookDelivery::PENDING,
        ]);

        $stale = $webhook->deliveries()->orderByDesc('id')->skip(WebhookDelivery::KEEP)->take(500)->pluck('id');

        if ($stale->isNotEmpty()) {
            WebhookDelivery::query()->whereKey($stale)->delete();
        }

        DeliverWebhook::dispatch($delivery->id)->afterCommit();

        return $delivery;
    }

    public static function post(Post $post): array
    {
        return [
            'id' => $post->id,
            'type' => $post->type,
            'status' => $post->status,
            'locale' => $post->locale,
            'title' => $post->title,
            'slug' => $post->slug,
            'url' => ViewData::postUrl($post),
            'author_id' => $post->author_id,
            'translation_group' => $post->translation_group,
            'published_at' => $post->published_at?->format(DATE_ATOM),
            'updated_at' => $post->updated_at?->format(DATE_ATOM),
            'deleted' => $post->trashed(),
        ];
    }

    public static function media(Media $media): array
    {
        return [
            'id' => $media->id,
            'url' => $media->url(),
            'mime' => $media->mime,
            'size' => (int) $media->size,
            'original_name' => $media->original_name,
            'uploaded_by' => $media->uploaded_by,
        ];
    }

    public static function form(mixed $form, mixed $data): array
    {
        return [
            'form' => is_object($form) ? array_filter([
                'id' => $form->id ?? null,
                'name' => $form->name ?? $form->title ?? null,
                'slug' => $form->slug ?? null,
            ], fn ($value) => $value !== null) : (is_scalar($form) ? ['name' => (string) $form] : []),
            'fields' => is_array($data) ? $data : [],
        ];
    }
}
