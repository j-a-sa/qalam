<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Events\Failed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use QalamSecurity\Config;
use QalamSecurity\Filament\Resources\Traffic\Pages\ListTraffic;
use QalamSecurity\Filament\SecurityPage;
use QalamSecurity\Models\TrafficEntry;
use QalamSecurity\Traffic;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    expect(app(PluginManager::class)->activate('qalam-security'))->toBe([]);
    Traffic::$maxRows = 50000;
});

afterEach(function () {
    @unlink(\App\Core\Cache\PageCacheServer::blockListPath(base_path()));
});

function securityBeacon(object $test, array $payload, string $ip = '203.0.113.45', string $agent = 'Mozilla/5.0 (Windows NT 10.0) Firefox/130.0')
{
    return $test->call('POST', '/qalam-security/traffic', [], [], [], ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $agent, 'CONTENT_TYPE' => 'text/plain'], json_encode($payload));
}

it('records nothing and adds no beacon while live traffic is off', function () {
    expect(Config::get())->toMatchArray(['live_traffic' => false, 'traffic_days' => 7, 'anonymize_ip' => true]);

    $page = $this->get('/', ['User-Agent' => 'Googlebot/2.1'])->assertOk();
    expect($page->getContent())->not->toContain(Traffic::MARKER);
    securityBeacon($this, ['p' => '/about'])->assertNoContent();
    $this->get('/no-such-page')->assertNotFound();

    expect(TrafficEntry::query()->count())->toBe(0);
});

it('counts page views through the beacon with a shortened address, and ignores bad or bot beacons', function () {
    Config::save(['live_traffic' => true]);

    $page = $this->get('/', ['User-Agent' => 'Mozilla/5.0 Firefox/130.0'])->assertOk();
    expect($page->getContent())->toContain(Traffic::MARKER)->toContain('/qalam-security/traffic')
        ->and(TrafficEntry::query()->count())->toBe(0);

    securityBeacon($this, ['p' => '/about', 'r' => 'https://www.google.com/search'])->assertNoContent();
    securityBeacon($this, ['p' => 'about']);
    securityBeacon($this, ['p' => '//evil.example/x']);
    securityBeacon($this, ['p' => '/x', 'r' => 'javascript:alert(1)']);
    securityBeacon($this, ['p' => '/'.str_repeat('a', 300)]);
    securityBeacon($this, ['p' => '/from-bot'], agent: 'Googlebot/2.1');

    $rows = TrafficEntry::query()->orderBy('id')->get();
    expect($rows)->toHaveCount(3)
        ->and($rows[0]->only(['kind', 'path', 'status', 'ip', 'referrer', 'is_bot', 'user_id']))->toBe(['kind' => 'view', 'path' => '/about', 'status' => 200, 'ip' => '203.0.113.0', 'referrer' => 'https://www.google.com/search', 'is_bot' => false, 'user_id' => null])
        ->and($rows[1]->only(['path', 'referrer']))->toBe(['path' => '/x', 'referrer' => null])
        ->and(mb_strlen($rows[2]->path))->toBe(255);

    $admin = User::factory()->role('admin')->create();
    Config::save(['anonymize_ip' => false]);
    $this->actingAs($admin);
    securityBeacon($this, ['p' => '/signed-in'], '2001:db8:85a3:1:2:3:4:5');
    expect(TrafficEntry::query()->latest('id')->first()->only(['ip', 'user_id']))->toBe(['ip' => '2001:db8:85a3:1:2:3:4:5', 'user_id' => $admin->id]);
});

it('records pages not found without their beacon, bot visits, and firewall blocks once each', function () {
    Config::save(['live_traffic' => true]);

    $missing = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get('/no-such-page', ['User-Agent' => 'Mozilla/5.0 Firefox/130.0'])->assertNotFound();
    expect($missing->getContent())->not->toContain(Traffic::MARKER);

    $this->get('/', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertOk();
    $this->get('/', ['User-Agent' => 'Mozilla/5.0 Firefox/130.0'])->assertOk();
    $this->get('/wp-login.php')->assertForbidden();

    expect(TrafficEntry::query()->orderBy('id')->get()->map->only(['kind', 'path', 'status', 'is_bot', 'ip'])->all())->toBe([
        ['kind' => 'not_found', 'path' => '/no-such-page', 'status' => 404, 'is_bot' => false, 'ip' => '198.51.100.0'],
        ['kind' => 'view', 'path' => '/', 'status' => 200, 'is_bot' => true, 'ip' => '198.51.100.0'],
        ['kind' => 'blocked', 'path' => '/wp-login.php', 'status' => 403, 'is_bot' => false, 'ip' => '198.51.100.0'],
    ]);

    $this->get('/admin/login', ['User-Agent' => 'curl/8.0'])->assertOk();
    $this->get('/admin/no-such-page')->assertNotFound();
    expect(TrafficEntry::query()->count())->toBe(3);
});

it('records failed sign-ins and limits each address to 120 rows a minute', function () {
    Config::save(['live_traffic' => true]);

    event(new Failed('web', null, ['email' => 'x@example.com']));
    expect(TrafficEntry::query()->first()->only(['kind', 'status']))->toBe(['kind' => 'login', 'status' => 401]);

    for ($i = 0; $i < 130; $i++) {
        securityBeacon($this, ['p' => '/page-'.$i], '192.0.2.50');
    }

    expect(TrafficEntry::query()->where('ip', '192.0.2.0')->count())->toBe(Traffic::PER_MINUTE);
});

it('shortens addresses and turns them into block rules', function () {
    expect(Traffic::anonymize('203.0.113.45'))->toBe('203.0.113.0')
        ->and(Traffic::anonymize('2001:db8:85a3:1:2:3:4:5'))->toBe('2001:db8:85a3::')
        ->and(Traffic::blockRule('203.0.113.0'))->toBe('203.0.113.0/24')
        ->and(Traffic::blockRule('203.0.113.45'))->toBe('203.0.113.45')
        ->and(Traffic::blockRule('2001:db8:85a3::'))->toBe('2001:db8:85a3::/48')
        ->and(Traffic::blockRule('nonsense'))->toBeNull()
        ->and(Traffic::bot(''))->toBeTrue()
        ->and(Traffic::bot('curl/8.0'))->toBeTrue()
        ->and(Traffic::bot('Mozilla/5.0 (iPhone) Safari/604.1'))->toBeFalse();
});

it('prunes by age and keeps at most the newest rows', function () {
    Config::save(['live_traffic' => true, 'traffic_days' => 2]);
    $row = fn (string $path, $at) => TrafficEntry::query()->create(['kind' => 'view', 'path' => $path, 'status' => 200, 'created_at' => $at]);
    $row('/old', now()->subDays(3));

    foreach (range(1, 5) as $i) {
        $row('/new-'.$i, now()->subMinutes(10 - $i));
    }

    Traffic::$maxRows = 3;
    Traffic::prune();

    expect(TrafficEntry::query()->orderBy('id')->pluck('path')->all())->toBe(['/new-3', '/new-4', '/new-5']);
});

it('saves the live traffic settings within their limits', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SecurityPage::class)->set('data.traffic_days', 31)->call('save')->assertHasFormErrors(['traffic_days']);
    Livewire::test(SecurityPage::class)->set('data.live_traffic', true)->set('data.anonymize_ip', false)->set('data.traffic_days', 14)->call('save')->assertHasNoFormErrors();

    expect(Config::get())->toMatchArray(['live_traffic' => true, 'anonymize_ip' => false, 'traffic_days' => 14]);
});

it('lists traffic for admins only, filters it, and blocks an address from a row', function () {
    $view = TrafficEntry::query()->create(['kind' => 'view', 'path' => '/about', 'status' => 200, 'ip' => '203.0.113.0', 'is_bot' => false, 'created_at' => now()]);
    $bot = TrafficEntry::query()->create(['kind' => 'view', 'path' => '/', 'status' => 200, 'ip' => '66.249.66.1', 'is_bot' => true, 'created_at' => now()]);
    $old = TrafficEntry::query()->create(['kind' => 'not_found', 'path' => '/gone', 'status' => 404, 'ip' => '198.51.100.9', 'is_bot' => false, 'created_at' => now()->subHours(3)]);

    $this->actingAs(User::factory()->role('editor')->create());
    $this->get('/admin/qalam-security/traffic')->assertForbidden();

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ListTraffic::class)
        ->assertCanSeeTableRecords([$old, $bot, $view], inOrder: true)
        ->filterTable('visitor', 'bots')->assertCanSeeTableRecords([$bot])->assertCanNotSeeTableRecords([$view, $old])
        ->resetTableFilters()
        ->filterTable('period', 'hour')->assertCanSeeTableRecords([$view, $bot])->assertCanNotSeeTableRecords([$old])
        ->resetTableFilters()
        ->filterTable('kind', 'not_found')->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$view]);

    Livewire::test(ListTraffic::class)->callAction(TestAction::make('blockIp')->table($view));
    Livewire::test(ListTraffic::class)->callAction(TestAction::make('blockIp')->table($bot));
    expect(Config::get()['blocked_ips'])->toBe("203.0.113.0/24\n66.249.66.1");

    $self = TrafficEntry::query()->create(['kind' => 'view', 'path' => '/', 'status' => 200, 'ip' => '127.0.0.1', 'created_at' => now()]);
    Livewire::test(ListTraffic::class)->callAction(TestAction::make('blockIp')->table($self));
    expect(Config::get()['blocked_ips'])->toBe("203.0.113.0/24\n66.249.66.1");

    config(['qalam.demo.enabled' => true]);
    Livewire::test(ListTraffic::class)->assertActionHidden(TestAction::make('blockIp')->table($old));
});
