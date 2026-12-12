<?php

declare(strict_types=1);

namespace App\Filament\Pages\Plugins;

use App\Filament\Concerns\ChecksPackageOrigin;
use App\Filament\Concerns\InAdminHub;
use App\Filament\Pages\Marketplace;
use App\Marketplace\MarketCatalog;
use App\Marketplace\MarketInstaller;
use App\Plugins\PackageInstaller;
use App\Plugins\PluginManager;
use App\Plugins\PluginManifest;
use App\Plugins\PluginPermissions;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;
use UnitEnum;

class ManagePlugins extends Page
{
    use ChecksPackageOrigin;
    use InAdminHub;

    protected static ?string $slug = 'plugins';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    protected static ?int $navigationSort = 75;

    protected string $view = 'admin.plugins';

    public ?array $data = [];

    public array $selected = [];

    /** Set by wire:init once the page is on screen, so the market is only contacted after the first paint. */
    public bool $marketLoaded = false;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('plugins.title');
    }

    public function getTitle(): string
    {
        return __('plugins.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('plugins.manage') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    protected function getHeaderActions(): array
    {
        return [Marketplace::refreshAction()->after(fn () => $this->marketLoaded = true)];
    }

    public function reportAction(): \Filament\Actions\Action
    {
        return \App\Filament\Actions\ReportItemAction::make('plugin', 'plugins.manage');
    }

    /** Fetches updates for installed plugins when the cached copy is older than the TTL (no-op otherwise). */
    public function loadMarket(MarketCatalog $catalog): void
    {
        $catalog->updates();
        $this->marketLoaded = true;
    }

    public function updateFromMarket(string $slug, MarketInstaller $installer, PluginManager $plugins): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $result = $installer->install($slug, 'plugin');
            Notification::make()->title(__('plugins.updated', ['name' => $plugins->manifest($slug)?->name() ?? $slug]))->body(PluginPermissions::summary($result))
                ->persistent(($result['new_permissions'] ?? []) !== [])->success()->send();
            $this->redirect(static::getUrl()); // the next request loads and re-activates the new code
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title(__('plugins.errors.install_failed'))->body($e->getMessage())->danger()->send();
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                FileUpload::make('package')
                    ->label(__('plugins.upload'))
                    ->helperText(__('plugins.upload_help'))
                    ->disk('local')
                    ->directory('qalam/packages')
                    ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/octet-stream'])
                    ->maxSize(PackageInstaller::MAX_BYTES / 1024)
                    ->required(),
            ]);
    }

    /** Uploading a package runs its code on the server: an administrator's call, whatever a custom role allows. */
    public function installPackage(PackageInstaller $installer, PluginManager $plugins): void
    {
        abort_unless(static::canAccess() && \App\Filament\Clusters\MaintenanceTools::isSuperAdmin(), 403);

        $path = $this->form->getState()['package'] ?? null;
        $file = $path ? Storage::disk('local')->path($path) : null;

        if ($file !== null && ! $this->packageCleared($file, 'plugin')) {
            return;
        }

        try {
            $result = $installer->install((string) $file, 'plugin');
            $plugins->refresh();

            if ($result['upgrade']) {
                // The old plugin code is still loaded in this request: re-activate on the next one.
                $plugins->deferUpgrade($result['slug']);
            }

            Notification::make()
                ->title(__($result['upgrade'] ? 'plugins.updated' : 'plugins.installed', ['name' => $plugins->manifest($result['slug'])?->name() ?? $result['slug']]))
                ->body(PluginPermissions::summary($result))
                ->success()
                ->persistent(($result['new_permissions'] ?? []) !== [])
                ->send();

            if ($result['upgrade']) {
                $this->redirect(static::getUrl()); // the next request loads and re-activates the new code
            }
        } catch (Throwable $e) {
            Notification::make()->title(__('plugins.errors.install_failed'))->body($e->getMessage())->danger()->send();
        } finally {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            $this->form->fill();
        }
    }

    public function activate(string $slug, PluginManager $plugins): void
    {
        abort_unless(static::canAccess(), 403);

        $errors = $plugins->activate($slug);

        if ($errors === []) {
            Notification::make()->title(__('plugins.activated'))->success()->send();
            $this->redirect(static::getUrl());

            return;
        }

        Notification::make()->title(__('plugins.errors.activation_failed'))->body(implode("\n", $errors))->danger()->send();
    }

    public function deactivate(string $slug, PluginManager $plugins): void
    {
        abort_unless(static::canAccess(), 403);

        if (\App\Demo\DemoGuard::protectsPlugin(auth()->user(), $slug)) {
            Notification::make()->title(__('admin.demo.blocked'))->warning()->send();

            return;
        }

        if ($this->refuseWhileNeeded($slug, $plugins)) {
            return;
        }

        $plugins->deactivate($slug);
        Notification::make()->title(__('plugins.deactivated'))->success()->send();
        $this->redirect(static::getUrl());
    }

    public function rollback(string $slug, \App\Plugins\PreviousVersions $previous): void
    {
        abort_unless(static::canAccess(), 403);

        if (\App\Demo\DemoGuard::protectsPlugin(auth()->user(), $slug)) {
            Notification::make()->title(__('admin.demo.blocked'))->warning()->send();

            return;
        }

        try {
            $version = $previous->restore('plugin', $slug);
            Notification::make()->title(__('plugins.rollback.done', ['version' => $version]))->body(__('plugins.rollback.data_note'))->success()->send();
            $this->redirect(static::getUrl());
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title(__('plugins.rollback.failed'))->body($e->getMessage())->danger()->send();
        }
    }

    public function uninstall(string $slug, PluginManager $plugins): void
    {
        abort_unless(static::canAccess(), 403);

        if (\App\Demo\DemoGuard::protectsPlugin(auth()->user(), $slug)) {
            Notification::make()->title(__('admin.demo.blocked'))->warning()->send();

            return;
        }

        if (PluginManager::isCoreModule($slug)) {
            Notification::make()->title(__('plugins.errors.core_module'))->warning()->send();

            return;
        }

        if ($this->refuseWhileNeeded($slug, $plugins)) {
            return;
        }

        try {
            $plugins->uninstall($slug);
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            $this->redirect(static::getUrl());

            return;
        }

        Notification::make()->title(__('plugins.uninstalled'))->success()->send();
        $this->redirect(static::getUrl());
    }

    public function activateSelected(PluginManager $plugins): void
    {
        abort_unless(static::canAccess(), 403);

        $done = 0;
        $failed = [];

        foreach ($this->selectedSlugs($plugins) as $slug) {
            if ($plugins->isActive($slug)) {
                continue;
            }

            $errors = $plugins->activate($slug);
            $errors === [] ? $done++ : $failed[] = ($plugins->manifest($slug)?->name() ?? $slug).': '.implode(' ', $errors);
        }

        $this->finishBulk('plugins.bulk.activated', $done, $failed);
    }

    /**
     * Orders a selection so plugins that need others come first: switching off Invoice and Saudi Business
     * together works, because Invoice goes before the plugin it depends on.
     *
     * @param  list<string>  $slugs
     * @return list<string>
     */
    private function dependentsFirst(array $slugs, PluginManager $plugins): array
    {
        $needed = [];

        foreach ($slugs as $slug) {
            foreach ((array) ($plugins->manifest($slug)?->requires()['plugins'] ?? []) as $dependency) {
                $needed[PluginManager::dependency((string) $dependency)[0]] = true;
            }
        }

        usort($slugs, fn (string $a, string $b) => (int) isset($needed[$a]) <=> (int) isset($needed[$b]));

        return $slugs;
    }

    /** Shows why a plugin other active plugins need cannot be switched off or deleted yet. */
    private function refuseWhileNeeded(string $slug, PluginManager $plugins): bool
    {
        $dependents = $plugins->dependents($slug);

        if ($dependents === []) {
            return false;
        }

        Notification::make()->title(__('plugins.errors.needed_by', ['plugins' => implode('، ', $dependents)]))->warning()->send();

        return true;
    }

    public function deactivateSelected(PluginManager $plugins): void
    {
        abort_unless(static::canAccess(), 403);

        $done = 0;
        $failed = [];

        foreach ($this->dependentsFirst($this->selectedSlugs($plugins), $plugins) as $slug) {
            if (\App\Demo\DemoGuard::protectsPlugin(auth()->user(), $slug) || ! $plugins->isActive($slug)) {
                continue;
            }

            if (($dependents = $plugins->dependents($slug)) !== []) {
                $failed[] = ($plugins->manifest($slug)?->name() ?? $slug).': '.__('plugins.errors.needed_by', ['plugins' => implode('، ', $dependents)]);

                continue;
            }

            $plugins->deactivate($slug);
            $done++;
        }

        $this->finishBulk('plugins.bulk.deactivated', $done, $failed);
    }

    public function uninstallSelected(PluginManager $plugins): void
    {
        abort_unless(static::canAccess(), 403);

        $done = 0;
        $failed = [];

        foreach ($this->dependentsFirst($this->selectedSlugs($plugins), $plugins) as $slug) {
            if (\App\Demo\DemoGuard::protectsPlugin(auth()->user(), $slug) || PluginManager::isCoreModule($slug)) {
                continue;
            }

            if (($dependents = $plugins->dependents($slug)) !== []) {
                $failed[] = ($plugins->manifest($slug)?->name() ?? $slug).': '.__('plugins.errors.needed_by', ['plugins' => implode('، ', $dependents)]);

                continue;
            }

            try {
                $plugins->uninstall($slug);
                $done++;
            } catch (Throwable $e) {
                $failed[] = ($plugins->manifest($slug)?->name() ?? $slug).': '.$e->getMessage();
            }
        }

        $this->finishBulk('plugins.bulk.uninstalled', $done, $failed);
    }

    public function toggleAll(PluginManager $plugins): void
    {
        $all = array_keys($plugins->manifests());
        $this->selected = count(array_intersect($all, $this->selected)) === count($all) ? [] : $all;
    }

    private function selectedSlugs(PluginManager $plugins): array
    {
        return array_values(array_filter(array_intersect(array_map('strval', $this->selected), array_keys($plugins->manifests())), fn (string $slug) => ! PluginManager::isCoreModule($slug)));
    }

    private function finishBulk(string $key, int $done, array $failed): void
    {
        $this->selected = [];

        if ($done > 0) {
            Notification::make()->title(__($key, ['count' => $done]))->success()->send();
        }

        if ($failed !== []) {
            Notification::make()->title(__('plugins.bulk.some_failed'))->body(implode("\n", $failed))->danger()->persistent()->send();
        }

        $this->redirect(static::getUrl());
    }

    public function getViewData(): array
    {
        $plugins = app(PluginManager::class);
        $records = $plugins->records();
        $market = app(MarketCatalog::class)->installedStatus(fetch: false);
        $exceeded = PluginPermissions::exceeded();

        return [
            'plugins' => collect($plugins->manifests())->reject(fn (PluginManifest $m) => PluginManager::isCoreModule($m->slug))->map(fn (PluginManifest $m) => [
                'slug' => $m->slug,
                'name' => $m->name(),
                'description' => $m->description(),
                'version' => $m->version(),
                'author' => $m->author(),
                'status' => $plugins->status($m->slug),
                'error' => $records[$m->slug]->last_error ?? null,
                'errorDetail' => \App\Plugins\PluginError::parse($records[$m->slug]->last_error ?? null),
                'failedAt' => $records[$m->slug]->failed_at ?? null,
                'settingsUrl' => $plugins->isActive($m->slug) ? $plugins->settingsUrl($m) : null,
                'manageUrl' => $plugins->isActive($m->slug) ? $this->manageUrl($plugins, $m->slug) : null,
                'requirements' => $plugins->requirementErrors($m),
                'core' => PluginManager::isCoreModule($m->slug),
                'market' => PluginManager::isCoreModule($m->slug) ? null : ($market['plugin:'.$m->slug] ?? null),
                'previous' => app(\App\Plugins\PreviousVersions::class)->version('plugin', $m->slug),
                'permissions' => PluginPermissions::declared($m),
                'exceeded' => $exceeded[$m->slug] ?? [],
            ])->values()->all(),
            'safeMode' => config('qalam.safe_mode'),
        ];
    }

    private function manageUrl(PluginManager $plugins, string $slug): ?string
    {
        try {
            $plugin = $plugins->instance($slug);

            foreach ($plugin?->adminPages() ?? [] as $page) {
                if ($page::canAccess()) {
                    return $page::getUrl();
                }
            }

            foreach ($plugin?->adminResources() ?? [] as $resource) {
                if ($resource::canViewAny()) {
                    return $resource::getUrl('index');
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
