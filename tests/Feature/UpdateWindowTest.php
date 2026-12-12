<?php

use App\Core\Maintenance\MaintenanceMode;
use App\Core\Settings\Settings;
use App\Filament\Pages\Updates;
use App\Models\User;
use App\Support\UpdateProgress;
use App\Updater\AutoSecurityUpdate;
use App\Updater\CompatibilityCheck;
use App\Updater\UpdateHistory;
use App\Updater\UpdateService;
use App\Updater\UpdateWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

afterEach(fn () => UpdateProgress::clear());

function windowAt(string $time, string $zone = 'Asia/Riyadh'): CarbonImmutable
{
    return CarbonImmutable::parse($time, $zone);
}

it('allows updates at any time until a window is set', function () {
    expect(app(UpdateWindow::class)->allows(windowAt('2026-12-09 14:00')))->toBeTrue();
});

it('allows updates only inside the window, in the site time zone and on the chosen days', function () {
    app(Settings::class)->set('datetime.timezone', 'Asia/Riyadh');
    $window = app(UpdateWindow::class);
    $window->save(true, '02:00', '05:00', [4, 5]);

    expect($window->allows(windowAt('2026-12-10 03:00')))->toBeTrue()
        ->and($window->allows(windowAt('2026-12-10 05:00')))->toBeFalse()
        ->and($window->allows(windowAt('2026-12-10 01:59')))->toBeFalse()
        ->and($window->allows(windowAt('2026-12-09 03:00')))->toBeFalse()
        ->and($window->allows(CarbonImmutable::parse('2026-12-10 00:30', 'UTC')))->toBeTrue();
});

it('runs a window past midnight on the day it starts', function () {
    app(Settings::class)->set('datetime.timezone', 'UTC');
    $window = app(UpdateWindow::class);
    $window->save(true, '22:00', '04:00', [4]);

    expect($window->allows(windowAt('2026-12-10 23:00', 'UTC')))->toBeTrue()
        ->and($window->allows(windowAt('2026-12-11 03:00', 'UTC')))->toBeTrue()
        ->and($window->allows(windowAt('2026-12-10 03:00', 'UTC')))->toBeFalse()
        ->and($window->allows(windowAt('2026-12-11 23:00', 'UTC')))->toBeFalse();

    $window->save(true, '02:00', '05:00', []);
    expect($window->allows(windowAt('2026-12-10 03:00', 'UTC')))->toBeFalse();
});

it('keeps automatic security updates for the window and never retries a release that failed', function () {
    $updates = Mockery::mock(UpdateService::class);
    $updates->shouldReceive('available')->andReturn(['version' => '9.9.9', 'security' => true]);
    $updates->shouldNotReceive('run');
    $compat = Mockery::mock(CompatibilityCheck::class);
    $compat->shouldReceive('against')->andReturn([]);

    $closed = Mockery::mock(UpdateWindow::class);
    $closed->shouldReceive('allows')->andReturn(false);
    expect((new AutoSecurityUpdate($updates, app(Settings::class), $compat, $closed))->run())->toBe('outside_window');

    UpdateHistory::query()->create(['from_version' => '0.8.7', 'to_version' => '9.9.9', 'status' => UpdateHistory::ROLLED_BACK]);
    expect((new AutoSecurityUpdate($updates, app(Settings::class), $compat))->run())->toBe('failed_before');
});

it('lets an administrator set the window on the Updates page', function () {
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Updates::class)
        ->assertSet('windowEnabled', false)
        ->set('windowEnabled', true)
        ->assertSee(__('updates.window.from'))
        ->set('windowStart', '23:00')
        ->set('windowEnd', '23:00')
        ->set('windowDays', [])
        ->call('saveWindow')
        ->assertHasErrors(['windowEnd', 'windowDays'])
        ->set('windowEnd', '03:30')
        ->set('windowDays', ['0', '6'])
        ->call('saveWindow')
        ->assertHasNoErrors()
        ->assertNotified(__('updates.window.saved'));

    expect(app(UpdateWindow::class)->get())->toBe(['enabled' => true, 'start' => '23:00', 'end' => '03:30', 'days' => [0, 6]]);
});

it('reports the database, cache and storage on the health endpoint, even in maintenance mode', function () {
    $this->getJson('/qalam-health')
        ->assertOk()
        ->assertJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'cache' => 'ok', 'storage' => 'ok']]);

    app(MaintenanceMode::class)->autoEnable('core-update');
    $this->getJson('/qalam-health')->assertOk();
    app(MaintenanceMode::class)->autoDisable();

    Cache::shouldReceive('put')->andThrow(new RuntimeException('cache down'));
    $this->getJson('/qalam-health')
        ->assertStatus(503)
        ->assertJson(['status' => 'fail', 'checks' => ['cache' => 'fail', 'database' => 'ok']])
        ->assertDontSee('cache down');
});

it('answers the health endpoint before installation instead of sending it to the installer', function () {
    config(['qalam.force_installed' => false, 'qalam.installed_marker' => sys_get_temp_dir().'/qalam-missing-'.uniqid().'/installed.json']);

    $this->getJson('/qalam-health')
        ->assertOk()
        ->assertJson(['status' => 'not_installed', 'checks' => ['storage' => 'ok']]);
});
