<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\Updates;
use App\Models\User;
use App\Support\UpdateProgress;
use App\Updater\AutoSecurityUpdate;
use App\Updater\CompatibilityCheck;
use App\Updater\UpdateHistory;
use App\Updater\UpdateService;
use Livewire\Livewire;

afterEach(function () {
    UpdateProgress::clear();
});

function autoUpdater(bool $security, array $issues = [], ?Closure $run = null): AutoSecurityUpdate
{
    $updates = Mockery::mock(UpdateService::class);
    $updates->shouldReceive('available')->andReturn(['version' => '9.9.9', 'security' => $security]);
    $run
        ? $updates->shouldReceive('run')->once()->andReturnUsing($run)
        : $updates->shouldNotReceive('run');

    $compat = Mockery::mock(CompatibilityCheck::class);
    $compat->shouldReceive('against')->andReturn($issues);

    return new AutoSecurityUpdate($updates, app(Settings::class), $compat);
}

it('installs a security release by itself', function () {
    $staged = fn () => UpdateHistory::query()->create(['from_version' => '0.3.5', 'to_version' => '9.9.9', 'status' => UpdateHistory::STARTED]);

    expect(autoUpdater(true, [], $staged)->run())->toBe('staged')
        ->and(UpdateProgress::get()['status'])->toBe(UpdateProgress::RUNNING);
});

it('leaves normal releases, incompatible ones and opted-out sites to an administrator', function () {
    expect(autoUpdater(false)->run())->toBe('not_security')
        ->and(autoUpdater(true, [['slug' => 'old-plugin', 'reason' => 'requires']])->run())->toBe('blocked');

    app(Settings::class)->set(AutoSecurityUpdate::SETTING, false);
    expect(autoUpdater(true)->run())->toBe('off');

    app(Settings::class)->set(AutoSecurityUpdate::SETTING, true);
    config(['qalam.demo.enabled' => true]);
    expect(autoUpdater(true)->run())->toBe('off');
});

it('reports a failed automatic update', function () {
    $failed = fn () => UpdateHistory::query()->create(['from_version' => '0.3.5', 'to_version' => '9.9.9', 'status' => UpdateHistory::FAILED]);

    expect(autoUpdater(true, [], $failed)->run())->toBe('failed');
});

it('lets an administrator turn automatic security updates off on the Updates page', function () {
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Updates::class)
        ->assertSet('autoSecurity', true)
        ->assertSee(__('updates.auto_security'))
        ->set('autoSecurity', false)
        ->assertNotified(__('updates.auto_security_off'));

    expect(app(AutoSecurityUpdate::class)->enabled())->toBeFalse();
});
