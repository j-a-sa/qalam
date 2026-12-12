<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PluginManager;

class PluginActivateCommand extends QalamCommand
{
    protected $signature = 'qalam:plugin:activate {slug}';

    protected $description = 'Activate a plugin';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');
        $plugins = app(PluginManager::class);

        if (! $plugins->manifest($slug)) {
            return $this->failure($this->t('plugin.not_found', ['slug' => $slug]));
        }

        if ($plugins->isActive($slug)) {
            return $this->success($this->t('plugin.already_active', ['slug' => $slug]), ['slug' => $slug, 'status' => 'active']);
        }

        $errors = $plugins->activate($slug);

        if ($errors !== []) {
            return $this->failure($this->t('plugin.activation_failed', ['errors' => implode(' ', $errors)]), ['slug' => $slug, 'errors' => $errors]);
        }

        return $this->success($this->t('plugin.activated', ['slug' => $slug]), ['slug' => $slug, 'status' => 'active']);
    }
}
