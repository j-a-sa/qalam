<?php

use App\Core\Settings\Settings;
use App\Core\System\InstallId;
use App\Filament\Pages\Plugins\MarketConnection;
use App\Filament\Pages\Updates;
use App\Marketplace\SiteConnection;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('creates one install id on first use and keeps it', function () {
    $id = app(InstallId::class)->get();

    expect($id)->toMatch('/^[0-9A-Z]{26}$/')
        ->and(app(InstallId::class)->get())->toBe($id)
        ->and(app(Settings::class)->get('site.install_id'))->toBe($id);
});

it('opens the admin and the public site with no call to any server', function (string $url) {
    config(['app.url' => $url]);
    Http::fake();
    $this->actingAs(User::factory()->role('admin')->create());

    foreach (['/admin', '/admin/posts/create', '/admin/media', '/admin/plugins', '/admin/appearance/themes', '/admin/settings', '/admin/users', '/admin/plugins/market-connection'] as $page) {
        $this->get($page)->assertOk();
    }

    $this->get('/')->assertOk()->assertSee('data-qalam-credit=', false);

    Http::assertNothingSent();
})->with(['public domain' => ['https://example.com'], 'localhost' => ['http://localhost'], 'local test domain' => ['http://qalam.test']]);

it('keeps the admin working and shows a friendly message when Qalam Market cannot be reached', function () {
    config(['qalam.market_api' => 'https://api.market.test/api/v1']);
    Http::fake(['*' => Http::failedConnection()]);
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get('/admin')->assertOk();
    $this->get('/admin/updates')->assertOk()->assertSee(config('qalam.version'));
    $this->get('/admin/marketplace')->assertOk();
    $this->get('/admin/plugins')->assertOk();

    Livewire::test(Updates::class)
        ->call('checkNow')
        ->assertNotified(__('updates.errors.unreachable'));

    Livewire::test(MarketConnection::class)
        ->call('connect')
        ->assertNotified(__('market.connect.errors.unreachable'));

    expect(app(SiteConnection::class)->pending())->toBeNull()
        ->and(app(SiteConnection::class)->connected())->toBeFalse();

    $this->get('/')->assertOk();
});

it('connects the site to Qalam Market, keeps the token encrypted and disconnects', function () {
    config(['qalam.market_api' => 'https://api.market.test/api/v1', 'app.url' => 'https://www.shop.sa']);
    $token = str_repeat('ab', 32);
    Http::fake([
        'api.market.test/api/v1/sites/connect' => Http::response(['code' => 'CODE123456', 'secret' => 'claim-secret', 'approve_url' => 'https://market.test/account/sites/approve/CODE123456', 'expires_in' => 900]),
        'api.market.test/api/v1/sites/connect/CODE123456/claim' => Http::sequence()
            ->push(['status' => 'pending'])
            ->push(['status' => 'connected', 'token' => $token, 'account' => 'متجر الورد']),
        'api.market.test/api/v1/sites/disconnect' => Http::response(['ok' => true]),
    ]);
    app()->setLocale('ar');
    $this->actingAs(User::factory()->role('admin')->create());

    $page = Livewire::test(MarketConnection::class)
        ->assertSee(__('market.connect.optional'))
        ->assertSee(__('market.connect.purpose'))
        ->assertSee(__('market.connect.status_none'))
        ->call('connect')
        ->assertNotified(__('market.connect.started'))
        ->assertSee('https://market.test/account/sites/approve/CODE123456')
        ->assertSeeHtml('target="_blank"')
        ->assertDontSee('claim-secret');

    $pending = app(Settings::class)->get('market.pending_connection');

    expect($pending['code'])->not->toBe('CODE123456')
        ->and(Crypt::decryptString($pending['code']))->toBe('CODE123456')
        ->and($pending['secret'])->not->toContain('claim-secret')
        ->and(Crypt::decryptString($pending['secret']))->toBe('claim-secret');

    $page->call('check')
        ->assertNotified(__('market.connect.still_pending'))
        ->assertSee(__('market.connect.check'))
        ->call('check')
        ->assertNotified(__('market.connect.connected'))
        ->assertSee(__('market.connect.status_connected'))
        ->assertSee('متجر الورد')
        ->assertDontSee($token);

    $stored = DB::table('settings')->where('group', 'market')->where('key', 'site_token')->value('value');

    expect($stored)->not->toContain($token)
        ->and(Crypt::decryptString(app(Settings::class)->get('market.site_token')))->toBe($token)
        ->and(app(Settings::class)->get('market.connection.account'))->toBe('متجر الورد')
        ->and(app(Settings::class)->get('market.connection.connected_at'))->not->toBeNull()
        ->and(app(Settings::class)->get('market.pending_connection'))->toBeNull();

    Http::assertSent(fn ($request) => $request->url() === 'https://api.market.test/api/v1/sites/connect'
        && $request->method() === 'POST'
        && array_keys($request->data()) === ['site', 'domain', 'version']
        && $request['site'] === app(InstallId::class)->hash()
        && $request['domain'] === 'shop.sa'
        && $request['version'] === config('qalam.version'));
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sites/connect/CODE123456/claim') && $request->data() === ['secret' => 'claim-secret']);

    $page->call('disconnect')
        ->assertNotified(__('market.connect.disconnected'))
        ->assertSee(__('market.connect.status_none'));

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sites/disconnect') && $request->header('Authorization') === ['Bearer '.$token]);

    expect(app(Settings::class)->get('market.site_token'))->toBeNull()
        ->and(app(Settings::class)->get('market.connection'))->toBeNull();
});

it('drops an expired connection request and refuses an approval link on a foreign host', function () {
    config(['qalam.market_api' => 'https://api.market.test/api/v1']);
    Http::fake([
        'api.market.test/api/v1/sites/connect' => Http::sequence()
            ->push(['code' => 'CODE123456', 'secret' => 'claim-secret', 'approve_url' => 'https://market.test/approve/CODE123456', 'expires_in' => 900])
            ->push(['code' => 'CODE999999', 'secret' => 'claim-secret', 'approve_url' => 'https://evil.example/approve/CODE999999', 'expires_in' => 900]),
        'api.market.test/api/v1/sites/connect/CODE123456/claim' => Http::response(['error' => 'expired'], 410),
    ]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(MarketConnection::class)
        ->call('connect')
        ->call('check')
        ->assertNotified(__('market.connect.errors.expired'))
        ->call('connect')
        ->assertNotified(__('market.connect.errors.invalid_response'));

    expect(app(Settings::class)->get('market.pending_connection'))->toBeNull()
        ->and(app(SiteConnection::class)->connected())->toBeFalse();
});

it('keeps the market connection page from the demo and from people who cannot manage plugins', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    expect(MarketConnection::canAccess())->toBeTrue();

    config(['qalam.demo.enabled' => true]);
    expect(MarketConnection::canAccess())->toBeFalse();
    $this->get('/admin/plugins/market-connection')->assertForbidden();
    config(['qalam.demo.enabled' => false]);

    $this->actingAs(User::factory()->role('editor')->create());
    expect(MarketConnection::canAccess())->toBeFalse();
});

it('has no licensing code, config or strings left', function () {
    $needles = ['App\\Licensing', 'LicensedExtensions', 'LicenseManager', 'LicenseGate', 'ItemKeys', 'SiteRegistrar', 'Branding\WhiteLabel', 'license_state', 'license.manage', 'license_server', 'market_server', 'dev_token', 'ioncube', 'X-Qalam-Item-Key', 'qalam-registration'];
    $found = [];

    foreach (['app', 'config', 'routes', 'resources', 'bootstrap/providers.php', 'lang', '.htaccess'] as $path) {
        $files = is_dir(base_path($path)) ? File::allFiles(base_path($path)) : [new SplFileInfo(base_path($path))];

        foreach ($files as $file) {
            $contents = (string) file_get_contents($file->getPathname());

            foreach ($needles as $needle) {
                if (stripos($contents, $needle) !== false) {
                    $found[] = $path.': '.$file->getFilename().' ('.$needle.')';
                }
            }
        }
    }

    $tokenReaders = collect(File::allFiles(app_path()))
        ->filter(fn ($file) => str_contains($file->getContents(), 'market.site_token'))
        ->map(fn ($file) => str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname()))
        ->sort()
        ->values()
        ->all();

    expect($found)->toBe([])
        ->and(is_dir(app_path('Licensing')))->toBeFalse()
        ->and(is_file(lang_path('ar/license.php')))->toBeFalse()
        ->and(is_file(lang_path('en/license.php')))->toBeFalse()
        ->and(config('qalam.market_api'))->toBe('https://api.qalamcms.com/api/v1')
        ->and(config('qalam.all_permissions'))->not->toContain('license.manage')
        ->and($tokenReaders)->toBe(['Core/Settings/Settings.php', 'Marketplace/SiteConnection.php']);
});

it('tells Docker sites with preloading on to restart the container after an update', function () {
    config(['qalam.market_api' => 'https://api.market.test/api/v1']);
    Http::fake(['*' => Http::failedConnection()]);
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    try {
        \App\Core\System\Container::fakePreload(true);
        $this->get('/admin/updates')->assertOk()->assertSee(__('updates.docker_preload.heading'));

        \App\Core\System\Container::fakePreload(false);
        $this->get('/admin/updates')->assertOk()->assertDontSee(__('updates.docker_preload.heading'));
    } finally {
        \App\Core\System\Container::fakePreload(null);
    }
});
