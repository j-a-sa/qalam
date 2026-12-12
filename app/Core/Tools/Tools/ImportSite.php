<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Tools\Tool;
use App\Core\Transfer\SiteImporter;
use App\Models\ToolRun;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Reads an export ZIP (SiteImporter) into this site. The ZIP is unpacked when the run starts and
 * deleted right after; existing content is never overwritten.
 */
class ImportSite extends Tool
{
    public function key(): string
    {
        return 'site_import';
    }

    public function validate(array $params): array
    {
        $file = (string) ($params['file'] ?? '');
        $root = realpath(storage_path('app')) ?: storage_path('app');

        if ($file === '' || ! is_file($file) || ! str_starts_with(realpath($file) ?: '', $root)) {
            throw new InvalidArgumentException(__('transfer.errors.not_zip'));
        }

        return ['file' => $file, 'users' => (bool) ($params['users'] ?? true), 'settings' => (bool) ($params['settings'] ?? true)];
    }

    public function prepare(ToolRun $run): void
    {
        $file = (string) $run->params['file'];

        try {
            $state = SiteImporter::open($file, ['users' => $run->params['users'] ?? true, 'settings' => $run->params['settings'] ?? true, 'user_id' => $run->user_id]);
        } finally {
            File::delete($file);
        }

        $run->total = SiteImporter::total($state);
        $run->state = $state;
    }

    public function step(ToolRun $run): bool
    {
        $state = (array) $run->state;
        [$read, $done] = (new SiteImporter)->next($state);
        $run->progress += $read;
        $run->state = $state;

        return $done;
    }

    public function finish(ToolRun $run): void
    {
        $state = (array) $run->state;
        $counts = (new SiteImporter)->finish($state);
        $run->affected = (int) array_sum(array_column($counts, 'created'));
        $run->state = [];
        $run->result = ['counts' => $counts, 'from' => $state['manifest']['site']['url'] ?? null, 'qalam' => $state['manifest']['qalam'] ?? null];
    }

    public function loggableParams(array $params): array
    {
        return ['file' => basename((string) ($params['file'] ?? '')), 'users' => $params['users'] ?? true, 'settings' => $params['settings'] ?? true];
    }
}
