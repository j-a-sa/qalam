<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\Tools\ToolRunner;
use App\Models\ToolRun;
use RuntimeException;

class CacheFlushCommand extends QalamCommand
{
    protected $signature = 'qalam:cache:flush';

    protected $description = 'Clear the page, application, view, route and config caches';

    protected function perform(): int
    {
        $runner = app(ToolRunner::class);
        $run = $runner->runToCompletion($runner->start('clear_cache', ['target' => 'all']));

        if ($run->status !== ToolRun::COMPLETED) {
            throw new RuntimeException((string) ($run->error ?: $this->t('cache.flush_failed')));
        }

        return $this->success($this->t('cache.flushed'), ['result' => $run->result ?? null]);
    }
}
