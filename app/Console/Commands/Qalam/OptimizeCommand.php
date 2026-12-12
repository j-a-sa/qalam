<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\System\AutoOptimizer;
use RuntimeException;

class OptimizeCommand extends QalamCommand
{
    protected $signature = 'qalam:optimize';

    protected $description = 'Cache config, routes, views and events, then reset OPcache; undone step by step if anything fails';

    protected function perform(): int
    {
        $result = AutoOptimizer::run();

        if ($result['failed'] !== []) {
            throw new RuntimeException($this->t('optimize.failed', ['steps' => implode(', ', array_keys($result['failed']))]));
        }

        return $this->success($this->t('optimize.done', ['steps' => implode(', ', $result['cached'])]), $result);
    }
}
