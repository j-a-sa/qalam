<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PluginManager;
use App\Plugins\PreviousVersions;

class PluginRollbackCommand extends QalamCommand
{
    protected $signature = 'qalam:plugin:rollback {slug}';

    protected $description = 'Go back to the version a plugin had before its last update';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');

        if (! app(PluginManager::class)->manifest($slug)) {
            return $this->failure($this->t('plugin.not_found', ['slug' => $slug]));
        }

        if (app(PreviousVersions::class)->version('plugin', $slug) === null) {
            return $this->failure($this->t('common.no_previous', ['slug' => $slug]));
        }

        $version = app(PreviousVersions::class)->restore('plugin', $slug);

        return $this->success($this->t('common.rolled_back', ['slug' => $slug, 'version' => $version]).' '.__('plugins.rollback.data_note'), ['slug' => $slug, 'version' => $version]);
    }
}
