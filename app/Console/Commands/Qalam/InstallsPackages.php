<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\System\ServerCapabilities;
use App\Marketplace\MarketInstaller;
use App\Plugins\PackageInstaller;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

trait InstallsPackages
{
    protected function installPackage(string $source, string $type): array
    {
        if (str_ends_with(strtolower($source), '.zip') || is_file($source)) {
            $path = realpath($source);

            if ($path === false || ! is_file($path)) {
                throw new RuntimeException($this->t('common.file_missing', ['path' => $source]));
            }

            $result = app(PackageInstaller::class)->install($path, $type);

            if ($type === 'plugin') {
                $plugins = app(PluginManager::class);
                $plugins->refresh();

                if ($result['upgrade']) {
                    $plugins->deferUpgrade($result['slug']);
                }
            } else {
                $themes = app(ThemeManager::class);
                $themes->refresh();

                if ($theme = $themes->find($result['slug'])) {
                    $themes->publishAssets($theme, true);
                }
            }

            return $result + ['source' => 'zip'];
        }

        if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $source)) {
            throw new RuntimeException($this->t('common.bad_source', ['source' => $source]));
        }

        return app(MarketInstaller::class)->install($source, $type) + ['source' => 'market'];
    }

    protected function finishInFreshProcess(): bool
    {
        if (! ServerCapabilities::procOpenAvailable()) {
            return false;
        }

        try {
            return Process::path(base_path())->timeout(300)->run([PHP_BINARY, 'artisan', 'qalam:plugin:list', '--json'])->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
