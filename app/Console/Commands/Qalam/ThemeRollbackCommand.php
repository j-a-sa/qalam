<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PreviousVersions;
use App\Themes\ThemeManager;

class ThemeRollbackCommand extends QalamCommand
{
    protected $signature = 'qalam:theme:rollback {slug}';

    protected $description = 'Go back to the version a theme had before its last update';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');

        if (! app(ThemeManager::class)->find($slug)) {
            return $this->failure($this->t('theme.not_found', ['slug' => $slug]));
        }

        if (app(PreviousVersions::class)->version('theme', $slug) === null) {
            return $this->failure($this->t('common.no_previous', ['slug' => $slug]));
        }

        $version = app(PreviousVersions::class)->restore('theme', $slug);

        return $this->success($this->t('common.rolled_back', ['slug' => $slug, 'version' => $version]), ['slug' => $slug, 'version' => $version]);
    }
}
