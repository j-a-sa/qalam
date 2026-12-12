<?php

use App\Filament\Pages\ManageThemes;
use App\Filament\Pages\Marketplace;
use App\Filament\Pages\Plugins\ManagePlugins;
use App\Marketplace\MarketCatalog;
use App\Marketplace\MarketInstaller;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\SafeMode;
use App\Releases\ReleaseVerifier;
use App\Themes\ThemeManager;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\PluginFixture;
use Tests\Support\ReleaseKeys;

beforeEach(function () {
    app(SafeMode::class)->clear();
    Cache::flush();
    config(['qalam.market_api' => 'https://market.test/api/v1']);
    $this->app->instance(ReleaseVerifier::class, new ReleaseVerifier(ReleaseKeys::publicKey()));
});

afterEach(function () {
    File::deleteDirectory(base_path('themes/market-theme'));
    File::deleteDirectory(public_path('themes/market-theme'));
    File::deleteDirectory(base_path('plugins/market-plugin'));
    PluginFixture::cleanup();
});

function marketTheme(string $version = '1.0.0'): string
{
    return PluginFixture::zip('', 'market-theme', [
        'market-theme/theme.json' => json_encode(['name' => 'Market Theme', 'slug' => 'market-theme', 'version' => $version, 'parent' => 'qalam-default']),
        'market-theme/templates/index.twig' => 'market theme index',
        'market-theme/assets/style.css' => 'body{color:#123}',
    ]);
}

function marketPlugin(string $version = '1.0.0'): string
{
    return PluginFixture::zip('', 'market-plugin', [
        'market-plugin/plugin.json' => json_encode(['name' => ['ar' => 'إضافة المتجر', 'en' => 'Market Plugin'], 'slug' => 'market-plugin', 'version' => $version, 'class' => 'MarketPlugin\\Plugin', 'namespace' => 'MarketPlugin\\']),
        'market-plugin/src/Plugin.php' => "<?php\n\nnamespace MarketPlugin;\n\nclass Plugin extends \\App\\Plugins\\Plugin {}\n",
    ]);
}

function marketEntry(string $slug, string $type, string $zip, string $version = '1.0.0', ?string $signature = null, array $overrides = []): array
{
    $sha = hash_file('sha256', $zip);

    return array_replace_recursive([
        'slug' => $slug,
        'type' => $type,
        'name' => ['ar' => 'عنصر '.$slug, 'en' => 'Item '.$slug],
        'summary' => ['ar' => 'وصف قصير', 'en' => 'Short summary'],
        'developer' => 'استوديو الريشة',
        'free' => true,
        'price' => 0,
        'downloads' => 12,
        'url' => 'https://market.qalamcms.com/items/'.$slug,
        'version' => [
            'number' => $version,
            'requires_qalam' => '>=0.1.0',
            'requires_php' => '>=8.3',
            'size' => filesize($zip),
            'sha256' => $sha,
            'signature' => $signature ?? ReleaseKeys::sign($sha),
            'download_url' => 'https://market.test/api/v1/market/download/'.$slug.'/'.$version,
        ],
    ], $overrides);
}

function fakeMarket(array $entries, array $zips, array $updates = []): void
{
    $routes = [
        'market.test/api/v1/market/updates' => Http::response(['updates' => $updates]),
    ];

    foreach ($entries as $entry) {
        $routes['market.test/api/v1/market/items/'.$entry['slug']] = Http::response($entry);
        $routes['market.test/api/v1/market/download/'.$entry['slug'].'/*'] = Http::response(file_get_contents($zips[$entry['slug']]), 200, ['Content-Type' => 'application/zip']);
    }

    $routes['market.test/api/v1/market/items*'] = Http::response(['data' => array_values($entries), 'meta' => ['page' => 1, 'last_page' => 1, 'total' => count($entries)]]);

    Http::swap(new HttpFactory(app('events')));
    Http::fake($routes);
}

it('installs a signed free theme from the marketplace and publishes its assets', function () {
    $zip = marketTheme();
    fakeMarket([marketEntry('market-theme', 'theme', $zip)], ['market-theme' => $zip]);

    $result = app(MarketInstaller::class)->install('market-theme', 'theme');

    expect($result['slug'])->toBe('market-theme')
        ->and(app(ThemeManager::class)->find('market-theme'))->not->toBeNull()
        ->and(is_file(public_path('themes/market-theme/style.css')))->toBeTrue()
        ->and(app(MarketInstaller::class)->installed()['theme']['market-theme'])->toBe('1.0.0');
});

it('installs from the marketplace on any site with no registration, account or key', function (string $url) {
    config(['app.url' => $url]);
    $zip = marketTheme();
    fakeMarket([marketEntry('market-theme', 'theme', $zip)], ['market-theme' => $zip]);

    expect(app(MarketInstaller::class)->install('market-theme', 'theme')['slug'])->toBe('market-theme')
        ->and(app(App\Core\Settings\Settings::class)->get('market.site_token'))->toBeNull();

    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request) => $request->hasHeader('X-Qalam-Item-Key')
        || $request->hasHeader('Authorization')
        || ! str_starts_with($request->url(), 'https://market.test/api/v1/market/')
        || str_contains($request->url().$request->body(), (string) parse_url($url, PHP_URL_HOST)));
})->with(['public domain' => ['https://example.com'], 'localhost' => ['http://localhost']]);

it('installs and upgrades a plugin, keeping it active after the update', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');

    $plugins = app(PluginManager::class);
    expect($plugins->activate('market-plugin'))->toBe([]);

    $newer = marketPlugin('1.1.0');
    fakeMarket([marketEntry('market-plugin', 'plugin', $newer, '1.1.0')], ['market-plugin' => $newer]);
    $result = app(MarketInstaller::class)->install('market-plugin', 'plugin');

    expect($result['upgrade'])->toBeTrue()
        ->and(app(PluginManager::class)->manifest('market-plugin')->version())->toBe('1.1.0')
        ->and(app(PluginManager::class)->isActive('market-plugin'))->toBeTrue();
});

it('refuses packages with a bad signature, a changed file or a foreign download host', function (array $overrides, bool $tamper) {
    $zip = marketTheme();
    $entry = marketEntry('market-theme', 'theme', $zip, overrides: $overrides);

    if ($tamper) {
        $other = marketTheme('1.0.1');
        fakeMarket([$entry], ['market-theme' => $other]);
    } else {
        fakeMarket([$entry], ['market-theme' => $zip]);
    }

    expect(fn () => app(MarketInstaller::class)->install('market-theme', 'theme'))->toThrow(RuntimeException::class)
        ->and(is_dir(base_path('themes/market-theme')))->toBeFalse()
        ->and(File::glob(storage_path('app/qalam/tmp/market-*.zip')))->toBe([]);
})->with([
    'bad signature' => [['version' => ['signature' => base64_encode(str_repeat('x', 64))]], false],
    'file swapped in transit' => [[], true],
    'foreign host' => [['version' => ['download_url' => 'https://evil.test/x.zip']], false],
]);

it('refuses paid items, type mismatches and incompatible requirements', function (array $overrides, string $type) {
    $zip = marketTheme();
    fakeMarket([marketEntry('market-theme', 'theme', $zip, overrides: $overrides)], ['market-theme' => $zip]);

    expect(fn () => app(MarketInstaller::class)->install('market-theme', $type))->toThrow(RuntimeException::class)
        ->and(is_dir(base_path('themes/market-theme')))->toBeFalse();
})->with([
    'paid' => [['free' => false], 'theme'],
    'type mismatch' => [[], 'plugin'],
    'needs newer qalam' => [['version' => ['requires_qalam' => '>=99.0.0']], 'theme'],
    'needs newer php' => [['version' => ['requires_php' => '>=99.0']], 'theme'],
]);

it('lists catalog items with install, update and installed states', function () {
    $zip = marketPlugin();
    $entries = [
        marketEntry('market-plugin', 'plugin', $zip),
        marketEntry('hello-qalam', 'plugin', $zip, '1.0.0'),
        marketEntry('fresh-plugin', 'plugin', $zip, '2.0.0'),
    ];
    fakeMarket($entries, ['market-plugin' => $zip, 'hello-qalam' => $zip, 'fresh-plugin' => $zip], [marketEntry('hello-qalam', 'plugin', $zip, '1.5.0')]);

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)
        ->assertOk()
        ->assertSee('عنصر fresh-plugin')
        ->assertSee('استوديو الريشة')
        ->assertSee(__('market.installed'))
        ->assertSee(__('market.updates_available', ['count' => 1]))
        ->call('install', 'market-plugin', 'plugin')
        ->assertNotified();

    expect(is_dir(base_path('plugins/market-plugin')))->toBeTrue();
});

it('updates all installed items with one click', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');

    $newer = marketPlugin('1.1.0');
    fakeMarket([marketEntry('market-plugin', 'plugin', $newer, '1.1.0')], ['market-plugin' => $newer], [marketEntry('market-plugin', 'plugin', $newer, '1.1.0')]);
    Cache::flush();

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)
        ->assertSee(__('market.update_all'))
        ->set('selectedUpdates', ['plugin:market-plugin'])
        ->assertSee(__('market.update_selected', ['count' => 1]))
        ->call('updateAll')
        ->assertNotified(__('market.updated_count', ['count' => 1]))
        ->assertSet('selectedUpdates', []);

    expect(app(PluginManager::class)->manifest('market-plugin')->version())->toBe('1.1.0');
});

it('shows a friendly message when the marketplace is unreachable', function () {
    Http::fake(['*' => Http::failedConnection()]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)->assertOk()->assertSee(__('market.errors.unreachable'));
});

it('keeps editors out of the marketplace', function () {
    $this->actingAs(User::factory()->role('editor')->create())->get('/admin/marketplace')->assertForbidden();
});

it('opens the marketplace for administrators', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);

    $this->actingAs(User::factory()->role('admin')->create())->get('/admin/marketplace')->assertOk()->assertSee('عنصر market-plugin');
});

function countingMarket(array &$calls, callable $updates, array $items = []): void
{
    Http::swap(new HttpFactory(app('events')));
    Http::fake(function ($request) use (&$calls, $updates, $items) {
        if (str_contains($request->url(), '/updates')) {
            $calls[] = 'updates';

            return $updates();
        }

        $calls[] = 'items';

        return Http::response(['data' => $items, 'meta' => ['page' => 1, 'last_page' => 1, 'total' => count($items)]]);
    });
}

function helloUpdate(string $version, array $changes = []): array
{
    $entry = marketEntry('hello-qalam', 'plugin', marketPlugin(), $version, overrides: [
        'version' => ['changelog' => 'تحسينات '.$version.'. Improvements '.$version.'.'],
    ]);

    return $changes === [] ? $entry : $entry + ['changes' => $changes];
}

it('refetches updates once the cache is older than the TTL, without cache:clear', function () {
    $calls = [];
    $version = '1.1.0';
    countingMarket($calls, function () use (&$version) {
        return Http::response(['updates' => [helloUpdate($version)]]);
    });
    $catalog = app(MarketCatalog::class);

    expect($catalog->installedStatus()['plugin:hello-qalam']['latest'])->toBe('1.1.0');

    $version = '1.2.0';
    $this->travel(MarketCatalog::TTL_MINUTES - 1)->minutes();
    expect($catalog->installedStatus()['plugin:hello-qalam']['latest'])->toBe('1.1.0')->and($calls)->toHaveCount(1);

    $this->travel(2)->minutes();
    expect($catalog->installedStatus()['plugin:hello-qalam']['latest'])->toBe('1.2.0')->and($calls)->toHaveCount(2);
});

it('keeps the last catalog when the market is unreachable and backs off before retrying', function () {
    $calls = [];
    $down = false;
    countingMarket($calls, function () use (&$down) {
        return $down ? Http::response('down', 503) : Http::response(['updates' => [helloUpdate('1.1.0')]]);
    });
    $catalog = app(MarketCatalog::class);
    $catalog->updates();

    $down = true;
    $this->travel(MarketCatalog::TTL_MINUTES + 1)->minutes();
    $result = $catalog->updates();

    expect($result['updates'][0]['version']['number'])->toBe('1.1.0')
        ->and($result['stale'])->toBeTrue()
        ->and($result['error'])->toBe('server_unavailable')
        ->and($catalog->updates()['updates'])->toHaveCount(1)
        ->and($calls)->toHaveCount(2);

    $down = false;
    $this->travel(3)->minutes();
    expect($catalog->updates())->stale->toBeFalse()->error->toBeNull()
        ->and($calls)->toHaveCount(3);
});

it('refreshes the marketplace from the header action', function () {
    $calls = [];
    $version = '1.1.0';
    countingMarket($calls, function () use (&$version) {
        return Http::response(['updates' => [helloUpdate($version)]]);
    }, [marketEntry('fresh-plugin', 'plugin', marketPlugin())]);
    $this->actingAs(User::factory()->role('admin')->create());

    $installed = json_decode((string) file_get_contents(base_path('plugins/hello-qalam/plugin.json')), true)['version'];
    $page = Livewire::test(Marketplace::class)->assertSee($installed.' → 1.1.0');

    $version = '1.2.0';
    $page->callAction('refreshMarket')->assertNotified(__('market.refreshed'))->assertSee($installed.' → 1.2.0');
});

it('shows update badges and the changelog in the admin language on the plugins page', function (string $locale, string $text, string $other) {
    app()->setLocale($locale);
    $calls = [];
    countingMarket($calls, fn () => Http::response(['updates' => [helloUpdate('1.2.0', [
        ['version' => '1.2.0', 'changelog' => 'الإصدار الثاني. Second release.', 'date' => '2026-11-26'],
        ['version' => '1.1.0', 'changelog' => ['ar' => 'الإصدار الأول', 'en' => 'First release'], 'date' => '2026-11-20'],
        ['version' => '1.0.0', 'changelog' => 'سجلٌ-مهمل. Ignored-entry.', 'date' => '2026-11-01'],
    ])]]));
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManagePlugins::class)
        ->assertDontSee(__('market.update_available', ['version' => '1.2.0']))
        ->call('loadMarket')
        ->assertSet('marketLoaded', true)
        ->assertSee(__('market.update_available', ['version' => '1.2.0']))
        ->assertSee(__('market.whats_new'))
        ->assertSee($text)
        ->assertSee($locale === 'ar' ? 'الإصدار الأول' : 'First release')
        ->assertDontSee($other)
        ->assertDontSee($locale === 'ar' ? 'سجلٌ-مهمل' : 'Ignored-entry');
})->with([
    'arabic' => ['ar', 'الإصدار الثاني.', 'Second release.'],
    'english' => ['en', 'Second release.', 'الإصدار الثاني'],
]);

it('shows update badges on the themes page', function () {
    $calls = [];
    countingMarket($calls, fn () => Http::response(['updates' => [marketEntry('qalam-default', 'theme', marketTheme(), '9.0.0', overrides: ['version' => ['changelog' => 'قالب أجمل. Nicer theme.']])]]));
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManageThemes::class)
        ->call('loadMarket')
        ->assertSee(__('market.update_available', ['version' => '9.0.0']))
        ->assertSee('قالب أجمل.');
});

it('hides retired items from sites without them and refuses to install them', function () {
    $zip = marketPlugin();
    $notice = ['ar' => 'دُمجت في نواة قلم 0.2.7.', 'en' => 'Merged into Qalam core 0.2.7.'];
    $retired = marketEntry('market-plugin', 'plugin', $zip, overrides: ['deprecated' => true, 'deprecation' => ['notice' => $notice, 'core_version' => '0.2.7', 'replaced_by' => null]]);
    fakeMarket([$retired], ['market-plugin' => $zip]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)
        ->assertDontSee('دُمجت في نواة قلم 0.2.7.')
        ->assertDontSee("install('market-plugin', 'plugin')", false)
        ->call('install', 'market-plugin', 'plugin')
        ->assertNotified();

    expect(is_dir(base_path('plugins/market-plugin')))->toBeFalse()
        ->and(fn () => app(MarketInstaller::class)->install('market-plugin', 'plugin'))->toThrow(RuntimeException::class, 'دُمجت في نواة قلم 0.2.7.');
});

it('shows a retired item with its notice to the sites that still have it', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');

    $notice = ['ar' => 'دُمجت في نواة قلم 0.2.7.', 'en' => 'Merged into Qalam core 0.2.7.'];
    Http::swap(new HttpFactory(app('events')));
    \Illuminate\Support\Facades\Cache::flush();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip, overrides: ['deprecated' => true, 'deprecation' => ['notice' => $notice, 'core_version' => '0.2.7', 'replaced_by' => null]])], ['market-plugin' => $zip]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)
        ->assertSee('دُمجت في نواة قلم 0.2.7.')
        ->assertSee(__('market.deprecated'));
});

it('warns admins about an installed version the market withdrew', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');

    Http::swap(new HttpFactory(app('events')));
    Http::fake(['market.test/api/v1/market/updates' => Http::response(['updates' => [], 'deprecated' => [], 'withdrawn' => [
        ['slug' => 'market-plugin', 'version' => '1.0.0', 'reason' => 'withdrawn'],
        ['slug' => 'market-plugin', 'version' => '0.9.0', 'reason' => 'withdrawn'],
        ['slug' => 'not-installed', 'version' => '1.0.0', 'reason' => 'suspended'],
        'junk',
    ]])]);
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    expect(app(MarketCatalog::class)->withdrawnInstalled())->toBe([]);

    Livewire::test(ManagePlugins::class)
        ->call('loadMarket')
        ->assertSee(__('market.withdrawn'))
        ->assertSee(__('market.withdrawn_help'));

    expect(app(MarketCatalog::class)->withdrawnInstalled())->toBe([['type' => 'plugin', 'slug' => 'market-plugin', 'reason' => 'withdrawn']]);

    $this->get('/admin')->assertSee(__('market.withdrawn_banner'));
});

it('sends an anonymous report about an installed plugin from any site and explains refusals', function (string $url) {
    config(['app.url' => $url]);
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');

    $sent = [];
    Http::swap(new HttpFactory(app('events')));
    Http::fake([
        'market.test/api/v1/market/updates' => Http::response(['updates' => []]),
        'market.test/api/v1/market/reports' => Http::sequence()
            ->push(['ok' => true], 201)
            ->push(['error' => 'already_reported'], 429),
    ]);
    Http::globalRequestMiddleware(function ($request) use (&$sent) {
        if (str_ends_with((string) $request->getUri(), '/reports')) {
            $sent[] = json_decode((string) $request->getBody(), true);
        }

        return $request;
    });
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManagePlugins::class)
        ->callAction(\Filament\Actions\Testing\TestAction::make('report')->arguments(['slug' => 'market-plugin']), ['reason' => 'broken', 'details' => 'The settings page is blank after the update.', 'technical' => true])
        ->assertHasNoFormErrors()
        ->assertNotified(__('market.report.sent'))
        ->callAction(\Filament\Actions\Testing\TestAction::make('report')->arguments(['slug' => 'market-plugin']), ['reason' => 'broken', 'details' => 'The settings page is blank after the update.', 'technical' => false])
        ->assertNotified(__('market.report.failed'));

    $installId = app(App\Core\System\InstallId::class)->get();

    expect($sent[0])->toMatchArray(['site' => hash('sha256', 'qalam-market|'.$installId), 'item' => 'market-plugin', 'version' => '1.0.0', 'reason' => 'broken'])
        ->and(array_keys($sent[0]))->toBe(['site', 'item', 'version', 'reason', 'details', 'technical'])
        ->and(json_encode($sent[0]))->not->toContain($installId)->not->toContain((string) parse_url($url, PHP_URL_HOST))
        ->and($sent[0]['technical']['qalam'])->toBe(config('qalam.version'))
        ->and($sent[1])->not->toHaveKey('technical');
})->with(['public domain' => ['https://example.com'], 'localhost' => ['http://localhost']]);

it('still updates a retired item that is already installed and flags it on the plugins page', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');

    $newer = marketPlugin('1.1.0');
    $retired = marketEntry('market-plugin', 'plugin', $newer, '1.1.0', overrides: ['deprecated' => true, 'deprecation' => ['notice' => ['ar' => 'دُمجت في النواة.', 'en' => 'Merged into core.'], 'core_version' => '0.2.7']]);
    fakeMarket([$retired], ['market-plugin' => $newer], [$retired]);
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManagePlugins::class)
        ->call('loadMarket')
        ->assertSee('Merged into core.')
        ->assertSee(__('market.update_available', ['version' => '1.1.0']))
        ->call('updateFromMarket', 'market-plugin')
        ->assertNotified();

    expect(app(PluginManager::class)->manifest('market-plugin')->version())->toBe('1.1.0');
});

it('shows security advisories for the installed version and emails admins once about severe ones', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');

    $advisory = fn (int $id, string $version, string $severity, ?string $fixed, string $title) => [
        'id' => $id, 'slug' => 'market-plugin', 'version' => $version, 'severity' => $severity,
        'title' => ['ar' => $title, 'en' => $title], 'details' => ['en' => 'Update the plugin.'],
        'fixed_in' => $fixed, 'published_at' => '2026-12-01T10:00:00+00:00', 'url' => 'https://market.test/items/market-plugin#advisory-'.$id,
    ];
    Http::swap(new HttpFactory(app('events')));
    Http::fake(['market.test/api/v1/market/updates' => Http::response(['updates' => [], 'deprecated' => [], 'withdrawn' => [], 'advisories' => [
        $advisory(7, '1.0.0', 'low', null, 'Minor information leak'),
        $advisory(8, '1.0.0', 'critical', '1.0.1', 'Upload flaw'),
        $advisory(9, '0.9.0', 'high', '1.0.0', 'Old version only'),
        $advisory(10, '1.0.0', 'high', '1.0.0', 'Already fixed'),
        ['id' => 'x', 'slug' => 'market-plugin', 'version' => '1.0.0', 'title' => ['en' => 'junk']],
        'junk',
    ]])]);
    app()->setLocale('en');
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(ManagePlugins::class)
        ->call('loadMarket')
        ->assertSee('Upload flaw')
        ->assertSee(__('market.advisory_fixed_in', ['version' => '1.0.1']))
        ->assertSee('Minor information leak')
        ->assertDontSee('Old version only')
        ->assertDontSee('Already fixed');

    expect(array_column(app(MarketCatalog::class)->advisoriesInstalled(), 'id'))->toBe([8, 7]);

    $this->get('/admin')->assertSee(__('market.advisory_banner'))->assertSee('Upload flaw')->assertDontSee('Minor information leak');

    \Illuminate\Support\Facades\Mail::fake();
    expect(app(\App\Marketplace\AdvisoryAlerts::class)->send())->toBe(1)
        ->and(app(\App\Marketplace\AdvisoryAlerts::class)->send())->toBe(0);
    \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\AdvisoryAlert::class, fn ($mail) => $mail->hasTo($admin->email) && array_column($mail->advisories, 'id') === [8]);
    \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\AdvisoryAlert::class, 1);
    expect((new \App\Mail\AdvisoryAlert(app(MarketCatalog::class)->advisoriesInstalled()))->render())->toContain('Upload flaw')->toContain('إضافة المتجر')->not->toContain('&amp;');
});

it('explains a plugin Qalam switched off and prefills the report with its error', function () {
    $zip = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $zip)], ['market-plugin' => $zip]);
    app(MarketInstaller::class)->install('market-plugin', 'plugin');
    \App\Plugins\PluginRecord::query()->updateOrCreate(['slug' => 'market-plugin'], ['version' => '1.0.0', 'status' => \App\Plugins\PluginRecord::FAILED, 'last_error' => 'Call to undefined function market_boom()', 'failed_at' => now()->subHour()]);
    app(PluginManager::class)->forgetRecords();

    $sent = [];
    Http::swap(new HttpFactory(app('events')));
    Http::fake([
        'market.test/api/v1/market/updates' => Http::response(['updates' => []]),
        'market.test/api/v1/market/reports' => Http::response(['ok' => true], 201),
    ]);
    Http::globalRequestMiddleware(function ($request) use (&$sent) {
        if (str_ends_with((string) $request->getUri(), '/reports')) {
            $sent[] = json_decode((string) $request->getBody(), true);
        }

        return $request;
    });
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get('/admin')->assertSee(__('plugins.failed_review'))->assertSee('Call to undefined function market_boom()');

    Livewire::test(ManagePlugins::class)
        ->assertSee(__('plugins.failed_title'))
        ->assertSee(__('plugins.failed_next'))
        ->assertSee(__('plugins.retry'))
        ->assertSee(__('market.report.action_failure'))
        ->mountAction(\Filament\Actions\Testing\TestAction::make('report')->arguments(['slug' => 'market-plugin', 'failure' => true]))
        ->assertSchemaStateSet(['reason' => 'broken'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified(__('market.report.sent'));

    expect($sent[0])->toMatchArray(['item' => 'market-plugin', 'reason' => 'broken'])
        ->and($sent[0]['details'])->toContain('Call to undefined function market_boom()');
});

it('tells a market-signed upload from an unsigned, changed or unchecked one', function () {
    $signed = marketPlugin();
    fakeMarket([marketEntry('market-plugin', 'plugin', $signed)], ['market-plugin' => $signed]);
    $origin = app(\App\Marketplace\PackageOrigin::class);

    expect($origin->check($signed, 'plugin'))->toMatchArray(['state' => 'signed', 'slug' => 'market-plugin', 'version' => '1.0.0', 'source' => __('market.sources.default')])
        ->and($origin->check(marketPlugin('1.0.1'), 'plugin')['state'])->toBe('unsigned')
        ->and($origin->check($signed, 'theme')['state'])->toBe('unsigned');

    Http::swap(new HttpFactory(app('events')));
    Http::fake(['market.test/*' => Http::response(['message' => 'Not found'], 404)]);
    expect($origin->check($signed, 'plugin')['state'])->toBe('unsigned');

    Http::swap(new HttpFactory(app('events')));
    Http::fake(['market.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);
    expect($origin->check($signed, 'plugin'))->toMatchArray(['state' => 'unknown', 'slug' => 'market-plugin']);
});

it('warns before installing an uploaded package the market did not sign, and installs it only when confirmed', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Http::swap(new HttpFactory(app('events')));
    Http::fake(['market.test/*' => Http::response(['message' => 'Not found'], 404)]);
    $upload = fn (string $zip) => \Illuminate\Http\UploadedFile::fake()->createWithContent('package.zip', (string) file_get_contents($zip));

    $page = Livewire::test(ManagePlugins::class)->fillForm(['package' => $upload(marketPlugin())])->call('installPackage')
        ->assertSet('unsigned.state', 'unsigned')
        ->assertSee(__('plugins.unsigned.title'));
    expect(app(PluginManager::class)->manifest('market-plugin'))->toBeNull();

    $page->call('installUnsigned')->assertSet('unsigned', null)->assertNotified();
    app(PluginManager::class)->refresh();
    expect(app(PluginManager::class)->manifest('market-plugin'))->not->toBeNull();

    Livewire::test(ManageThemes::class)->fillForm(['package' => $upload(marketTheme())])->call('installPackage')
        ->assertSet('unsigned.state', 'unsigned')
        ->call('cancelUnsigned')
        ->assertSet('unsigned', null);
    expect(app(ThemeManager::class)->find('market-theme'))->toBeNull()
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->files('qalam/packages'))->toBe([]);

    $signed = marketTheme();
    fakeMarket([marketEntry('market-theme', 'theme', $signed)], ['market-theme' => $signed]);
    Livewire::test(ManageThemes::class)->fillForm(['package' => $upload($signed)])->call('installPackage')
        ->assertSet('unsigned', null)
        ->assertNotified(__('themes.installed', ['name' => 'market-theme']));
    app(ThemeManager::class)->refresh();
    expect(app(ThemeManager::class)->find('market-theme'))->not->toBeNull();
});

it('browses, installs and updates from an extra source signed with its own key', function () {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = base64_encode(sodium_crypto_sign_publickey($keypair));
    $sign = fn (string $zip) => base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $zip), sodium_crypto_sign_secretkey($keypair)));
    $sources = app(\App\Marketplace\MarketSources::class);

    expect(fn () => $sources->save([['name' => 'Bad', 'url' => 'http://repo.test/api', 'public_key' => $publicKey]]))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $sources->save([['name' => 'Bad', 'url' => 'https://repo.test/api', 'public_key' => 'short']]))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $sources->save([['name' => 'Qalam', 'url' => 'https://market.test/api/v1', 'public_key' => $publicKey]]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(Marketplace::class)
        ->callAction('manageSources', ['sources' => [['name' => 'Company repo', 'url' => 'https://repo.test/api/', 'public_key' => $publicKey]]])
        ->assertNotified(__('market.sources.saved'));

    $source = $sources->extra()[0];
    expect($source)->toMatchArray(['name' => 'Company repo', 'url' => 'https://repo.test/api']);

    $v1 = marketPlugin();
    $v2 = marketPlugin('1.1.0');
    $entry = fn (string $zip, string $version) => marketEntry('market-plugin', 'plugin', $zip, $version, $sign($zip), ['version' => ['download_url' => 'https://repo.test/api/market/download/market-plugin/'.$version]]);
    $state = ['latest' => $entry($v1, '1.0.0'), 'zip' => $v1];

    Http::swap(new HttpFactory(app('events')));
    Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$state) {
        $url = $request->url();

        return match (true) {
            str_starts_with($url, 'https://market.test/') && str_contains($url, '/updates') => Http::response(['updates' => []]),
            str_starts_with($url, 'https://market.test/') => Http::response(['message' => 'Not found'], 404),
            str_contains($url, 'repo.test/api/market/download/') => Http::response(file_get_contents($state['zip']), 200, ['Content-Type' => 'application/zip']),
            str_contains($url, 'repo.test/api/market/items/market-plugin') => Http::response($state['latest']),
            str_contains($url, 'repo.test/api/market/items') => Http::response(['data' => [$state['latest']], 'meta' => ['page' => 1, 'last_page' => 1]]),
            str_contains($url, 'repo.test/api/market/updates') => Http::response(['updates' => version_compare($state['latest']['version']['number'], '1.0.0', '>') ? [$state['latest']] : []]),
            default => Http::response('', 404),
        };
    });

    $page = Livewire::test(Marketplace::class)->call('setSource', $source['key'])->assertSee('Company repo')->assertSee('item-plugin-market-plugin', false);
    $page->call('install', 'market-plugin', 'plugin')->assertNotified();

    app(PluginManager::class)->refresh();
    expect(app(PluginManager::class)->manifest('market-plugin')?->version())->toBe('1.0.0')
        ->and($sources->origin('plugin', 'market-plugin'))->toBe($source['key']);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'repo.test/api/market/items/market-plugin'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'repo.test') && isset($request->data()['site']));

    $state = ['latest' => $entry($v2, '1.1.0'), 'zip' => $v2];
    expect(app(MarketCatalog::class)->updates(force: true)['updates'][0]['slug'] ?? null)->toBe('market-plugin');

    app(\App\Marketplace\MarketInstaller::class)->install('market-plugin', 'plugin');
    app(PluginManager::class)->refresh();
    expect(app(PluginManager::class)->manifest('market-plugin')?->version())->toBe('1.1.0');

    expect(app(\App\Marketplace\PackageOrigin::class)->check($v2, 'plugin'))->toMatchArray(['state' => 'signed', 'source' => 'Company repo'])
        ->and(app(\App\Marketplace\PackageOrigin::class)->check($v1, 'plugin')['state'])->toBe('unsigned');

    $forged = $entry($v2, '1.1.0');
    $forged['version']['signature'] = ReleaseKeys::sign(hash_file('sha256', $v2));
    $state = ['latest' => $forged, 'zip' => $v2];
    expect(fn () => app(\App\Marketplace\MarketInstaller::class)->install('market-plugin', 'plugin'))->toThrow(RuntimeException::class, __('market.errors.signature'));
});
