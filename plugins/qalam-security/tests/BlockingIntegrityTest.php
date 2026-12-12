<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use QalamSecurity\Blocker;
use QalamSecurity\Config;
use QalamSecurity\Filament\SecurityPage;
use QalamSecurity\Integrity;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-security'))->toBe([]);
});

afterEach(function () {
    @unlink(\App\Core\Cache\PageCacheServer::blockListPath(base_path()));
    if (Integrity::$root !== null) {
        File::deleteDirectory(Integrity::$root);
        Integrity::$root = null;
    }
});

it('blocks listed IP addresses, ranges and Cloudflare countries', function () {
    expect(Blocker::ips("203.0.113.5\n198.51.100.0/24 2001:db8::/32\nnot-an-ip\n10.0.0.0/99"))->toBe(['203.0.113.5', '198.51.100.0/24', '2001:db8::/32'])
        ->and(Blocker::countries(['cn', 'RU', 'XX', 'USA']))->toBe(['CN', 'RU']);

    Config::save(['blocked_ips' => "203.0.113.5\n198.51.100.0/24", 'blocked_countries' => ['CN']]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->get('/')->assertStatus(403)->assertSee(__('qalam-security::messages.blocked_page'));
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])->get('/admin/login')->assertStatus(403);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get('/', ['CF-IPCountry' => 'CN'])->assertStatus(403);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get('/', ['CF-IPCountry' => 'SA'])->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get('/')->assertOk();
});

it('refuses rules that would block the admin saving them, and invalid entries', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::withHeaders(['CF-IPCountry' => 'SA'])->test(SecurityPage::class)
        ->fillForm(['blocked_ips' => "1.2.3.4\nbad", 'blocked_countries' => []])
        ->call('save')
        ->assertHasFormErrors(['blocked_ips']);

    Livewire::test(SecurityPage::class)
        ->fillForm(['blocked_ips' => '127.0.0.1', 'blocked_countries' => []])
        ->call('save');
    expect(Config::get()['blocked_ips'])->toBe('');

    Livewire::test(SecurityPage::class)
        ->fillForm(['blocked_ips' => "203.0.113.5\n\n198.51.100.0/24", 'blocked_countries' => ['ru']])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(Config::get())->blocked_ips->toBe("203.0.113.5\n198.51.100.0/24")->blocked_countries->toBe(['RU']);
});

it('reports changed, added and removed plugin and theme files, and re-records updates quietly', function () {
    config(['mail.default' => 'array']);
    $root = Integrity::$root = storage_path('framework/testing/integrity-'.uniqid());
    File::ensureDirectoryExists($root.'/app/Core');
    File::ensureDirectoryExists($root.'/plugins/demo-plugin/src');
    File::ensureDirectoryExists($root.'/themes/demo-theme');
    File::put($root.'/app/Core/Kernel.php', '<?php class Kernel {}');
    File::put($root.'/plugins/demo-plugin/plugin.json', '{"version": "1.0.0"}');
    File::put($root.'/plugins/demo-plugin/src/Plugin.php', '<?php class P {}');
    File::put($root.'/plugins/demo-plugin/src/Old.php', '<?php class Old {}');
    File::put($root.'/themes/demo-theme/theme.json', '{"version": "1.0.0"}');
    File::put($root.'/themes/demo-theme/functions.php', '<?php');
    User::factory()->role('admin')->create(['email' => 'owner@example.com']);

    $first = Integrity::check();
    expect($first)->changed->toBe([])->added->toBe([])->removed->toBe([])
        ->and(File::exists(Integrity::baselinePath()))->toBeTrue();

    File::put($root.'/app/Core/Kernel.php', '<?php class Kernel { /* core files are Qalam\'s own check */ }');
    File::put($root.'/plugins/demo-plugin/src/Plugin.php', '<?php class P { function x() { return 1; } }');
    File::put($root.'/themes/demo-theme/extra.php', '<?php');
    File::delete($root.'/plugins/demo-plugin/src/Old.php');

    $result = Integrity::check();
    expect($result)->changed->toBe(['plugins/demo-plugin/src/Plugin.php'])->added->toBe(['themes/demo-theme/extra.php'])->removed->toBe(['plugins/demo-plugin/src/Old.php']);
    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);

    Integrity::check();
    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);

    Integrity::accept();
    File::put($root.'/plugins/demo-plugin/src/Plugin.php', '<?php class P { /* 1.1 */ }');
    File::put($root.'/plugins/demo-plugin/plugin.json', '{"version": "1.1.0"}');
    expect(Integrity::check())->changed->toBe([])->added->toBe([]);

    File::put($root.'/plugins/demo-plugin/src/Plugin.php', '<?php class P { /* tampered */ }');
    expect(Integrity::check()['changed'])->toBe(['plugins/demo-plugin/src/Plugin.php']);
});

it('shows the file check on the security page with check and accept actions', function () {
    $root = Integrity::$root = storage_path('framework/testing/integrity-'.uniqid());
    File::ensureDirectoryExists($root.'/plugins/demo-plugin');
    File::put($root.'/plugins/demo-plugin/A.php', '<?php');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SecurityPage::class)->assertSee(__('qalam-security::messages.integrity_never'))
        ->callAction('checkFiles')->assertNotified(__('qalam-security::messages.integrity_clean'));

    File::put($root.'/plugins/demo-plugin/A.php', '<?php // changed');
    Livewire::test(SecurityPage::class)->callAction('checkFiles')
        ->assertNotified(__('qalam-security::messages.integrity_found', ['count' => 1]));
    Livewire::test(SecurityPage::class)->assertSee('plugins/demo-plugin/A.php')->callAction('acceptFiles');
    expect(Integrity::check(false)['changed'])->toBe([]);
});

it('keeps blocked visitors away from cached pages served before Qalam starts', function () {
    $path = \App\Core\Cache\PageCacheServer::blockListPath(base_path());
    Config::save(['blocked_ips' => "203.0.113.5\n198.51.100.0/24\n2001:db8::/32", 'blocked_countries' => ['CN']]);

    expect(json_decode(File::get($path), true))->toBe(['ips' => ['203.0.113.5', '198.51.100.0/24', '2001:db8::/32'], 'countries' => ['CN']])
        ->and(\App\Core\Cache\PageCacheServer::blocked(base_path(), ['REMOTE_ADDR' => '198.51.100.200']))->toBeTrue()
        ->and(\App\Core\Cache\PageCacheServer::blocked(base_path(), ['REMOTE_ADDR' => '172.70.1.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.5']))->toBeTrue()
        ->and(\App\Core\Cache\PageCacheServer::blocked(base_path(), ['REMOTE_ADDR' => '2001:db8:1::5']))->toBeTrue()
        ->and(\App\Core\Cache\PageCacheServer::blocked(base_path(), ['REMOTE_ADDR' => '192.0.2.1', 'HTTP_CF_IPCOUNTRY' => 'cn']))->toBeTrue()
        ->and(\App\Core\Cache\PageCacheServer::blocked(base_path(), ['REMOTE_ADDR' => '198.51.101.1', 'HTTP_CF_IPCOUNTRY' => 'SA']))->toBeFalse()
        ->and(\App\Core\Cache\PageCacheServer::inRange('10.1.2.3', '10.0.0.0/15'))->toBeTrue()
        ->and(\App\Core\Cache\PageCacheServer::inRange('10.2.0.1', '10.0.0.0/15'))->toBeFalse();

    Config::save(['blocked_ips' => '', 'blocked_countries' => []]);
    expect(File::exists($path))->toBeFalse()
        ->and(\App\Core\Cache\PageCacheServer::blocked(base_path(), ['REMOTE_ADDR' => '203.0.113.5']))->toBeFalse();
});
