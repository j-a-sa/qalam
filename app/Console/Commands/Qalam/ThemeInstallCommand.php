<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

class ThemeInstallCommand extends QalamCommand
{
    use InstallsPackages;

    protected $signature = 'qalam:theme:install {source : A market slug or the path of a theme ZIP file} {--activate : Use the theme after installing it}';

    protected $description = 'Install or upgrade a theme from the market or a ZIP file';

    protected function perform(): int
    {
        $result = $this->installPackage((string) $this->argument('source'), 'theme');

        if ($this->option('activate')) {
            return $this->call('qalam:theme:activate', ['slug' => $result['slug'], '--json' => $this->json(), '--lang' => $this->language()]);
        }

        return $this->success($this->t($result['upgrade'] ? 'theme.upgraded' : 'theme.installed', ['slug' => $result['slug'], 'version' => $result['version'] ?? '']), $result);
    }
}
