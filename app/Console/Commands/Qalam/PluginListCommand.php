<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PluginManager;
use App\Plugins\PreviousVersions;

class PluginListCommand extends QalamCommand
{
    protected $signature = 'qalam:plugin:list {--status= : Only plugins with this status (active, inactive, installed, failed)}';

    protected $description = 'List installed plugins';

    protected function perform(): int
    {
        $plugins = app(PluginManager::class);
        $previous = app(PreviousVersions::class);
        $records = $plugins->records();
        $wanted = $this->option('status');
        $data = [];

        foreach ($plugins->manifests() as $slug => $manifest) {
            $status = $plugins->status($slug);

            if ($wanted && $status !== $wanted) {
                continue;
            }

            $data[] = [
                'slug' => $slug,
                'name' => $manifest->name(),
                'version' => $manifest->version(),
                'status' => $status,
                'core_module' => PluginManager::isCoreModule($slug),
                'previous_version' => $previous->version('plugin', $slug),
                'error' => $records[$slug]->last_error ?? null,
            ];
        }

        foreach ($plugins->broken() as $folder => $error) {
            $data[] = ['slug' => $folder, 'name' => $folder, 'version' => null, 'status' => 'broken', 'core_module' => false, 'previous_version' => null, 'error' => (string) $error];
        }

        $rows = array_map(fn (array $p) => [
            $p['slug'],
            $p['name'],
            $p['version'] ?? '-',
            $this->t('status.'.$p['status']),
            $p['previous_version'] ?? '-',
            $p['error'] ? mb_strimwidth((string) $p['error'], 0, 60, '…') : '',
        ], $data);

        return $this->listing(
            [$this->t('columns.slug'), $this->t('columns.name'), $this->t('columns.version'), $this->t('columns.status'), $this->t('columns.previous'), $this->t('columns.error')],
            $rows,
            $data,
        );
    }
}
