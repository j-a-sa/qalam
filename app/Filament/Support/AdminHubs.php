<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Demo\DemoGuard;
use App\Filament\Pages\Marketplace;
use App\Filament\Pages\Plugins\ManagePlugins;
use App\Filament\Pages\Plugins\MarketConnection;
use App\Filament\Pages\Plugins\PluginSettings;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use WeakReference;

use function Filament\Support\original_request;

final class AdminHubs
{
    public const EXTENSIONS = 'extensions';

    public const SECURITY = 'security';

    public const SETTINGS_SCOPE = 'plugin-settings:';

    private static ?WeakReference $request = null;

    private static array $memo = [];

    public static function flush(): void
    {
        self::$memo = [];
        self::$request = null;
    }

    private static function remember(string $key, callable $make): mixed
    {
        $request = request();

        if (self::$request?->get() !== $request) {
            self::$memo = [];
            self::$request = WeakReference::create($request);
        }

        return self::$memo[$key] ??= [$make()];
    }

    public function all(): array
    {
        return self::remember('all', fn () => $this->build())[0];
    }

    private function build(): array
    {
        $hubs = Hooks::applyTypedFilters('array', 'admin.hubs', [
            self::EXTENSIONS => [
                'label' => __('admin.hubs.extensions'),
                'icon' => 'heroicon-o-puzzle-piece',
                'group' => __('admin.nav.system'),
                'sort' => 75,
                'items' => [
                    ['page' => ManagePlugins::class],
                    ['page' => Marketplace::class],
                    ['page' => MarketConnection::class],
                ],
            ],
            self::SECURITY => [
                'label' => __('security.hub'),
                'icon' => 'heroicon-o-shield-check',
                'group' => __('admin.nav.system'),
                'sort' => 74,
                'items' => [
                    ['page' => \App\Filament\Pages\Security\SecuritySettings::class, 'label' => __('admin.hubs.settings')],
                    ['page' => \App\Filament\Resources\AuditLog\AuditLogResource::class],
                    ['page' => \App\Filament\Pages\Security\CoreFiles::class],
                ],
            ],
            'api' => [
                'label' => __('api.admin.hub'),
                'icon' => 'heroicon-o-code-bracket-square',
                'group' => __('admin.nav.system'),
                'sort' => 76,
                'items' => [
                    ['page' => \App\Filament\Pages\Api\ApiSettings::class],
                    ['page' => \App\Filament\Pages\Api\ApiTokens::class],
                    ['page' => \App\Filament\Pages\Api\ApiWebhooks::class],
                ],
            ],
        ]);

        return array_filter($hubs, fn ($hub) => is_array($hub) && is_array($hub['items'] ?? null));
    }

    public function hubOfPlugin(string $slug): ?string
    {
        return $this->index('plugin')[$slug] ?? null;
    }

    public function hubOfPage(string $class): ?string
    {
        return $this->index('page')[$class] ?? null;
    }

    private function index(string $kind): array
    {
        return self::remember('index.'.$kind, function () use ($kind) {
            $index = [];

            foreach ($this->all() as $key => $hub) {
                foreach ($hub['items'] as $item) {
                    if (is_string($item[$kind] ?? null)) {
                        $index[$item[$kind]] ??= $key;
                    }
                }
            }

            return $index;
        })[0];
    }

    public function hubForScopes(array $scopes): ?string
    {
        foreach ($scopes as $scope) {
            if (! is_string($scope)) {
                continue;
            }

            $hub = str_starts_with($scope, self::SETTINGS_SCOPE)
                ? ($this->hubOfPlugin(substr($scope, strlen(self::SETTINGS_SCOPE))) ?? self::EXTENSIONS)
                : $this->hubOfPage($scope);

            if ($hub !== null) {
                return $hub;
            }
        }

        return null;
    }

    public function tabs(string $key, array $scopes = []): array
    {
        $scopes = array_values(array_filter($scopes, 'is_string'));

        return self::remember('tabs.'.$key.'.'.auth()->id().'.'.implode('|', $scopes), fn () => $this->buildTabs($key, $scopes))[0];
    }

    private function buildTabs(string $key, array $scopes): array
    {
        $tabs = [];

        foreach ($this->all()[$key]['items'] ?? [] as $item) {
            $tab = $this->tab($item, $scopes);

            if ($tab !== null) {
                $tabs[] = $tab;
            }
        }

        $onSettings = collect($scopes)->contains(fn ($scope) => is_string($scope) && str_starts_with($scope, self::SETTINGS_SCOPE));

        if ($tabs !== [] && $onSettings && ! collect($tabs)->contains('active', true)) {
            $tabs[0]['active'] = true;
        }

        return $tabs;
    }

    public function navigationItems(string $class): ?array
    {
        $key = $this->hubOfPage($class);

        if ($key === null) {
            return null;
        }

        $hub = $this->all()[$key];
        $first = collect($hub['items'])->pluck('page')->filter()->first(fn (string $page) => $this->registered($page) && $page::shouldRegisterNavigation() && $page::canAccess());
        $tabs = $this->tabs($key);

        if ($first !== $class || $tabs === []) {
            return [];
        }

        return [
            NavigationItem::make((string) $hub['label'])
                ->key('hub.'.$key)
                ->group($hub['group'] ?? null)
                ->icon($hub['icon'] ?? null)
                ->sort((int) ($hub['sort'] ?? 0))
                ->activeWhen(fn (): bool => $this->isCurrent($key))
                ->url($tabs[0]['url']),
        ];
    }

    public function isCurrent(string $key): bool
    {
        $request = original_request();
        $settings = $request->routeIs(PluginSettings::getRouteName());
        $plugin = $settings ? (string) $request->query('plugin') : null;

        if ($settings) {
            return ($this->hubOfPlugin($plugin) ?? self::EXTENSIONS) === $key;
        }

        foreach ($this->all()[$key]['items'] ?? [] as $item) {
            if (isset($item['page']) && $request->routeIs($item['page']::getNavigationItemActiveRoutePattern())) {
                return true;
            }
        }

        return false;
    }

    public static function render(array $scopes): string
    {
        $hubs = app(self::class);
        $html = '';
        $key = $hubs->hubForScopes($scopes);
        $tabs = $key === null ? [] : $hubs->tabs($key, $scopes);

        if (count($tabs) > 1) {
            $html .= view('admin.hub-tabs', ['tabs' => $tabs, 'label' => (string) $hubs->all()[$key]['label']])->render();
        }

        foreach ($scopes as $scope) {
            if (is_string($scope) && ! str_contains($scope, ':') && method_exists($scope, 'featureIsOn') && ! $scope::featureIsOn()) {
                $html .= view('admin.feature-off', ['label' => $scope::featureLabel(), 'url' => $scope::featureSettingsUrl()])->render();
            }
        }

        return $html;
    }

    public static function pluginSettingsUrl(string $slug): ?string
    {
        $plugins = app(PluginManager::class);
        $manifest = $plugins->manifest($slug);

        return $manifest !== null && $plugins->isActive($slug) ? $plugins->settingsUrl($manifest) : null;
    }

    private function tab(array $item, array $scopes): ?array
    {
        if (isset($item['page'])) {
            $page = $item['page'];

            if (! $this->navigable($page)) {
                return null;
            }

            return [
                'label' => (string) ($item['label'] ?? $page::getNavigationLabel()),
                'url' => $page::getUrl(),
                'active' => in_array($page, $scopes, true),
            ];
        }

        if (isset($item['plugin'])) {
            $plugins = app(PluginManager::class);
            $slug = $item['plugin'];

            if (! $plugins->isActive($slug) || ! PluginSettings::canAccess() || ($plugins->manifest($slug)?->settingsSchema() ?? []) === []) {
                return null;
            }

            return [
                'label' => (string) ($item['label'] ?? __('plugins.settings')),
                'url' => PluginSettings::getUrl(['plugin' => $slug]),
                'active' => in_array(self::SETTINGS_SCOPE.$slug, $scopes, true),
            ];
        }

        if (isset($item['url'], $item['label']) && ($item['visible'] ?? true)) {
            return ['label' => (string) $item['label'], 'url' => (string) $item['url'], 'active' => false];
        }

        return null;
    }

    private function navigable(string $page): bool
    {
        return $this->registered($page) && $page::shouldRegisterNavigation() && $page::canAccess() && DemoGuard::allowsPage(auth()->user(), $page);
    }

    private function registered(string $page): bool
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        return class_exists($page) && (in_array($page, $panel->getPages(), true) || in_array($page, $panel->getResources(), true));
    }
}
