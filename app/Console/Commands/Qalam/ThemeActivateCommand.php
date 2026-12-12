<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Themes\ThemeManager;

class ThemeActivateCommand extends QalamCommand
{
    protected $signature = 'qalam:theme:activate {slug}';

    protected $description = 'Make a theme the active theme';

    protected function perform(): int
    {
        $slug = (string) $this->argument('slug');
        $themes = app(ThemeManager::class);
        $theme = $themes->find($slug);

        if (! $theme) {
            return $this->failure($this->t('theme.not_found', ['slug' => $slug]));
        }

        if (! $theme->hasIndexTemplate()) {
            return $this->failure(__('plugins.errors.theme_index'));
        }

        $themes->activate($slug);

        return $this->success($this->t('theme.activated', ['slug' => $slug]), ['slug' => $slug, 'active' => true]);
    }
}
