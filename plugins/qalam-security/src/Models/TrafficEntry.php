<?php

namespace QalamSecurity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrafficEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_security_traffic';

    protected $guarded = ['id'];

    protected $casts = ['is_bot' => 'boolean', 'status' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    public static function kinds(): array
    {
        return collect(['view', 'not_found', 'blocked', 'login'])
            ->mapWithKeys(fn ($k) => [$k => __('qalam-security::messages.traffic_kind_'.$k)])
            ->all();
    }
}
