<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PreviousVersions;
use App\Themes\Theme;
use App\Themes\ThemeManager;

class ThemeListCommand extends QalamCommand
{
    protected $signature = 'qalam:theme:list';

    protected $description = 'List installed themes';

    protected function perform(): int
    {
        $themes = app(ThemeManager::class);
        $previous = app(PreviousVersions::class);
        $active = $themes->active()->slug;

        $data = array_values(array_map(fn (Theme $theme) => [
            'slug' => $theme->slug,
            'name' => $theme->name(),
            'version' => $theme->version(),
            'parent' => $theme->parent?->slug,
            'active' => $theme->slug === $active,
            'previous_version' => $previous->version('theme', $theme->slug),
        ], $themes->all()));

        $rows = array_map(fn (array $t) => [
            $t['slug'],
            $t['name'],
            $t['version'],
            $t['parent'] ?? '-',
            $t['active'] ? $this->t('status.active') : '',
            $t['previous_version'] ?? '-',
        ], $data);

        return $this->listing(
            [$this->t('columns.slug'), $this->t('columns.name'), $this->t('columns.version'), $this->t('columns.parent'), $this->t('columns.status'), $this->t('columns.previous')],
            $rows,
            $data,
        );
    }
}
