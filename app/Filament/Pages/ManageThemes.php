<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Marketplace\MarketCatalog;
use App\Plugins\PackageInstaller;
use App\Themes\Theme;
use App\Themes\ThemeManager;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;
use UnitEnum;

class ManageThemes extends Page
{
    use \App\Filament\Concerns\ChecksPackageOrigin;

    protected static ?string $slug = 'appearance/themes';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paint-brush';

    protected static ?int $navigationSort = 4;

    protected string $view = 'admin.themes';

    public ?array $data = [];

    /** Set by wire:init once the page is on screen, so the market is only contacted after the first paint. */
    public bool $marketLoaded = false;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('themes.library');
    }

    public function getTitle(): string
    {
        return __('themes.library');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('themes.manage') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function reportAction(): \Filament\Actions\Action
    {
        return \App\Filament\Actions\ReportItemAction::make('theme', 'themes.manage');
    }

    protected function getHeaderActions(): array
    {
        return [Marketplace::refreshAction()->after(fn () => $this->marketLoaded = true)];
    }

    /** Fetches updates for installed themes when the cached copy is older than the TTL (no-op otherwise). */
    public function loadMarket(MarketCatalog $catalog): void
    {
        $catalog->updates();
        $this->marketLoaded = true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                FileUpload::make('package')
                    ->label(__('themes.upload'))
                    ->helperText(__('themes.upload_help'))
                    ->disk('local')
                    ->directory('qalam/packages')
                    ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/octet-stream'])
                    ->maxSize(PackageInstaller::MAX_BYTES / 1024)
                    ->required(),
            ]);
    }

    /** Uploading a package runs its code on the server: an administrator's call, whatever a custom role allows. */
    public function installPackage(PackageInstaller $installer, ThemeManager $themes): void
    {
        abort_unless(static::canAccess() && \App\Filament\Clusters\MaintenanceTools::isSuperAdmin(), 403);

        $path = $this->form->getState()['package'] ?? null;

        if ($path && ! $this->packageCleared(Storage::disk('local')->path((string) $path), 'theme')) {
            return;
        }

        try {
            $result = $installer->install(Storage::disk('local')->path((string) $path), 'theme');
            $themes->refresh();

            if ($theme = $themes->find($result['slug'])) {
                $themes->publishAssets($theme, true);
            }

            Notification::make()->title(__('themes.installed', ['name' => $result['slug']]))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title(__('plugins.errors.install_failed'))->body($e->getMessage())->danger()->send();
        } finally {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            $this->form->fill();
        }
    }

    public function activate(string $slug, ThemeManager $themes): void
    {
        abort_unless(static::canAccess(), 403);

        $theme = $themes->find($slug);

        if ($theme && ! $theme->hasIndexTemplate()) {
            Notification::make()->title(__('plugins.errors.theme_index'))->danger()->send();

            return;
        }

        $themes->activate($slug);
        Notification::make()->title(__('themes.saved'))->success()->send();
    }

    public function rollback(string $slug, \App\Plugins\PreviousVersions $previous): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $version = $previous->restore('theme', $slug);
            Notification::make()->title(__('plugins.rollback.done', ['version' => $version]))->success()->send();
            $this->redirect(static::getUrl());
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title(__('plugins.rollback.failed'))->body($e->getMessage())->danger()->send();
        }
    }

    public function delete(string $slug, ThemeManager $themes): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $themes->delete($slug);
            Notification::make()->title(__('themes.deleted'))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function getViewData(): array
    {
        $themes = app(ThemeManager::class);
        $active = $themes->active()->slug;
        $market = app(MarketCatalog::class)->installedStatus(fetch: false);

        return [
            'themes' => collect($themes->all())->map(fn (Theme $t) => [
                'slug' => $t->slug,
                'name' => $t->name(),
                'version' => $t->version(),
                'previous' => app(\App\Plugins\PreviousVersions::class)->version('theme', $t->slug),
                'author' => (string) ($t->manifest['author'] ?? ''),
                'description' => $t->text('description'),
                'notes' => $t->text('notes'),
                'parent' => $t->parent?->name(),
                'active' => $t->slug === $active,
                'deletable' => $themes->canDelete($t->slug),
                'market' => $market['theme:'.$t->slug] ?? null,
            ])->values()->all(),
        ];
    }
}
