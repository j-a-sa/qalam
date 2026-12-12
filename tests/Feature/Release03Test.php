<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\Updates;
use App\Marketplace\MarketCatalog;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Updater\CompatibilityCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\PluginFixture;

afterEach(function () {
    PluginFixture::cleanup();
});

it('lists active plugins that do not accept the new version and items merged into it', function () {
    Cache::flush();
    config(['qalam.market_api' => 'https://market.test/api/v1']);
    $old = PluginFixture::make('', ['name' => 'Old Gallery', 'requires' => ['qalam' => '>=1.0.0 <2.0.0']]);
    $fine = PluginFixture::make('', ['name' => 'Fine Plugin', 'requires' => ['qalam' => '>=1.0.0']]);
    $merged = PluginFixture::make('', ['name' => 'Old Cache']);
    $plugins = app(PluginManager::class);
    $plugins->refresh();

    foreach ([$old, $fine, $merged] as $slug) {
        expect($plugins->activate($slug))->toBe([]);
    }

    Http::fake(['market.test/api/v1/market/updates' => Http::response(['updates' => [], 'withdrawn' => [], 'deprecated' => [
        ['type' => 'plugin', 'slug' => $merged, 'deprecated' => true, 'deprecation' => ['core_version' => '2.0.0']],
        ['type' => 'plugin', 'slug' => 'not-installed', 'deprecated' => true, 'deprecation' => ['core_version' => '2.0.0']],
    ]])]);
    app(MarketCatalog::class)->updates();

    $issues = collect(app(CompatibilityCheck::class)->against('2.0.0'))->keyBy('slug');

    expect($issues->keys()->sort()->values()->all())->toBe(collect([$old, $merged])->sort()->values()->all())
        ->and($issues[$old]['reason'])->toBe('requires')
        ->and($issues[$merged]['reason'])->toBe('merged')
        ->and(app(CompatibilityCheck::class)->against(config('qalam.version')))->toHaveCount(0);

    app(Settings::class)->set('updates.available', ['version' => '2.0.0', 'changelog' => 'New.']);
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Updates::class)
        ->assertSee(__('updates.compat_title'))
        ->assertSee(__('updates.compat_requires', ['name' => 'Old Gallery', 'version' => '>=1.0.0 <2.0.0']))
        ->assertSee(__('updates.compat_merged', ['name' => 'Old Cache', 'version' => '2.0.0']))
        ->assertDontSee('Fine Plugin');
});

it('keeps built-in modules installed, out of the market and marked on the plugins page', function () {
    $plugins = app(\App\Plugins\PluginManager::class);
    $plugins->refresh();

    expect($plugins->manifest('qalam-seo'))->not->toBeNull()
        ->and(\App\Plugins\PluginManager::isCoreModule('qalam-seo'))->toBeTrue()
        ->and(app(\App\Marketplace\MarketInstaller::class)->installed()['plugin'])->not->toHaveKey('qalam-seo')
        ->and(fn () => $plugins->uninstall('qalam-seo'))->toThrow(RuntimeException::class, __('plugins.errors.core_module'))
        ->and(fn () => app(\App\Marketplace\MarketInstaller::class)->install('qalam-seo', 'plugin'))->toThrow(RuntimeException::class, __('plugins.errors.core_module'));

    $zip = PluginFixture::zip('', 'qalam-seo', ['qalam-seo/plugin.json' => json_encode(['name' => 'Fake SEO', 'slug' => 'qalam-seo', 'version' => '9.0.0', 'namespace' => 'Fake\\Seo\\', 'class' => 'Plugin'])]);

    expect(fn () => app(\App\Plugins\PackageInstaller::class)->install($zip, 'plugin'))->toThrow(RuntimeException::class, __('plugins.errors.core_module'))
        ->and(json_decode(file_get_contents(base_path('plugins/qalam-seo/plugin.json')), true)['name'])->not->toBe('Fake SEO');

    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\App\Filament\Pages\Plugins\ManagePlugins::class)
        ->assertDontSee($plugins->manifest('qalam-seo')->name())
        ->call('uninstall', 'qalam-seo')
        ->assertNotified(__('plugins.errors.core_module'));

    expect(is_dir(base_path('plugins/qalam-seo')))->toBeTrue();
});

it('re-activates a built-in module whose files a Qalam update replaced', function () {
    $plugins = app(PluginManager::class);
    $plugins->refresh();

    expect($plugins->activate('qalam-seo'))->toBe([]);

    \App\Plugins\PluginRecord::query()->where('slug', 'qalam-seo')->update(['version' => '1.0.4']);
    $plugins->forgetRecords();
    $plugins->bootActive();
    $plugins->forgetRecords();

    expect($plugins->records()['qalam-seo']->version)->toBe($plugins->manifest('qalam-seo')->version())
        ->and($plugins->isActive('qalam-seo'))->toBeTrue()
        ->and($plugins->pendingUpgrades())->toBe([]);
});

it('shows the report button on every site, local ones included', function () {
    config(['app.url' => 'http://localhost']);
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\App\Filament\Pages\Plugins\ManagePlugins::class)->assertSee(__('market.report.action'));
});
