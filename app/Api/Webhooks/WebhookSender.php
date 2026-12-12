<?php

declare(strict_types=1);

namespace App\Api\Webhooks;

use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class WebhookSender
{
    public function send(WebhookDelivery $delivery): bool
    {
        $webhook = $delivery->webhook;
        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $started = hrtime(true);
        $code = null;

        try {
            $resolve = UrlGuard::resolve((string) $webhook->url);
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions($resolve === null ? [] : ['curl' => [CURLOPT_RESOLVE => [$resolve]]])
                ->withHeaders([
                    'User-Agent' => 'Qalam-Webhooks/'.config('qalam.version'),
                    'X-Qalam-Event' => $delivery->event,
                    'X-Qalam-Delivery' => $delivery->uuid,
                    'X-Qalam-Timestamp' => $timestamp,
                    'X-Qalam-Signature' => 'sha256='.self::signature((string) $webhook->secret, $timestamp, $body),
                ])
                ->withBody($body, 'application/json')
                ->post((string) $webhook->url);
            $code = $response->status();
            $ok = $response->successful();
            $reply = Str::limit((string) $response->body(), 2000, '');
        } catch (Throwable $e) {
            $ok = false;
            $reply = Str::limit($e instanceof RuntimeException ? $e->getMessage() : class_basename($e).': '.$e->getMessage(), 2000, '');
        }

        $delivery->update([
            'attempts' => $delivery->attempts + 1,
            'status' => $ok ? WebhookDelivery::DELIVERED : $delivery->status,
            'response_code' => $code,
            'response_body' => $reply,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'delivered_at' => $ok ? now() : null,
        ]);

        if ($ok) {
            $webhook->forceFill(['last_delivered_at' => now()])->saveQuietly();
        }

        return $ok;
    }

    public static function signature(string $secret, string $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
