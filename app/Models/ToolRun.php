<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of a maintenance tool (see App\Core\Tools\ToolRunner).
 *
 * @property array|null $params
 * @property array|null $state
 * @property array|null $result
 */
class ToolRun extends Model
{
    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $fillable = [
        'tool', 'status', 'params', 'state', 'progress', 'total', 'affected', 'result', 'error',
        'user_id', 'started_at', 'heartbeat_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'state' => 'array',
            'result' => 'array',
            'progress' => 'integer',
            'total' => 'integer',
            'affected' => 'integer',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::RUNNING);
    }

    public function isRunning(): bool
    {
        return $this->status === self::RUNNING;
    }

    /** 0-100, or null when the total is unknown. */
    public function percent(): ?int
    {
        if ($this->status === self::COMPLETED) {
            return 100;
        }

        if (! $this->total) {
            return null;
        }

        return (int) min(100, floor($this->progress * 100 / $this->total));
    }
}
