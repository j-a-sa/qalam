<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
});

it('shows one Privacy item in the menu, with the settings, the cookie scan and the policy as its tabs', function () {
    expect($this->adminNavLabels())->toContain(__('qalam-cookie-consent::messages.hub'))
        ->not->toContain(__('qalam-cookie-consent::messages.scan_title'))
        ->not->toContain(__('qalam-cookie-consent::messages.privacy_title'));

    foreach (['/admin/plugins/settings?plugin=qalam-cookie-consent', '/admin/qalam-cookie-scan', '/admin/qalam-privacy-policy'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/plugins/settings?plugin=qalam-cookie-consent')
            ->assertSee('/admin/qalam-cookie-scan')
            ->assertSee('/admin/qalam-privacy-policy');
    }
});

it('offers an editor without the permissions no Privacy item', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    expect($this->adminNavLabels())->not->toContain(__('qalam-cookie-consent::messages.hub'));
    $this->get('/admin/qalam-cookie-scan')->assertForbidden();
});
