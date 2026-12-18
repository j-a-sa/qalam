<?php

declare(strict_types=1);

namespace App\Core\Tools;

use App\Core\Tools\Tools\ClearCaches;
use App\Core\Tools\Tools\ExportSite;
use App\Core\Tools\Tools\ImportSite;
use App\Core\Tools\Tools\RebuildMarketCatalog;
use App\Core\Tools\Tools\RebuildSitemap;
use App\Core\Tools\Tools\RegenerateImages;
use App\Core\Tools\Tools\ReplaceUrl;
use App\Core\Tools\Tools\RerenderContent;
use App\Models\ActivityLog;
use App\Models\ToolRun;
use App\Models\User;
use App\Plugins\Hooks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Runs maintenance tools in chunks without a queue worker.
 *
 *  - start() validates the parameters, refuses a second run of the same tool while one is running
 *    (one run per tool), creates a tool_runs row and lets the tool prepare its state.
 *  - advance() is called by every Livewire poll of the Tools page: it takes a per-run lock and runs
 *    steps until the tool is done or the time budget is used up, saving the state after each step,
 *    so a page reload (or another admin opening the page) simply continues where it stopped.
 *  - With QALAM_TOOLS_QUEUE=true and a real queue connection, start() also dispatches RunToolJob;
 *    the per-run lock keeps the job and the polls from overlapping.
 *  - A finished or failed run is written to the activity log.
 */
class ToolRunner
{
    /** A run whose last step is older than this is considered abandoned and no longer blocks its tool. */
    public const STALE_MINUTES = 15;

    /** @return array<string, class-string<Tool>> */
    public function tools(): array
    {
        $tools = [
            'clear_cache' => ClearCaches::class,
            'market_catalog' => RebuildMarketCatalog::class,
            'sitemap' => RebuildSitemap::class,
            'rerender' => RerenderContent::class,
            'regenerate_images' => RegenerateImages::class,
            'replace_url' => ReplaceUrl::class,
            'site_export' => ExportSite::class,
            'site_import' => ImportSite::class,
        ];

        return (array) Hooks::applyFilters('maintenance.tools', $tools);
    }

    public function tool(string $key): Tool
    {
        $class = $this->tools()[$key] ?? null;

        if ($class === null || ! is_subclass_of($class, Tool::class)) {
            throw new InvalidArgumentException(__('tools.errors.unknown'));
        }

        return app($class);
    }

    /**
     * @throws InvalidArgumentException when the parameters are invalid
     * @throws ToolBusyException when a run of the same tool is still going
     */
    public function start(string $key, array $params = [], User|int|null $user = null): ToolRun
    {
        $tool = $this->tool($key);
        $params = $tool->validate($params);
        $guard = Cache::lock('qalam.tool-start.'.$key, 10);

        if (! $guard->get()) {
            throw new ToolBusyException(__('tools.errors.busy'));
        }

        try {
            $this->releaseStale($key);

            if (ToolRun::query()->active()->where('tool', $key)->exists()) {
                throw new ToolBusyException(__('tools.errors.busy'));
            }

            $run = ToolRun::query()->create([
                'tool' => $key,
                'status' => ToolRun::RUNNING,
                'params' => $params,
                'state' => [],
                'user_id' => $user instanceof User ? $user->getKey() : ($user ?? auth()->id()),
                'started_at' => now(),
                'heartbeat_at' => now(),
            ]);
        } finally {
            $guard->release();
        }

        try {
            $tool->prepare($run);
            $run->save();
        } catch (Throwable $e) {
            return $this->fail($run, $e);
        }

        Hooks::doAction('maintenance.tool.started', $run, $tool);

        if ($this->usesQueue()) {
            RunToolJob::dispatch($run->id);
        }

        return $run;
    }

    /** Runs steps of $run until it finishes or $budget seconds have passed. Safe to call concurrently. */
    public function advance(ToolRun $run, float $budget = 3.0): ToolRun
    {
        if (! $run->isRunning()) {
            return $run;
        }

        $lock = Cache::lock('qalam.tool-run.'.$run->id, 300);

        if (! $lock->get()) {
            return $run->fresh() ?? $run;
        }

        try {
            $run->refresh();

            if (! $run->isRunning()) {
                return $run;
            }

            $tool = $this->tool($run->tool);
            $deadline = microtime(true) + max(0.0, $budget); // at least one step per call

            do {
                // The chunk's changes and the saved position commit together.
                $done = DB::transaction(function () use ($tool, $run) {
                    $done = $tool->step($run);
                    $run->heartbeat_at = now();
                    $run->save();

                    return $done;
                });
            } while (! $done && microtime(true) < $deadline);

            if ($done) {
                $tool->finish($run);
                $run->status = ToolRun::COMPLETED;
                $run->finished_at = now();

                if ($run->total !== null) {
                    $run->progress = $run->total;
                }

                $run->save();
                $this->log($run, $tool);
                Hooks::doAction('maintenance.tool.completed', $run, $tool);
            }

            return $run;
        } catch (Throwable $e) {
            return $this->fail($run, $e);
        } finally {
            rescue(fn () => $lock->release(), report: false);
        }
    }

    /** Used by the queued job and the tests: runs every remaining step now. */
    public function runToCompletion(ToolRun $run): ToolRun
    {
        if (! app()->runningInConsole()) {
            @set_time_limit(0);
        }

        while ($run->isRunning()) {
            $before = [$run->progress, $run->state, $run->status];
            $run = $this->advance($run, 30);

            // Another process holds the lock: let it finish.
            if ($run->isRunning() && $before === [$run->progress, $run->state, $run->status]) {
                break;
            }
        }

        return $run;
    }

    /** @return Collection<int, ToolRun> */
    public function active(): Collection
    {
        foreach (array_keys($this->tools()) as $key) {
            $this->releaseStale($key);
        }

        return ToolRun::query()->active()->with('user')->orderBy('id')->get();
    }

    private function releaseStale(string $key): void
    {
        ToolRun::query()->active()->where('tool', $key)
            ->where('heartbeat_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->get()
            ->each(function (ToolRun $run) {
                $run->forceFill(['status' => ToolRun::FAILED, 'error' => __('tools.errors.stalled'), 'finished_at' => now()])->save();
                $this->log($run);
            });
    }

    private function fail(ToolRun $run, Throwable $e): ToolRun
    {
        if (! $e instanceof InvalidArgumentException) {
            report($e);
        }

        // Drop whatever the failed step changed in memory; keep the last saved position.
        rescue(fn () => $run->refresh(), report: false);

        $run->forceFill([
            'status' => ToolRun::FAILED,
            'error' => mb_substr($e->getMessage(), 0, 2000),
            'finished_at' => now(),
        ])->save();

        $this->log($run);
        Hooks::doAction('maintenance.tool.failed', $run, $e);

        return $run;
    }

    private function log(ToolRun $run, ?Tool $tool = null): void
    {
        $tool ??= rescue(fn () => $this->tool($run->tool), report: false);

        ActivityLog::record('tools.'.$run->tool, 'tool_run:'.$run->id, array_filter([
            'status' => $run->status,
            'affected' => $run->affected,
            'params' => $tool ? $tool->loggableParams((array) $run->params) : null,
            'result' => $run->result,
            'error' => $run->error,
            'seconds' => $run->started_at ? (int) $run->started_at->diffInSeconds(now(), true) : null,
        ], fn ($v) => $v !== null && $v !== []), $run->user_id);
    }

    private function usesQueue(): bool
    {
        return (bool) config('qalam.tools_queue')
            && ! in_array(config('queue.default'), ['sync', 'null', null], true);
    }
}
