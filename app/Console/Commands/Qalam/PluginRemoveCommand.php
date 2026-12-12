<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PluginManager;

class PluginRemoveCommand extends QalamCommand
{
    protected $signature = 'qalam:plugin:remove {slug} {--force : Do not ask for confirmation}';

    protected $description = 'Uninstall a plugin: roll back its tables and delete its files';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');
        $plugins = app(PluginManager::class);

        if (! $plugins->manifest($slug)) {
            return $this->failure($this->t('plugin.not_found', ['slug' => $slug]));
        }

        if (PluginManager::isCoreModule($slug)) {
            return $this->failure(__('plugins.errors.core_module'));
        }

        if ($dependents = $plugins->dependents($slug)) {
            return $this->failure($this->t('plugin.needed_by', ['slug' => $slug, 'plugins' => implode(', ', $dependents)]), ['dependents' => $dependents]);
        }

        if (! $this->confirmed($this->t('plugin.confirm_remove', ['slug' => $slug]))) {
            return $this->failure($this->t('common.cancelled'));
        }

        $plugins->uninstall($slug);

        return $this->success($this->t('plugin.removed', ['slug' => $slug]), ['slug' => $slug]);
    }
}
