<?php

use App\Core\Ai\Connection;
use App\Core\Maintenance\MaintenanceMode as Maintenance;
use App\Core\Settings\Settings;
use App\Filament\Pages\MaintenanceTools\MaintenanceMode;
use App\Filament\Pages\Plugins\PluginSettings;
use App\Filament\Pages\SiteFeatures;
use App\Filament\Pages\SiteSettings;
use App\Filament\Support\AdminHubs;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\PluginFixture;

beforeEach(function () {
    Http::fake();
    $this->actingAs(User::factory()->role('admin')->create());
});

it('shows one Extensions item in the menu, with plugins, the marketplace and the market connection as its tabs', function () {
    expect($this->adminNavLabels())->toContain(__('admin.hubs.extensions'))
        ->not->toContain(__('plugins.title'))
        ->not->toContain(__('market.connect.title'))
        ->not->toContain(__('market.title'));

    foreach (['/admin/plugins', '/admin/plugins/market-connection', '/admin/marketplace'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/plugins/market-connection')
            ->assertSee('/admin/marketplace');
    }
});

it('keeps the plugin settings address and shows it under Extensions unless the plugin has its own menu item', function () {
    expect(app(PluginManager::class)->activate('hello-qalam'))->toBe([]);

    $this->get('/admin/plugins/settings?plugin=hello-qalam')->assertOk()->assertSee('qa-hub-tabs')->assertSee('/admin/plugins/market-connection');
    $this->get('/admin/plugins/settings?plugin=not-installed')->assertNotFound();

    expect(app(AdminHubs::class)->hubForScopes([AdminHubs::SETTINGS_SCOPE.'hello-qalam']))->toBe(AdminHubs::EXTENSIONS);
});

it('gives the hubs their own registered menu groups and no sort collisions', function () {
    $hubs = app(AdminHubs::class)->all();

    expect(array_keys($hubs))->toContain(AdminHubs::EXTENSIONS)
        ->and(collect($hubs)->pluck('sort')->duplicates()->all())->toBe([]);
});

it('shows the AI settings tab when a plugin uses the site AI key or a key is already stored', function () {
    Livewire::test(SiteSettings::class)->assertDontSee(__('settings.tabs.ai'))->call('save')->assertHasNoFormErrors();

    Connection::save('sk-ant-kept');

    Livewire::test(SiteSettings::class)->assertSee(__('settings.tabs.ai'))
        ->fillForm(['ai_key' => 'sk-ant-rotated'])->call('save')->assertHasNoFormErrors();
    expect(Connection::key())->toBe('sk-ant-rotated');

    Connection::forget();
    Livewire::test(SiteSettings::class)->assertDontSee(__('settings.tabs.ai'));

    Hooks::filter('ai.in_use', fn () => true);

    Livewire::test(SiteSettings::class)->assertSee(__('settings.tabs.ai'));
});

it('leaves pages the demo guard blocks out of the hub tabs and points the hub item at one the user can open', function () {
    config(['qalam.demo.enabled' => true]);
    $admin = User::factory()->role('admin')->create(['email' => config('qalam.demo.admin_email')]);
    expect($admin->isDemoAdmin())->toBeTrue();

    Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + [
        'mixed' => ['label' => 'Mixed hub', 'group' => __('admin.nav.system'), 'sort' => 1, 'items' => [
            ['page' => App\Filament\Resources\Roles\RoleResource::class],
            ['page' => SiteFeatures::class],
        ]],
        'denied' => ['label' => 'Denied hub', 'group' => __('admin.nav.system'), 'sort' => 2, 'items' => [
            ['page' => App\Filament\Resources\Roles\RoleResource::class],
        ]],
    ]);
    AdminHubs::flush();
    $hubs = app(AdminHubs::class);

    $this->actingAs($admin);
    expect(array_column($hubs->tabs('mixed'), 'url'))->toBe([SiteFeatures::getUrl()])
        ->and($hubs->tabs('denied'))->toBe([]);

    $this->actingAs(User::factory()->role('admin')->create());
    expect($hubs->tabs('denied'))->toHaveCount(1)
        ->and(array_column($hubs->tabs('mixed'), 'url'))->toContain(SiteFeatures::getUrl())->toHaveCount(2);
});

it('builds the hub list once per request and again after a plugin is switched on or off', function () {
    $calls = 0;
    Hooks::filter('admin.hubs', function (array $hubs) use (&$calls) {
        $calls++;

        return $hubs;
    });
    AdminHubs::flush();
    $hubs = app(AdminHubs::class);

    $hubs->all();
    $hubs->hubOfPage(SiteFeatures::class);
    app(AdminHubs::class)->tabs(AdminHubs::EXTENSIONS);
    expect($calls)->toBe(1);

    expect(app(PluginManager::class)->activate('hello-qalam'))->toBe([]);
    $hubs->all();
    expect($calls)->toBe(2);

    app(PluginManager::class)->deactivate('hello-qalam');
    $hubs->all();
    expect($calls)->toBe(3);

    $this->get('/admin')->assertOk();
    $before = $calls;
    $hubs->all();
    expect($calls)->toBeGreaterThanOrEqual($before);
});

it('keeps the maintenance page texts while maintenance mode is off and says they apply once it is on', function () {
    $settings = app(Settings::class);
    $settings->setMany(['maintenance.mode' => 'off', 'maintenance.contact' => 'kept@example.com', 'maintenance.allowed_ips' => '203.0.113.5']);

    Livewire::test(MaintenanceMode::class)
        ->assertSee(__('maintenance.off_notice'))
        ->assertSet('data.contact', 'kept@example.com')
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Maintenance::class)->get('contact'))->toBe('kept@example.com')
        ->and(app(Maintenance::class)->get('allowed_ips'))->toBe('203.0.113.5');

    $settings->set('maintenance.mode', 'maintenance');

    Livewire::test(MaintenanceMode::class)->assertDontSee(__('maintenance.off_notice'))->assertSet('data.contact', 'kept@example.com');
});

it('shows built-in features as paused, not on, while safe mode is on', function () {
    expect(app(PluginManager::class)->activate('qalam-cache'))->toBe([]);

    Livewire::test(SiteFeatures::class)->assertSee(__('admin.features.on'))->assertDontSee(__('admin.features.paused'));

    config(['qalam.safe_mode' => true]);

    Livewire::test(SiteFeatures::class)
        ->assertSee(__('admin.features.paused'))
        ->assertSee(__('plugins.safe_mode_on'))
        ->assertDontSee('>'.__('admin.features.on').'<', false);
});

it('groups plugin settings under the section headings of settings.json and saves them all', function () {
    $slug = PluginFixture::make('', [], [
        'settings.json' => json_encode([
            'sections' => ['sending' => ['label' => ['ar' => 'قسم الإرسال', 'en' => 'Sending section']]],
            'fields' => [
                ['key' => 'title', 'type' => 'text', 'label' => 'Loose field'],
                ['key' => 'tracking', 'type' => 'toggle', 'section' => 'sending', 'label' => 'Tracking', 'default' => true],
                ['key' => 'legacy', 'type' => 'boolean', 'section' => 'missing', 'label' => 'Old type'],
            ],
        ]),
    ]);
    $plugins = app(PluginManager::class);
    $plugins->refresh();
    $plugins->activate($slug);

    try {
        Livewire::withQueryParams(['plugin' => $slug])->test(PluginSettings::class)
            ->assertSee('قسم الإرسال')
            ->assertSee('Loose field')
            ->assertFormFieldExists('tracking', fn ($field) => $field instanceof Toggle)
            ->assertFormFieldExists('legacy', fn ($field) => ! $field instanceof Toggle)
            ->fillForm(['title' => 'Kept', 'tracking' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(app(Settings::class)->get('plugin.'.$slug))->toMatchArray(['title' => 'Kept', 'tracking' => false]);
    } finally {
        PluginFixture::cleanup();
    }
});

it('says a feature is off with a link to its settings, through one shared notice', function () {
    $html = AdminHubs::render([AdminSimplifyOffPage::class]);

    expect($html)->toContain('qa-feature-off')
        ->toContain('https://example.com/turn-it-on')
        ->toContain('Sample feature')
        ->and(AdminHubs::render([AdminSimplifyOnPage::class]))->toBe('')
        ->and(AdminSimplifyOffPage::shouldRegisterNavigation())->toBeFalse()
        ->and(AdminSimplifyOnPage::shouldRegisterNavigation())->toBeTrue();
});

class AdminSimplifyOffPage extends \Filament\Pages\Page
{
    use \App\Filament\Concerns\HasFeatureToggle;

    public static function getNavigationLabel(): string
    {
        return 'Sample feature';
    }

    public static function featureIsOn(): bool
    {
        return false;
    }

    public static function featureSettingsUrl(): ?string
    {
        return 'https://example.com/turn-it-on';
    }
}

class AdminSimplifyOnPage extends AdminSimplifyOffPage
{
    public static function featureIsOn(): bool
    {
        return true;
    }
}

it('skips a hub tab whose page is not registered with the panel instead of failing', function () {
    Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + [
        'half' => ['label' => 'Half hub', 'group' => __('admin.nav.system'), 'sort' => 3, 'items' => [
            ['page' => AdminSimplifyOnPage::class],
            ['page' => SiteFeatures::class],
        ]],
        'unbooted' => ['label' => 'Unbooted hub', 'group' => __('admin.nav.system'), 'sort' => 4, 'items' => [
            ['page' => AdminSimplifyOnPage::class],
        ]],
    ]);
    AdminHubs::flush();
    $hubs = app(AdminHubs::class);

    expect(array_column($hubs->tabs('half'), 'url'))->toBe([SiteFeatures::getUrl()])
        ->and($hubs->tabs('unbooted'))->toBe([])
        ->and($hubs->navigationItems(AdminSimplifyOnPage::class))->toBe([]);

    $this->get(SiteFeatures::getUrl())->assertOk();
    expect($this->adminNavLabels())->not->toContain('Unbooted hub');
});

it('loads every core and plugin language file in both languages', function () {
    $files = array_merge(
        glob(base_path('lang/*/*.php')) ?: [],
        glob(base_path('plugins/*/lang/*/*.php')) ?: [],
    );

    expect(count($files))->toBeGreaterThan(40);

    foreach ($files as $file) {
        expect(require $file)->toBeArray($file);
    }
});
