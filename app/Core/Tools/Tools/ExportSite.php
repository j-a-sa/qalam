<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Tools\Tool;
use App\Core\Transfer\SiteExporter;
use App\Models\ToolRun;

/** Writes the whole site to a ZIP in the open export format (SiteExporter), kept for download. */
class ExportSite extends Tool
{
    public function key(): string
    {
        return 'site_export';
    }

    public function prepare(ToolRun $run): void
    {
        $run->total = SiteExporter::total();
        $run->state = SiteExporter::start();
    }

    public function step(ToolRun $run): bool
    {
        $state = (array) $run->state;
        [$read, $done] = (new SiteExporter)->next($state);
        $run->progress += $read;
        $run->affected += $read;
        $run->state = $state;

        return $done;
    }

    public function finish(ToolRun $run): void
    {
        $state = (array) $run->state;
        $path = (new SiteExporter)->finish($state);
        $run->state = [];
        $run->result = ['file' => basename($path), 'size' => (int) filesize($path), 'counts' => (array) ($state['counts'] ?? []), 'media_files' => (int) ($state['files'] ?? 0)];
    }
}
