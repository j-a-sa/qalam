<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Search\Reindexer;
use App\Search\SearchEngines;

class SearchReindexCommand extends QalamCommand
{
    protected $signature = 'qalam:search:reindex {--fresh : Start over even if a rebuild is in progress}';

    protected $description = 'Rebuild the search index';

    protected function perform(): int
    {
        if ($this->option('fresh') && Reindexer::running()) {
            Reindexer::cancel();
        }

        $engine = SearchEngines::active();
        $total = 0;

        if (! $this->json()) {
            $this->components->info($this->t('search.started', ['engine' => SearchEngines::label($engine)]));
        }

        Reindexer::run(function (array $state) use (&$total) {
            $total = (int) $state['total'];

            if (! $this->json() && (int) $state['done'] > 0) {
                $this->line('  '.$this->t('search.progress', ['done' => (int) $state['done'], 'total' => $total]));
            }
        });

        return $this->success($this->t('search.done', ['engine' => SearchEngines::label($engine)]), [
            'engine' => $engine,
            'posts' => $total,
            'ready' => Reindexer::ready($engine),
        ]);
    }
}
