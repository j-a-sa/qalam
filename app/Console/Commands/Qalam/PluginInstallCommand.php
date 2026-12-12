<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Plugins\PluginManager;
use RuntimeException;

class PluginInstallCommand extends QalamCommand
{
    use InstallsPackages;

    protected $signature = 'qalam:plugin:install {source : A market slug or the path of a plugin ZIP file} {--activate : Activate the plugin after installing it}';

    protected $description = 'Install or upgrade a plugin from the market or a ZIP file';

    protected function perform(): int
    {
        $result = $this->installPackage((string) $this->argument('source'), 'plugin');
        $plugins = app(PluginManager::class);

        if ($result['upgrade']) {
            $finished = $this->finishInFreshProcess();

            return $this->success($this->t('plugin.upgraded', ['slug' => $result['slug'], 'version' => $result['version'] ?? '']).($finished ? '' : ' '.$this->t('plugin.next_request')), $result);
        }

        if ($this->option('activate')) {
            $errors = $plugins->activate($result['slug']);

            if ($errors !== []) {
                throw new RuntimeException($this->t('plugin.activation_failed', ['errors' => implode(' ', $errors)]));
            }
        }

        return $this->success($this->t($this->option('activate') ? 'plugin.installed_active' : 'plugin.installed', ['slug' => $result['slug'], 'version' => $result['version'] ?? '']), $result);
    }
}
