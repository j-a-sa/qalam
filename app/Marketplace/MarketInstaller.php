<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Plugins\PackageInstaller;
use App\Plugins\PluginManager;
use App\Releases\ReleaseVerifier;
use App\Themes\Theme;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MarketInstaller
{
    public function __construct(
        private readonly MarketClient $client,
        private readonly ReleaseVerifier $verifier,
        private readonly PackageInstaller $installer,
        private readonly PluginManager $plugins,
        private readonly ThemeManager $themes,
        private readonly MarketSources $sources,
    ) {}

    public function installed(): array
    {
        $plugins = [];

        foreach ($this->plugins->manifests() as $manifest) {
            if (! \App\Plugins\PluginManager::isCoreModule($manifest->slug)) {
                $plugins[$manifest->slug] = $manifest->version();
            }
        }

        $themes = [];

        foreach ($this->themes->all() as $theme) {
            $themes[$theme->slug] = $theme->version();
        }

        return ['plugin' => $plugins, 'theme' => $themes];
    }

    public function active(): array
    {
        $theme = $this->themes->active();
        $plugins = array_filter($this->plugins->activeSlugs(), fn (string $slug) => ! PluginManager::isCoreModule($slug));

        return array_values(array_unique([...$plugins, $theme->slug, ...($theme->parent ? [$theme->parent->slug] : [])]));
    }

    /** Installs or updates from $source, by default the source the installed copy came from (else Qalam Market). */
    public function install(string $slug, ?string $expectedType = null, ?string $source = null): array
    {
        if ($expectedType !== 'theme' && \App\Plugins\PluginManager::isCoreModule($slug)) {
            throw new RuntimeException(__('plugins.errors.core_module'));
        }

        $source ??= $expectedType !== null ? $this->sources->origin($expectedType, $slug) : $this->sources->origin(isset($this->installed()['theme'][$slug]) ? 'theme' : 'plugin', $slug);
        $origin = $this->sources->find($source) ?? throw new RuntimeException(__('market.sources.missing'));
        $client = $source === MarketSources::DEFAULT ? $this->client : $this->client->at($origin['url']);
        $verifier = $source === MarketSources::DEFAULT ? $this->verifier : $this->sources->verifier($source);
        $entry = $client->item($slug);

        if (isset($entry['error'])) {
            throw new RuntimeException(__('market.errors.'.($entry['error'] === 'not_found' ? 'not_found' : 'unreachable')));
        }

        $type = (string) ($entry['type'] ?? '');
        $version = is_array($entry['version'] ?? null) ? $entry['version'] : [];

        if (($entry['slug'] ?? null) !== $slug || ! in_array($type, ['plugin', 'theme'], true) || empty($version['download_url']) || empty($version['sha256']) || empty($version['signature'])) {
            throw new RuntimeException(__('market.errors.invalid_response'));
        }

        if ($expectedType !== null && $type !== $expectedType) {
            throw new RuntimeException(__('market.errors.invalid_response'));
        }

        // Retired items (e.g. merged into core) can still be updated or reinstalled where they exist, but not newly installed.
        if (($entry['deprecated'] ?? false) && ! isset($this->installed()[$type][$slug])) {
            throw new RuntimeException((string) MarketCatalog::notice($entry));
        }

        if (($entry['free'] ?? false) !== true) {
            throw new RuntimeException(__('market.errors.paid'));
        }

        if (! empty($version['requires_php']) && ! $this->satisfies(PHP_VERSION, (string) $version['requires_php'])) {
            throw new RuntimeException(__('plugins.errors.php', ['version' => $version['requires_php']]));
        }

        if (! empty($version['requires_qalam']) && ! $this->satisfies((string) config('qalam.version'), (string) $version['requires_qalam'])) {
            throw new RuntimeException(__('plugins.errors.qalam', ['version' => $version['requires_qalam']]));
        }

        $dir = storage_path('app/qalam/tmp');
        File::ensureDirectoryExists($dir);
        $zip = $dir.'/market-'.Str::random(16).'.zip';

        try {
            $this->download((string) $version['download_url'], $zip, $source === MarketSources::DEFAULT ? null : $origin['url']);

            if (! $verifier->verify($zip, (string) $version['sha256'], (string) $version['signature'])) {
                throw new RuntimeException(__('market.errors.signature'));
            }

            $result = $this->installer->install($zip, $type, $slug);
        } finally {
            File::delete($zip);
        }

        $this->sources->remember($type, $slug, $source);

        if ($type === 'plugin') {
            $this->plugins->refresh();

            if ($result['upgrade']) {
                // The old plugin code is still loaded in this request: re-activate on the next one.
                $this->plugins->deferUpgrade($result['slug']);
            }
        } else {
            $this->themes->refresh();

            if ($theme = $this->themes->find($result['slug'])) {
                $this->publish($theme);
            }
        }

        return $result + ['type' => $type, 'name' => $entry['name'] ?? [], 'source' => $source];
    }

    private function publish(Theme $theme): void
    {
        try {
            $this->themes->publishAssets($theme, true);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function download(string $url, string $target, ?string $source = null): void
    {
        if (! MarketApi::trustedDownload($url, $source)) {
            throw new RuntimeException(__('market.errors.invalid_response'));
        }

        try {
            $response = Http::timeout(120)->connectTimeout(10)->withoutRedirecting()->withUserAgent('Qalam/'.config('qalam.version'))
                ->sink($target)->get($url);
        } catch (Throwable) {
            throw new RuntimeException(__('market.errors.unreachable'));
        }

        if (! $response->successful()) {
            throw new RuntimeException(__('market.errors.download_failed'));
        }

        if (filesize($target) > PackageInstaller::MAX_BYTES) {
            throw new RuntimeException(__('plugins.errors.zip_too_large'));
        }
    }

    private function satisfies(string $version, string $constraint): bool
    {
        return \App\Plugins\VersionConstraint::satisfies($version, $constraint);
    }
}
