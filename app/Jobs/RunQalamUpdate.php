<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\UpdateProgress;
use App\Updater\UpdateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Downloads, verifies, backs up and swaps in a Qalam release (UpdateService::run()). The migrations
 * then run in a new request that loads the new code: the progress overlay asks for that, and the
 * scheduler finishes a staged update on its own if nobody does.
 */
class RunQalamUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public readonly ?int $userId = null) {}

    /** After the response on every site, unless it opted into a real queue (QALAM_UPDATE_QUEUE=true). */
    public static function start(?int $userId): void
    {
        $queued = (bool) config('qalam.update_queue') && ! in_array(config('queue.default'), ['sync', 'null', null], true);

        $queued ? static::dispatch($userId) : static::dispatch($userId)->afterResponse();
    }

    public function handle(UpdateService $updates): void
    {
        try {
            $updates->run($this->userId);
        } catch (Throwable $e) {
            if ($e->getMessage() === 'update_in_progress') {
                return;
            }

            $this->failed($e);
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($e) {
            Log::error('Qalam update failed', ['exception' => $e]);
        }

        UpdateProgress::fail(UpdateProgress::friendly($e?->getMessage() ?? ''));
    }
}
