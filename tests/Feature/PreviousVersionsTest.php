<?php

use App\Filament\Pages\ManageThemes;
use App\Filament\Pages\Plugins\ManagePlugins;
use App\Models\User;
use App\Plugins\PackageInstaller;
use App\Plugins\PluginManager;
use App\Plugins\PreviousVersions;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\PluginFixture;

afterEach(function () {
    PluginFixture::cleanup();
    File::deleteDirectory(base_path('themes/rollback-theme'));
    File::deleteDirectory(public_path('themes/rollback-theme'));
    File::deleteDirectory(storage_path('app/qalam/previous'));
});

function newerPluginZip(string $slug, string $version): string
{
    $dir = base_path('plugins/'.$slug);
    $manifest = json_decode(File::get($dir.'/plugin.json'), true);

    return PluginFixture::zip('', $slug, [
        $slug.'/plugin.json' => json_encode(['version' => $version] + $manifest),
        $slug.'/src/Plugin.php' => File::get($dir.'/src/Plugin.php'),
    ]);
}

it('keeps the replaced plugin version and goes back to it with one click', function () {
    app()->setLocale('en');
    $slug = PluginFixture::make();
    $plugins = app(PluginManager::class);
    $plugins->refresh();
    expect($plugins->activate($slug))->toBe([]);

    $result = app(PackageInstaller::class)->install(newerPluginZip($slug, '1.1.0'), 'plugin');
    $previous = app(PreviousVersions::class);

    expect($result['upgrade'])->toBeTrue()
        ->and($previous->version('plugin', $slug))->toBe('1.0.0');

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManagePlugins::class)
        ->assertSee(__('plugins.rollback.action', ['version' => '1.0.0']))
        ->call('rollback', $slug)
        ->assertNotified(__('plugins.rollback.done', ['version' => '1.0.0']));

    $plugins->refresh();
    expect($plugins->manifest($slug)->version())->toBe('1.0.0')
        ->and($previous->version('plugin', $slug))->toBe('1.1.0')
        ->and($plugins->pendingUpgrades())->toHaveKey($slug);

    $plugins->deactivate($slug);
    $plugins->uninstall($slug);
    expect(is_dir($previous->directory('plugin', $slug)))->toBeFalse();
});

it('keeps the replaced theme version and restores it with its assets', function () {
    app()->setLocale('en');
    $theme = fn (string $version, string $css) => PluginFixture::zip('', 'rollback-theme', [
        'rollback-theme/theme.json' => json_encode(['name' => 'Rollback Theme', 'slug' => 'rollback-theme', 'version' => $version, 'parent' => 'qalam-default']),
        'rollback-theme/assets/style.css' => $css,
    ]);

    app(PackageInstaller::class)->install($theme('1.0.0', 'body{color:red}'), 'theme');
    app(PackageInstaller::class)->install($theme('1.1.0', 'body{color:blue}'), 'theme');
    app(\App\Themes\ThemeManager::class)->refresh();

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManageThemes::class)
        ->call('rollback', 'rollback-theme')
        ->assertNotified(__('plugins.rollback.done', ['version' => '1.0.0']));

    expect(json_decode(File::get(base_path('themes/rollback-theme/theme.json')), true)['version'])->toBe('1.0.0')
        ->and(File::get(public_path('themes/rollback-theme/style.css')))->toBe('body{color:red}');
});

it('refuses a rollback without a previous version or for someone who cannot manage plugins', function () {
    app()->setLocale('en');
    $slug = PluginFixture::make();
    app(PluginManager::class)->refresh();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManagePlugins::class)
        ->call('rollback', $slug)
        ->assertNotified(__('plugins.rollback.failed'));

    $this->actingAs(User::factory()->role('editor')->create());
    Livewire::test(ManagePlugins::class)->assertForbidden();
});

it('does not offer a version the market withdrew or flagged', function () {
    \Illuminate\Support\Facades\Cache::flush();
    config(['qalam.market_api' => 'https://market.test/api/v1']);
    $slug = PluginFixture::make();
    app(PluginManager::class)->refresh();

    \Illuminate\Support\Facades\Http::fake(['market.test/api/v1/market/updates' => \Illuminate\Support\Facades\Http::response(['updates' => [], 'deprecated' => [], 'withdrawn' => [], 'advisories' => [
        ['id' => 7, 'slug' => $slug, 'version' => '1.0.0', 'severity' => 'high', 'title' => ['en' => 'XSS'], 'fixed_in' => '1.1.0'],
    ]])]);
    app(\App\Marketplace\MarketCatalog::class)->updates();

    expect(app(\App\Marketplace\MarketCatalog::class)->flagged($slug, '1.0.0'))->toBeTrue()
        ->and(app(\App\Marketplace\MarketCatalog::class)->flagged($slug, '1.1.0'))->toBeFalse();

    app(PackageInstaller::class)->install(newerPluginZip($slug, '1.1.0'), 'plugin');

    expect(app(PreviousVersions::class)->version('plugin', $slug))->toBeNull()
        ->and(is_dir(app(PreviousVersions::class)->directory('plugin', $slug)))->toBeFalse()
        ->and(fn () => app(PreviousVersions::class)->restore('plugin', $slug))->toThrow(RuntimeException::class);
});
