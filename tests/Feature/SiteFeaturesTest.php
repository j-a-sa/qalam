<?php

use App\Filament\Pages\Plugins\ManagePlugins;
use App\Filament\Pages\SiteFeatures;
use App\Models\User;
use App\Plugins\PluginManager;
use Livewire\Livewire;

it('lists the built-in features on their own page instead of the plugins page', function () {
    $plugins = app(PluginManager::class);
    $this->actingAs(User::factory()->role('admin')->create());

    $page = Livewire::test(SiteFeatures::class);

    foreach ((array) config('qalam.core_modules') as $slug) {
        $page->assertSee($plugins->manifest($slug)->name());
    }

    Livewire::test(ManagePlugins::class)->assertDontSee($plugins->manifest('qalam-cookie-consent')->name());
});

it('turns a built-in feature off and on again, keeping it installed', function () {
    $plugins = app(PluginManager::class);
    $this->actingAs(User::factory()->role('admin')->create());
    expect($plugins->activate('qalam-cookie-consent'))->toBe([]);

    Livewire::test(SiteFeatures::class)->call('toggle', 'qalam-cookie-consent')->assertNotified(__('admin.features.turned_off', ['name' => $plugins->manifest('qalam-cookie-consent')->name()]));
    $plugins->forgetRecords();
    expect($plugins->isActive('qalam-cookie-consent'))->toBeFalse()->and($plugins->manifest('qalam-cookie-consent'))->not->toBeNull();

    Livewire::test(SiteFeatures::class)->call('toggle', 'qalam-cookie-consent');
    $plugins->forgetRecords();
    expect($plugins->isActive('qalam-cookie-consent'))->toBeTrue();
});

it('refuses other plugins and keeps editors out', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(SiteFeatures::class)->call('toggle', 'hello-qalam')->assertForbidden();

    $this->actingAs(User::factory()->role('editor')->create());
    $this->get(SiteFeatures::getUrl())->assertForbidden();
});

it('does not let the demo administrator switch off the security module', function () {
    config(['qalam.demo.enabled' => true]);
    $plugins = app(\App\Plugins\PluginManager::class);
    $plugins->refresh();
    $plugins->activate('qalam-security');
    $admin = \App\Models\User::query()->updateOrCreate(['email' => config('qalam.demo.admin_email')], ['name' => 'Demo admin', 'password' => 'unused-test-value']);
    $admin->syncRoles(['admin']);

    expect(\App\Demo\DemoGuard::protectsPlugin($admin, 'qalam-security'))->toBeTrue();

    \Livewire\Livewire::actingAs($admin)->test(\App\Filament\Pages\SiteFeatures::class)->call('toggle', 'qalam-security')->assertForbidden();

    $plugins->forgetRecords();
    expect($plugins->isActive('qalam-security'))->toBeTrue();
});
