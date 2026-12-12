<?php

use App\Api\Webhooks\DeliverWebhook;
use App\Api\Webhooks\UrlGuard;
use App\Api\Webhooks\Webhooks;
use App\Api\Webhooks\WebhookSender;
use App\Models\Media;
use App\Models\Post;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Plugins\Hooks;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => config(['qalam.webhooks_allow_private' => true]));

function hook(array $events, string $url = 'https://hooks.example.test/in'): Webhook
{
    return Webhook::query()->create(['name' => 'Test', 'url' => $url, 'events' => $events, 'active' => true]);
}

it('signs and sends post events with an HMAC of the timestamp and body', function () {
    Http::fake(['hooks.example.test/*' => Http::response('ok', 200)]);
    $webhook = hook(['post.published']);

    $post = Post::factory()->create(['title' => 'Launch']);
    Http::assertNothingSent();
    $post->update(['status' => Post::PUBLISHED]);

    Http::assertSent(function (ClientRequest $request) use ($webhook) {
        $timestamp = $request->header('X-Qalam-Timestamp')[0];
        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), (string) $webhook->secret);

        return $request->header('X-Qalam-Event')[0] === 'post.published'
            && $request->header('X-Qalam-Signature')[0] === $expected
            && $request['data']['title'] === 'Launch'
            && $request['event'] === 'post.published';
    });

    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->status)->toBe(WebhookDelivery::DELIVERED)->and($delivery->response_code)->toBe(200)->and($webhook->fresh()->last_delivered_at)->not->toBeNull();
});

it('sends updated but not published twice, deleted, media and form events to the hooks that want them', function () {
    Http::fake();
    $all = hook(['post.updated', 'post.deleted', 'media.uploaded', 'form.submitted']);
    hook(['post.published']);

    $post = Post::factory()->published()->create();
    $post->update(['title' => 'Edited']);
    $post->delete();
    Media::query()->create(['disk' => 'uploads', 'path' => 'x.pdf', 'filename' => 'x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size' => 3]);
    Hooks::doAction('qalam-forms.submitted', (object) ['id' => 3, 'name' => 'Contact'], ['email' => 'a@example.test']);

    expect($all->deliveries()->pluck('event')->sort()->values()->all())->toBe(['form.submitted', 'media.uploaded', 'post.deleted', 'post.updated'])
        ->and(WebhookDelivery::query()->where('event', 'post.published')->count())->toBe(1)
        ->and($all->deliveries()->where('event', 'form.submitted')->value('payload')['data']['form']['name'])->toBe('Contact');
});

it('lets plugins add events and dispatch them', function () {
    Http::fake();
    Hooks::filter('api.webhook_events', fn (array $events) => $events + ['shop.order_paid' => 'Order paid', 'Bad Event' => 'x']);
    $webhook = hook(['shop.order_paid']);

    expect(Webhooks::events())->toHaveKey('shop.order_paid')->not->toHaveKey('Bad Event')
        ->and(Webhooks::dispatch('shop.order_paid', ['order' => 5]))->toBe(1)
        ->and($webhook->deliveries()->sole()->payload['data'])->toBe(['order' => 5]);
});

it('retries failed deliveries with backoff and marks them failed after the last attempt', function () {
    Http::fake(['*' => Http::response('down', 503)]);
    $webhook = hook(['post.deleted']);
    Queue::fake();

    Webhooks::dispatch('post.deleted', ['id' => 1]);
    $delivery = WebhookDelivery::query()->sole();
    Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job) => $job->deliveryId === $delivery->id);

    $job = new DeliverWebhook($delivery->id);
    $job->handle(app(WebhookSender::class));
    expect($delivery->fresh()->status)->toBe(WebhookDelivery::RETRYING)->and($delivery->fresh()->attempts)->toBe(1)->and($delivery->fresh()->response_code)->toBe(503);

    $delivery->update(['attempts' => 4]);
    $job->handle(app(WebhookSender::class));
    expect($delivery->fresh()->status)->toBe(WebhookDelivery::FAILED);
});

it('refuses private and loopback addresses unless allowed', function () {
    config(['qalam.webhooks_allow_private' => false]);

    expect(fn () => UrlGuard::resolve('http://127.0.0.1/hook'))->toThrow(RuntimeException::class)
        ->and(fn () => UrlGuard::resolve('http://10.0.0.5/hook'))->toThrow(RuntimeException::class)
        ->and(fn () => UrlGuard::resolve('http://[::1]/hook'))->toThrow(RuntimeException::class)
        ->and(fn () => UrlGuard::resolve('ftp://example.com/hook'))->toThrow(RuntimeException::class)
        ->and(fn () => UrlGuard::resolve('https://user:pass@example.com/hook'))->toThrow(RuntimeException::class)
        ->and(UrlGuard::resolve('https://93.184.215.14/hook'))->toBe('93.184.215.14:443:93.184.215.14');

    Http::fake();
    $webhook = hook(['post.deleted'], 'http://127.0.0.1:8080/hook');
    Webhooks::dispatch('post.deleted', ['id' => 1]);
    Http::assertNothingSent();
    expect($webhook->deliveries()->sole()->response_body)->toBe(__('api.webhooks.private_address'));
});

it('keeps the secret out of serialized webhooks and prunes old deliveries', function () {
    Http::fake();
    $webhook = hook(['post.deleted']);

    expect($webhook->toArray())->not->toHaveKey('secret')->and((string) $webhook->secret)->toStartWith('whsec_');

    foreach (range(1, WebhookDelivery::KEEP + 3) as $i) {
        Webhooks::send($webhook, 'post.deleted', ['id' => $i]);
    }

    expect($webhook->deliveries()->count())->toBe(WebhookDelivery::KEEP);
});
