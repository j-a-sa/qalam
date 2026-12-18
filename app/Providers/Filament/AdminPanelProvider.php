<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Core\Settings\Settings;
use App\Demo\DemoGuard;
use App\Filament\Auth\EditProfile;
use App\Filament\Pages\Dashboard;
use App\Filament\Support\AdminHubs;
use App\Filament\Support\InitialsAvatar;
use App\Http\Middleware\RequireMultiFactorAuthentication;
use App\Http\Middleware\SetAdminLocale;
use App\Plugins\PluginManager;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        // No-op unless the signed-in user is the demo administrator (QALAM_DEMO=true).
        DemoGuard::register();

        \Illuminate\Support\Facades\Event::listen(\Filament\Resources\Events\RecordSaved::class, fn ($record, $data, $page) => self::refreshTabTitle($page));
    }

    public static function refreshTabTitle(\Filament\Resources\Pages\Page $page): void
    {
        $title = trim(strip_tags((string) $page->getTitle()));
        $brand = trim(strip_tags((string) filament()->getBrandName()));
        $text = implode(' - ', array_filter([$title, $brand], 'filled'));

        if ($text !== '') {
            $page->js('document.title = '.json_encode($text, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).';');
        }
    }

    public function panel(Panel $panel): Panel
    {
        $plugins = app(PluginManager::class);

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(\App\Filament\Auth\Login::class)
            ->registration(\App\Filament\Auth\Register::class)
            ->emailVerification()
            ->passwordReset(...(config('qalam.demo.enabled') ? [null, null] : []))
            ->profile(EditProfile::class, isSimple: false)
            // One-click language switch in the user menu (same users.locale the Profile page edits).
            ->userMenuItems([
                ...collect(config('qalam.locales'))->map(fn (array $locale, string $code) => Action::make('locale-'.$code)
                    ->label($locale['name'])
                    ->icon('heroicon-o-language')
                    ->visible(fn () => app()->getLocale() !== $code)
                    ->action(function () use ($code) {
                        auth()->user()?->forceFill(['locale' => $code])->save();

                        return redirect(url()->previous());
                    }))->all(),
                Action::make('account-security')
                    ->label(fn () => __('security.page.title'))
                    ->icon('heroicon-o-finger-print')
                    ->url(fn () => \App\Filament\Pages\AccountSecurity::getUrl()),
                'logout' => fn (Action $action) => $action->color('danger'),
            ])
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
                \App\Filament\Auth\PasskeyAuthentication::make(),
            ], isRequired: fn () => RequireMultiFactorAuthentication::required())
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireMultiFactorAuthentication::class)
            ->brandName(fn () => app(Settings::class)->get('general.site_title', 'Qalam'))
            ->brandLogo(fn () => view('admin.brand'))
            ->brandLogoHeight('34px')
            ->favicon(asset('brand/favicon.svg'))
            ->when(self::adminThemeBuilt(), fn (Panel $panel) => $panel->viteTheme('resources/css/filament/admin/theme.css', 'qalam-admin'))
            ->font('IBM Plex Sans Arabic', provider: LocalFontProvider::class)
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->colors([
                'primary' => Color::hex('#0a8a9c'),
                'success' => Color::hex('#15803d'),
                'warning' => Color::hex('#b45309'),
                'danger' => Color::hex('#dc2626'),
            ])
            ->sidebarWidth('212px')
            ->maxContentWidth(Width::SevenExtraLarge)
            ->globalSearchKeyBindings(['/'])
            ->globalSearchFieldKeyBindingSuffix()
            ->navigationGroups([
                NavigationGroup::make(fn () => __('admin.nav.content'))->collapsible(),
                NavigationGroup::make(fn () => __('admin.nav.sales'))->collapsible(),
                NavigationGroup::make(fn () => __('admin.nav.bookings'))->collapsible(),
                NavigationGroup::make(fn () => __('admin.nav.memberships'))->collapsible(),
                NavigationGroup::make(fn () => __('admin.nav.site'))->collapsible(),
                NavigationGroup::make(fn () => __('admin.nav.appearance'))->collapsible(),
                NavigationGroup::make(fn () => __('admin.nav.system'))->collapsible(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            ->pages([
                Dashboard::class,
                ...$plugins->adminPages(),
            ])
            ->resources($plugins->adminResources())
            ->widgets([
                \App\Filament\Widgets\WelcomeHero::class,
                \App\Filament\Widgets\FirstSteps::class,
                \App\Filament\Widgets\StatsOverview::class,
                \App\Filament\Widgets\RecentContent::class,
                \App\Filament\Widgets\QuickLinks::class,
                \App\Filament\Widgets\RecentActivity::class,
            ])
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('admin.sidebar-footer'))
            ->renderHook(PanelsRenderHook::PAGE_END, fn () => '<div wire:poll.60s="autosaveDraft" hidden></div>', scopes: [\App\Filament\Resources\Posts\Pages\EditPost::class, \App\Filament\Resources\Pages\Pages\EditPage::class])
            ->renderHook(PanelsRenderHook::BODY_END, fn () => auth()->user()?->can('updates.manage') ? view('filament.update-overlay') : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => \App\Plugins\HookDebugToolbar::render())
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('admin.topbar-actions'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => config('qalam.demo.enabled') ? view('admin.demo-login') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => config('qalam.demo.enabled') ? '' : view('admin.passkeys.login-button'))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => auth()->user()?->isDemoAccount() ? view('admin.demo-banner') : '')
            ->renderHook(PanelsRenderHook::TOPBAR_END, fn () => view('admin.maintenance-badge'))
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('admin.credit-footer'))
            ->renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, fn (array $scopes) => AdminHubs::render($scopes))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => auth()->user()?->can('plugins.manage')
                ? view('admin.plugin-failures', ['failed' => app(PluginManager::class)->failed(), 'degraded' => app(PluginManager::class)->degraded()])
                : '')
            ->renderHook(PanelsRenderHook::CONTENT_START, function () {
                $user = auth()->user();

                if (! $user?->can('plugins.manage') && ! $user?->can('themes.manage')) {
                    return '';
                }

                $catalog = app(\App\Marketplace\MarketCatalog::class);
                $items = $catalog->withdrawnInstalled();
                $advisories = array_values(array_filter($catalog->advisoriesInstalled(), fn (array $a) => $a['severity'] !== 'low'));

                return ($advisories === [] ? '' : view('admin.market-advisories', ['items' => $advisories])->render())
                    .($items === [] ? '' : view('admin.market-withdrawn', ['items' => $items])->render());
            })
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => auth()->user()?->can('updates.manage') && \App\Updater\UpdateService::hasPendingUpdate() && ! request()->routeIs('filament.admin.pages.updates')
                ? view('admin.update-pending')
                : '')
            ->renderHook(PanelsRenderHook::CONTENT_START, function () {
                if (request()->routeIs('filament.admin.pages.updates')) {
                    return '';
                }

                $notice = app(\App\Updater\UpdateNotice::class)->banner(auth()->user());

                return $notice === null ? '' : view('admin.update-available', $notice);
            })
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => auth()->user()?->can('updates.manage') && \App\Updater\UpdateService::pendingMigrations() > 0
                ? view('admin.pending-migrations')
                : '')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                SetAdminLocale::class,
                \App\Http\Middleware\PublishDuePosts::class, // terminate(): scheduled posts without cron
            ], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
                \App\Http\Middleware\BlockDemoPages::class,
            ], isPersistent: true);
    }

    /** True once `npm run build` has written the admin theme, or while the Vite dev server runs; until then the panel keeps Filament's own look instead of failing. */
    public static function adminThemeBuilt(): bool
    {
        return is_file(public_path('qalam-admin/manifest.json')) || is_file(public_path('hot'));
    }
}
