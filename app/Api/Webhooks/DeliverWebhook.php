<?php

declare(strict_types=1);

namespace App\Api\Webhooks;

use App\Models\WebhookDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const BACKOFF = [60, 300, 1800, 7200];

    public int $tries = 5;

    public function __construct(public int $deliveryId) {}

    public function handle(WebhookSender $sender): void
    {
        $delivery = WebhookDelivery::query()->with('webhook')->find($this->deliveryId);

        if (! $delivery || ! $delivery->webhook || $delivery->status === WebhookDelivery::DELIVERED) {
            return;
        }

        if ($sender->send($delivery)) {
            return;
        }

        if ($delivery->attempts < $this->tries) {
            $delivery->update(['status' => WebhookDelivery::RETRYING]);
            $this->release(self::BACKOFF[$delivery->attempts - 1] ?? self::BACKOFF[count(self::BACKOFF) - 1]);

            return;
        }

        $delivery->update(['status' => WebhookDelivery::FAILED]);
    }
}
