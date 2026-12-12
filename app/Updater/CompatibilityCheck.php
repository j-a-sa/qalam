<?php

declare(strict_types=1);

namespace App\Updater;

use App\Marketplace\MarketCatalog;
use App\Plugins\PluginManager;
use App\Plugins\VersionConstraint;
use App\Themes\ThemeManager;
use Throwable;

/** What will not work, or will be replaced, after updating Qalam to a given version. */
class CompatibilityCheck
{
    public function __construct(
        private readonly PluginManager $plugins,
        private readonly ThemeManager $themes,
        private readonly MarketCatalog $catalog,
    ) {}

    /** @return list<array{type: string, slug: string, name: string, reason: string, detail: string}> */
    public function against(string $version): array
    {
        $issues = [];

        foreach ($this->plugins->activeSlugs() as $slug) {
            $manifest = $this->plugins->manifest($slug);
            $constraint = (string) ($manifest?->requires()['qalam'] ?? '');

            if ($manifest && $constraint !== '' && ! VersionConstraint::satisfies($version, $constraint)) {
                $issues['plugin:'.$slug] = ['type' => 'plugin', 'slug' => $slug, 'name' => $manifest->name(), 'reason' => 'requires', 'detail' => $constraint];
            }
        }

        $theme = $this->activeTheme();

        while ($theme !== null) {
            $constraint = (string) ($theme->manifest['requires']['qalam'] ?? '');

            if ($constraint !== '' && ! VersionConstraint::satisfies($version, $constraint)) {
                $issues['theme:'.$theme->slug] = ['type' => 'theme', 'slug' => $theme->slug, 'name' => $theme->name(), 'reason' => 'requires', 'detail' => $constraint];
            }

            $theme = $theme->parent;
        }

        foreach ($this->catalog->updates(fetch: false)['deprecated'] as $entry) {
            $type = (string) ($entry['type'] ?? '');
            $slug = (string) ($entry['slug'] ?? '');
            $core = (string) ($entry['deprecation']['core_version'] ?? '');

            if ($core === '' || version_compare($version, $core, '<') || isset($issues[$type.':'.$slug])) {
                continue;
            }

            $name = $type === 'plugin' ? $this->plugins->manifest($slug)?->name() : $this->themes->find($slug)?->name();

            if ($name !== null) {
                $issues[$type.':'.$slug] = ['type' => $type, 'slug' => $slug, 'name' => $name, 'reason' => 'merged', 'detail' => $core];
            }
        }

        return array_values($issues);
    }

    private function activeTheme(): ?\App\Themes\Theme
    {
        try {
            return $this->themes->active();
        } catch (Throwable) {
            return null;
        }
    }
}
