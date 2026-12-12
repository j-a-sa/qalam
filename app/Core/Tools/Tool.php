<?php

declare(strict_types=1);

namespace App\Core\Tools;

use App\Models\ToolRun;
use InvalidArgumentException;

/**
 * A maintenance tool that runs in small steps, so it works on shared hosting without a queue worker:
 * each Livewire poll from the Tools page (or a queued job, when one is configured) calls step() until it returns true.
 *
 * A tool keeps everything it needs between steps in $run->state (saved after every step), reports
 * progress through $run->progress / $run->total, the number of changed items through $run->affected,
 * and its final summary through $run->result.
 */
abstract class Tool
{
    /** Stable identifier, used in tool_runs.tool and as the activity log action "tools.{key}". */
    abstract public function key(): string;

    /**
     * Validates and normalizes the parameters before a run is created.
     *
     * @throws InvalidArgumentException with a translated message
     */
    public function validate(array $params): array
    {
        return [];
    }

    /** Sets the initial state and, when known, the total. Runs once, when the run is created. */
    public function prepare(ToolRun $run): void {}

    /** Processes the next chunk. Returns true when the run is complete. */
    abstract public function step(ToolRun $run): bool;

    /** Runs once after the last step (flush caches, build the result...). */
    public function finish(ToolRun $run): void {}

    /** Whether the parameters may be written to the activity log as they are. */
    public function loggableParams(array $params): array
    {
        return $params;
    }
}
