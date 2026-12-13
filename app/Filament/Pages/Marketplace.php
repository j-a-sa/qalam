<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\InAdminHub;
use App\Marketplace\MarketCatalog;
use App\Marketplace\MarketInstaller;
use App\Marketplace\MarketItemDetails;
use App\Marketplace\MarketSources;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class Marketplace extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'marketplace';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 74;

    protected string $view = 'admin.marketplace';

    public string $type = 'plugin';

    public string $source = MarketSources::DEFAULT;

    public string $search = '';

    public string $term = '';

    public int $catalogPage = 1;

    public array $selectedUpdates = [];

    public ?string $detailSlug = null;

    public string $detailType = 'plugin';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('market.title');
    }

    public function getTitle(): string
    {
        return __('market.title');
    }

    public static function canAccess(): bool
    {
        return self::allowed('plugin') || self::allowed('theme');
    }

    /** A catalog entry the page may show: a real plugin/theme with a plain slug (the catalog is remote data). */
    public static function wellFormed(mixed $entry): bool
    {
        return is_array($entry)
            && in_array($entry['type'] ?? null, ['plugin', 'theme'], true)
            && is_string($entry['slug'] ?? null)
            && preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $entry['slug']) === 1;
    }

    public static function allowed(string $type): bool
    {
        return auth()->user()?->can($type === 'theme' ? 'themes.manage' : 'plugins.manage') ?? false;
    }

    public function mount(): void
    {
        if (! self::allowed($this->type)) {
            $this->type = 'theme';
        }
    }

    protected function getHeaderActions(): array
    {
        return [self::refreshAction(), $this->sourcesAction()];
    }

    /** Extra market sources (an administrator's call: their packages run code on the server). */
    public function sourcesAction(): Action
    {
        return Action::make('manageSources')
            ->label(__('market.sources.manage'))
            ->icon('heroicon-o-server-stack')
            ->color('gray')
            ->visible(fn () => \App\Filament\Clusters\MaintenanceTools::isSuperAdmin())
            ->modalHeading(__('market.sources.manage'))
            ->modalDescription(__('market.sources.help'))
            ->fillForm(fn () => ['sources' => array_map(fn (array $s) => ['name' => $s['name'], 'url' => $s['url'], 'public_key' => $s['public_key']], app(MarketSources::class)->extra())])
            ->schema([
                Repeater::make('sources')
                    ->label(__('market.sources.label'))
                    ->hiddenLabel()
                    ->defaultItems(0)
                    ->maxItems(MarketSources::MAX)
                    ->addActionLabel(__('market.sources.add'))
                    ->schema([
                        TextInput::make('name')->label(__('market.sources.name'))->required()->maxLength(60),
                        TextInput::make('url')->label(__('market.sources.url'))->helperText(__('market.sources.url_help'))->required()->url()->startsWith(['https://'])->maxLength(255),
                        TextInput::make('public_key')->label(__('market.sources.public_key'))->helperText(__('market.sources.public_key_help'))->required()->maxLength(100),
                    ]),
            ])
            ->action(function (array $data, Action $action) {
                abort_unless(\App\Filament\Clusters\MaintenanceTools::isSuperAdmin(), 403);

                try {
                    app(MarketSources::class)->save((array) ($data['sources'] ?? []));
                } catch (ValidationException $e) {
                    Notification::make()->title(__('market.sources.not_saved'))->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                    $action->halt();
                }

                if (app(MarketSources::class)->find($this->source) === null) {
                    $this->source = MarketSources::DEFAULT;
                }

                app(MarketCatalog::class)->refresh();
                Notification::make()->title(__('market.sources.saved'))->success()->send();
            });
    }

    public function setSource(string $source): void
    {
        if (app(MarketSources::class)->find($source) !== null) {
            $this->source = $source;
            $this->catalogPage = 1;
        }
    }

    /** "Refresh" header action, shared with the Plugins and Themes pages: clears and refetches the cached catalog. */
    public static function refreshAction(): Action
    {
        return Action::make('refreshMarket')
            ->label(__('market.refresh'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->action(function () {
                app(MarketCatalog::class)->refresh()
                    ? Notification::make()->title(__('market.refreshed'))->success()->send()
                    : Notification::make()->title(__('market.refresh_failed'))->warning()->send();
            });
    }

    public function setType(string $type): void
    {
        if (in_array($type, ['plugin', 'theme'], true) && self::allowed($type)) {
            $this->type = $type;
            $this->catalogPage = 1;
        }
    }

    public function openDetails(string $slug, string $type): void
    {
        if (! in_array($type, ['plugin', 'theme'], true) || ! self::allowed($type) || preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) !== 1) {
            return;
        }

        $this->detailSlug = $slug;
        $this->detailType = $type;
        $this->dispatch('open-modal', id: 'market-item');
    }

    public function closeDetails(): void
    {
        $this->detailSlug = null;
    }

    private function detail(): ?array
    {
        if ($this->detailSlug === null || ! self::allowed($this->detailType)) {
            return null;
        }

        $result = app(MarketCatalog::class)->item($this->detailSlug, $this->source);
        $entry = $result['data'];

        if (! is_array($entry) || ! self::wellFormed($entry) || $entry['slug'] !== $this->detailSlug || $entry['type'] !== $this->detailType) {
            return ['error' => $result['error'] ?? 'server_unavailable'];
        }

        $installed = app(MarketInstaller::class)->installed()[$entry['type']][$entry['slug']] ?? null;
        $details = MarketItemDetails::present($entry, $installed);
        $state = $installed === null ? 'install' : (version_compare($details['version'], $installed, '>') ? 'update' : 'installed');

        return $details + [
            'error' => null,
            'slug' => $entry['slug'],
            'type' => $entry['type'],
            'state' => $entry['type'] === 'plugin' && \App\Plugins\PluginManager::isCoreModule($entry['slug']) ? 'builtin' : $state,
            'preview' => $entry['type'] === 'theme' && filled(config('qalam.demo_url')) ? rtrim((string) config('qalam.demo_url'), '/').'/?'.\App\Themes\ThemePreview::PARAM.'='.$entry['slug'] : null,
        ];
    }

    public function runSearch(): void
    {
        $this->term = mb_substr(trim($this->search), 0, 100);
        $this->catalogPage = 1;
    }

    public function goToPage(int $page): void
    {
        $this->catalogPage = max(1, $page);
    }

    public function updateSelected(MarketInstaller $installer): void
    {
        $this->updateMany(array_map('strval', $this->selectedUpdates), $installer);
    }

    public function updateAll(MarketInstaller $installer): void
    {
        $this->updateMany(array_map(fn (array $u) => $u['type'].':'.$u['slug'], $this->pendingUpdates()), $installer);
    }

    private function updateMany(array $keys, MarketInstaller $installer): void
    {
        $done = 0;
        $asked = [];
        $pending = array_unique($keys);
        $errors = [];

        do {
            $progress = false;

            foreach ($pending as $index => $key) {
                [$type, $slug] = array_pad(explode(':', $key, 2), 2, '');

                if (! in_array($type, ['plugin', 'theme'], true) || $slug === '' || ! self::allowed($type)) {
                    unset($pending[$index]);

                    continue;
                }

                try {
                    $result = $installer->install($slug, $type);
                    $done++;

                    if (($result['new_permissions'] ?? []) !== []) {
                        $asked[] = $slug.': '.\App\Plugins\PluginPermissions::summary($result);
                    }
                    $progress = true;
                    unset($pending[$index], $errors[$key]);
                } catch (Throwable $e) {
                    $errors[$key] = [$slug, $e];
                }
            }
        } while ($progress && $pending !== []);

        $failed = [];

        foreach ($errors as [$slug, $e]) {
            report($e);
            $failed[] = $slug.': '.$e->getMessage();
        }

        // No cache to clear: the updates cache is keyed by the installed versions, so it refetches on the next render.
        $this->selectedUpdates = [];

        if ($done > 0) {
            Notification::make()->title(__('market.updated_count', ['count' => $done]))->body($asked !== [] ? implode("\n", $asked) : null)->persistent($asked !== [])->success()->send();
        }

        if ($failed !== []) {
            Notification::make()->title(__('plugins.errors.install_failed'))->body(implode("\n", $failed))->danger()->persistent()->send();
        }
    }

    private function pendingUpdates(): array
    {
        $installed = app(MarketInstaller::class)->installed();

        return array_values(array_filter(
            app(MarketCatalog::class)->updates()['updates'],
            fn ($u) => is_array($u) && isset($u['slug'], $u['type'])
                && isset($installed[$u['type']][$u['slug']])
                && version_compare((string) ($u['version']['number'] ?? ''), $installed[$u['type']][$u['slug']], '>'),
        ));
    }

    public function install(string $slug, string $type, MarketInstaller $installer): void
    {
        abort_unless(in_array($type, ['plugin', 'theme'], true) && self::allowed($type), 403);

        try {
            $result = $installer->install($slug, $type, app(MarketSources::class)->find($this->source) ? $this->source : MarketSources::DEFAULT);

            $name = (string) ($result['name'][app()->getLocale()] ?? $result['name']['ar'] ?? $slug);
            $key = $type === 'theme' ? 'themes.installed' : ($result['upgrade'] ? 'plugins.updated' : 'plugins.installed');

            $body = $type === 'plugin' ? trim(\App\Plugins\PluginPermissions::summary($result).' '.($result['upgrade'] ? '' : __('market.activate_hint'))) : '';

            Notification::make()->title(__($key, ['name' => $name]))->body($body !== '' ? $body : null)->persistent(($result['new_permissions'] ?? []) !== [])->success()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title(__('plugins.errors.install_failed'))->body($e->getMessage())->danger()->send();
        }
    }

    public function getViewData(): array
    {
        $catalog = app(MarketCatalog::class);
        $installed = app(MarketInstaller::class)->installed();
        $locale = app()->getLocale();

        $page = $catalog->items($this->type, $this->term, $this->catalogPage, $this->source);
        $updates = $catalog->updates();

        $present = function (array $entry) use ($installed, $locale) {
            $type = (string) ($entry['type'] ?? '');
            $current = $installed[$type][$entry['slug'] ?? ''] ?? null;
            $latest = (string) ($entry['version']['number'] ?? '');
            $state = $current === null ? 'install' : (version_compare($latest, $current, '>') ? 'update' : 'installed');
            $state = $type === 'plugin' && \App\Plugins\PluginManager::isCoreModule((string) ($entry['slug'] ?? '')) ? 'builtin' : $state;

            return [
                'slug' => (string) ($entry['slug'] ?? ''),
                'type' => $type,
                'name' => (string) (($entry['name'][$locale] ?? '') ?: ($entry['name']['ar'] ?? '') ?: ($entry['name']['en'] ?? $entry['slug'] ?? '')),
                'summary' => (string) (($entry['summary'][$locale] ?? '') ?: ($entry['summary']['ar'] ?? '') ?: ($entry['summary']['en'] ?? '')),
                'developer' => (string) ($entry['developer'] ?? ''),
                'downloads' => (int) ($entry['downloads'] ?? 0),
                'installs' => (int) ($entry['installs'] ?? 0),
                'rating' => MarketItemDetails::rating($entry),
                // Only web links: the catalog comes from a remote server.
                'url' => preg_match('~^https?://~i', (string) ($entry['url'] ?? '')) ? (string) $entry['url'] : '',
                'version' => $latest,
                'installed' => $current,
                'state' => $state,
                'notice' => MarketCatalog::notice($entry, $locale),
                'changes' => $state === 'update' ? MarketCatalog::changes($entry, (string) $current, $locale) : [],
                'allowed' => self::allowed($type),
            ];
        };

        $staleAt = $page['stale'] ? $page['fetched_at'] : ($updates['stale'] ? $updates['fetched_at'] : null);

        return [
            'sources' => array_map(fn (array $s) => $s['name'], app(MarketSources::class)->all()),
            'error' => $page['data'] === null ? ($page['error'] ?? 'server_unavailable') : null,
            'staleSince' => $staleAt ? now()->setTimestamp($staleAt)->diffForHumans() : null,
            'items' => array_values(array_filter(
                array_map($present, array_values(array_filter((array) ($page['data'] ?? []), [self::class, 'wellFormed']))),
                fn (array $item) => blank($item['notice']) || $item['installed'] !== null,
            )),
            'meta' => $page['meta'],
            'updates' => array_values(array_filter(array_map($present, array_filter($updates['updates'], [self::class, 'wellFormed'])), fn (array $u) => $u['allowed'] && $u['state'] === 'update')),
            'canPlugins' => self::allowed('plugin'),
            'canThemes' => self::allowed('theme'),
            'marketUrl' => (string) config('qalam.market_url'),
            'developerUrl' => (string) config('qalam.developer_url'),
            'detail' => $this->detail(),
        ];
    }
}
