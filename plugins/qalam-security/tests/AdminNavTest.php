<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamSecurity\Config;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-security'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
});

it('adds the firewall and live traffic as tabs of Qalam\'s Security item', function () {
    Config::save(['live_traffic' => true]);

    expect($this->adminNavLabels())->toContain(__('security.hub'))
        ->not->toContain(__('qalam-security::messages.title'))
        ->not->toContain(__('qalam-security::messages.traffic'));

    $this->get('/admin/security')->assertOk()
        ->assertSee('qa-hub-tabs')
        ->assertSeeInOrder(['/admin/security', '/admin/qalam-security', '/admin/qalam-security/traffic', '/admin/security/audit-log', '/admin/security/core-files']);
    $this->get('/admin/qalam-security')->assertOk()->assertSee('qa-hub-tabs')->assertSee('/admin/security/audit-log');
});

it('hides live traffic while it is off, and says so at its address', function () {
    Config::save(['live_traffic' => true, 'traffic_days' => 5]);
    $before = app(Settings::class)->get(Config::KEY);

    Config::save(['live_traffic' => false]);

    $this->get('/admin/security')->assertOk()->assertDontSee('/admin/qalam-security/traffic');
    $this->get('/admin/qalam-security/traffic')->assertOk()->assertSee('qa-feature-off')->assertSee(__('admin.feature_off.turn_on'));

    Config::save(['live_traffic' => true]);

    $this->get('/admin/qalam-security/traffic')->assertOk()->assertDontSee('qa-feature-off');
    $this->get('/admin/security')->assertOk()->assertSee('/admin/qalam-security/traffic');
    expect(app(Settings::class)->get(Config::KEY))->toBe($before)
        ->and(Config::get()['traffic_days'])->toBe(5);
});
