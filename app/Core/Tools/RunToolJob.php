<?php

declare(strict_types=1);

namespace App\Core\Tools;

use App\Models\ToolRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Used only when QALAM_TOOLS_QUEUE is on and a real queue worker exists. The Tools page keeps
 * polling either way; a per-run lock makes sure the job and the poll never process the same step twice.
 */
class RunToolJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(public int $runId) {}

    public function handle(ToolRunner $runner): void
    {
        $run = ToolRun::query()->find($this->runId);

        if ($run?->isRunning()) {
            $runner->runToCompletion($run);
        }
    }
}
