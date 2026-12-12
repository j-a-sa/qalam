<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Core\Maintenance\MaintenanceMode;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class PackageInstaller
{
    public const MAX_ENTRIES = 3000;

    public const MAX_BYTES = 60 * 1024 * 1024;

    // Executable extensions anywhere in a name (x.php.png runs as PHP on some Apache AddHandler
    // setups), plus server config files. Theme assets are copied into the public web root.
    public const THEME_FORBIDDEN = '/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|exe|bat)(\.|$)|\.(htaccess|htpasswd|user\.ini|shtml)$/i';

    public function install(string $zipPath, string $type, ?string $expectedSlug = null): array
    {
        if (! in_array($type, ['plugin', 'theme'], true)) {
            throw new RuntimeException('Unknown package type.');
        }

        // Installing or upgrading a plugin swaps live PHP code: show the maintenance page meanwhile
        // (switched off again afterwards, even on failure; a mode the admin set is left alone).
        if ($type === 'plugin') {
            return app(MaintenanceMode::class)->during('plugin-install', fn () => $this->extractPackage($zipPath, $type, $expectedSlug));
        }

        return $this->extractPackage($zipPath, $type, $expectedSlug);
    }

    private function extractPackage(string $zipPath, string $type, ?string $expectedSlug = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException(__('plugins.errors.zip_missing'));
        }

        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(__('plugins.errors.zip_invalid'));
        }

        try {
            $root = $this->inspect($zip, $type);
            $staging = storage_path('app/qalam/tmp/'.Str::uuid());
            File::ensureDirectoryExists($staging);

            if (! $zip->extractTo($staging)) {
                throw new RuntimeException(__('plugins.errors.zip_invalid'));
            }
        } finally {
            $zip->close();
        }

        try {
            $source = $root === '' ? $staging : $staging.'/'.$root;
            $manifestFile = $source.'/'.($type === 'plugin' ? 'plugin.json' : 'theme.json');
            $manifest = json_decode((string) @file_get_contents($manifestFile), true);

            if (! is_array($manifest)) {
                throw new RuntimeException(__('plugins.errors.manifest_missing'));
            }

            $slug = (string) ($manifest['slug'] ?? ($root !== '' ? basename($root) : ''));

            if (! preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) || ($expectedSlug !== null && $slug !== $expectedSlug)) {
                throw new RuntimeException(__('plugins.errors.slug_invalid'));
            }

            if ($type === 'plugin' && PluginManager::isCoreModule($slug)) {
                throw new RuntimeException(__('plugins.errors.core_module'));
            }

            // Every page falls back to index.twig; a theme without one (that doesn't inherit it from a parent) can't render anything.
            if ($type === 'theme' && ! is_string($manifest['parent'] ?? null) && ! is_file($source.'/templates/index.twig')) {
                throw new RuntimeException(__('plugins.errors.theme_index'));
            }

            if ($type === 'plugin') {
                $check = $staging.'/__check/'.$slug;

                if ($root === '') {
                    File::ensureDirectoryExists($check);

                    foreach (array_diff(scandir($staging) ?: [], ['.', '..', '__check']) as $entry) {
                        rename($staging.'/'.$entry, $check.'/'.$entry);
                    }
                } else {
                    File::ensureDirectoryExists(dirname($check));
                    File::moveDirectory($source, $check);
                }
                PluginManifest::fromDirectory($check);
                $source = $check;
            }

            $target = base_path(($type === 'plugin' ? 'plugins' : 'themes').'/'.$slug);
            $upgrade = is_dir($target);
            $version = (string) ($manifest['version'] ?? '');

            if ($upgrade) {
                $existing = json_decode((string) @file_get_contents($target.'/'.($type === 'plugin' ? 'plugin.json' : 'theme.json')), true);

                if (version_compare((string) ($manifest['version'] ?? '0'), (string) ($existing['version'] ?? '0'), '<')) {
                    throw new RuntimeException(__('plugins.errors.older_version'));
                }

                // Checked before the installed files are touched: an upgrade that could not be re-activated
                // afterwards (needs a newer PHP/Qalam or another plugin) is refused, not half-applied.
                if ($type === 'plugin') {
                    $plugins = app(PluginManager::class);
                    $errors = $plugins->requirementErrors(PluginManifest::fromDirectory($source), $plugins->isActive($slug));

                    if ($errors !== []) {
                        throw new RuntimeException(__('plugins.errors.upgrade_requirements', ['errors' => implode(' ', $errors)]));
                    }
                }

                $this->announce($type, $slug, $version, true, false);
                $backup = storage_path('app/qalam/tmp/backup-'.$slug.'-'.time());
                File::moveDirectory($target, $backup);
            } else {
                $this->announce($type, $slug, $version, false, false);
            }

            if (! File::moveDirectory($source, $target)) {
                if ($upgrade && isset($backup)) {
                    File::moveDirectory($backup, $target);
                }

                throw new RuntimeException(__('plugins.errors.write_failed'));
            }

            if (isset($backup)) {
                app(PreviousVersions::class)->keep($type, $slug, $backup);
            }

            $permissions = $type === 'plugin' ? PluginPermissions::declared($manifest) : [];
            $added = $type === 'plugin' ? PluginPermissions::grant($slug, $permissions) : [];

            $this->announce($type, $slug, $version, $upgrade, true);

            return ['slug' => $slug, 'version' => $version, 'upgrade' => $upgrade, 'permissions' => $permissions, 'new_permissions' => $added];
        } finally {
            File::deleteDirectory($staging);
        }
    }

    private function announce(string $type, string $slug, string $version, bool $upgrade, bool $done): void
    {
        match ([$type, $upgrade, $done]) {
            ['plugin', false, false] => Hooks::doAction('plugin.package.installing', $slug, $version),
            ['plugin', false, true] => Hooks::doAction('plugin.package.installed', $slug, $version),
            ['plugin', true, false] => Hooks::doAction('plugin.package.updating', $slug, $version),
            ['plugin', true, true] => Hooks::doAction('plugin.package.updated', $slug, $version),
            ['theme', false, false] => Hooks::doAction('appearance.theme.installing', $slug, $version),
            ['theme', false, true] => Hooks::doAction('appearance.theme.installed', $slug, $version),
            ['theme', true, false] => Hooks::doAction('appearance.theme.updating', $slug, $version),
            ['theme', true, true] => Hooks::doAction('appearance.theme.updated', $slug, $version),
        };
    }

    private function inspect(ZipArchive $zip, string $type): string
    {
        if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException(__('plugins.errors.zip_invalid'));
        }

        $total = 0;
        $roots = [];
        $seen = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = (string) ($stat['name'] ?? '');
            $total += (int) ($stat['size'] ?? 0);

            if ($name === '' || str_contains($name, '\\') || str_starts_with($name, '/') || str_contains($name, '//') || preg_match('#(^|/)\.{1,2}(/|$)#', $name) || preg_match('/^[a-zA-Z]:/', $name)) {
                throw new RuntimeException(__('plugins.errors.zip_unsafe'));
            }

            $key = mb_strtolower(rtrim($name, '/'));

            if (isset($seen[$key])) {
                throw new RuntimeException(__('plugins.errors.zip_unsafe'));
            }

            $seen[$key] = true;

            $zip->getExternalAttributesIndex($i, $opsys, $attr);

            if ($opsys === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                throw new RuntimeException(__('plugins.errors.zip_unsafe'));
            }

            if ($type === 'theme' && preg_match(self::THEME_FORBIDDEN, $name)) {
                throw new RuntimeException(__('plugins.errors.theme_php'));
            }

            if (str_starts_with($name, '__MACOSX/')) {
                continue;
            }

            $roots[explode('/', $name)[0]] = str_contains($name, '/');
        }

        if ($total > self::MAX_BYTES) {
            throw new RuntimeException(__('plugins.errors.zip_too_large'));
        }

        $manifest = $type === 'plugin' ? 'plugin.json' : 'theme.json';

        if (isset($roots[$manifest])) {
            return '';
        }

        $folders = array_keys(array_filter($roots));

        if (count($roots) === 1 && count($folders) === 1 && $zip->locateName($folders[0].'/'.$manifest) !== false) {
            return $folders[0];
        }

        throw new RuntimeException(__('plugins.errors.manifest_missing'));
    }
}
