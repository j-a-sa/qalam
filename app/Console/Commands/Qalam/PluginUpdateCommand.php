<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Marketplace\MarketCatalog;
use App\Marketplace\MarketInstaller;
use RuntimeException;
use Throwable;

class PluginUpdateCommand extends QalamCommand
{
    use InstallsPackages;

    protected $signature = 'qalam:plugin:update {slug? : The plugin to update} {--all : Update every plugin with a newer market version}';

    protected $description = 'Update plugins from the Qalam Market';

    protected function perform(): int
    {
        $slug = $this->argument('slug');

        if (! $slug && ! $this->option('all')) {
            return $this->failure($this->t('plugin.update_what'));
        }

        $installed = app(MarketInstaller::class)->installed()['plugin'];
        $updates = app(MarketCatalog::class)->updates(true, true);

        if ($updates['error']) {
            throw new RuntimeException(__('market.errors.unreachable'));
        }

        $available = [];

        foreach ($updates['updates'] as $update) {
            $version = (string) ($update['version']['number'] ?? '');

            if (($update['type'] ?? null) === 'plugin' && isset($installed[$update['slug'] ?? '']) && version_compare($version, $installed[$update['slug']], '>')) {
                $available[$update['slug']] = $version;
            }
        }

        if ($slug) {
            if (! isset($installed[$slug])) {
                return $this->failure($this->t('plugin.not_found', ['slug' => $slug]));
            }

            $available = array_intersect_key($available, [$slug => true]);
        }

        if ($available === []) {
            return $this->success($this->t('plugin.up_to_date'), ['updated' => []]);
        }

        $updated = [];
        $failed = [];

        foreach ($available as $name => $version) {
            try {
                $this->installPackage($name, 'plugin');
                $updated[$name] = $version;
            } catch (Throwable $e) {
                $failed[$name] = $e->getMessage();
            }
        }

        if ($updated !== []) {
            $this->finishInFreshProcess();
        }

        $data = ['updated' => $updated, 'failed' => $failed];

        if ($failed !== []) {
            return $this->failure($this->t('plugin.update_failed', ['plugins' => implode(', ', array_keys($failed))]), $data);
        }

        return $this->success($this->t('plugin.updated', ['plugins' => implode(', ', array_map(fn ($s, $v) => $s.' '.$v, array_keys($updated), $updated))]), $data);
    }
}
