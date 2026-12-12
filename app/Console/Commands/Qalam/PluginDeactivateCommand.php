<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PluginManager;

class PluginDeactivateCommand extends QalamCommand
{
    protected $signature = 'qalam:plugin:deactivate {slug}';

    protected $description = 'Deactivate a plugin';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');
        $plugins = app(PluginManager::class);

        if (! $plugins->manifest($slug)) {
            return $this->failure($this->t('plugin.not_found', ['slug' => $slug]));
        }

        if ($dependents = $plugins->dependents($slug)) {
            return $this->failure($this->t('plugin.needed_by', ['slug' => $slug, 'plugins' => implode(', ', $dependents)]), ['dependents' => $dependents]);
        }

        $plugins->deactivate($slug);

        return $this->success($this->t('plugin.deactivated', ['slug' => $slug]), ['slug' => $slug, 'status' => 'inactive']);
    }
}
