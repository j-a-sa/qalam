<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\Tools\ToolRunner;
use App\Core\Transfer\SiteExporter;
use App\Models\ToolRun;
use Illuminate\Support\Facades\File;
use RuntimeException;

class ExportCommand extends QalamCommand
{
    protected $signature = 'qalam:export {--output= : Copy the ZIP to this path}';

    protected $description = 'Export all content, users (without passwords), settings and media to a ZIP in the open Qalam format';

    protected function perform(): int
    {
        $runner = app(ToolRunner::class);
        $run = $runner->runToCompletion($runner->start('site_export'));

        if ($run->status !== ToolRun::COMPLETED) {
            throw new RuntimeException((string) ($run->error ?: $this->t('export.failed')));
        }

        $path = SiteExporter::path((string) ($run->result['file'] ?? '')) ?? throw new RuntimeException($this->t('export.failed'));
        $output = (string) ($this->option('output') ?? '');

        if ($output !== '') {
            File::ensureDirectoryExists(dirname($output));
            File::copy($path, $output);
            $path = $output;
        }

        return $this->success($this->t('export.done', ['path' => $path]), ['path' => $path] + (array) $run->result);
    }
}
