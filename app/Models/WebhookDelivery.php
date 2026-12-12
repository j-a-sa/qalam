<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    public const PENDING = 'pending';

    public const RETRYING = 'retrying';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const KEEP = 200;

    protected $fillable = ['webhook_id', 'event', 'uuid', 'payload', 'status', 'attempts', 'response_code', 'response_body', 'duration_ms', 'delivered_at'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'response_code' => 'integer',
            'duration_ms' => 'integer',
            'delivered_at' => 'datetime',
        ];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }
}
