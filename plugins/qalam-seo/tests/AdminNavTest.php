<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamSeo\Models\NotFound;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
});

it('shows one SEO item in the menu, with settings, redirects and the 404 monitor as its tabs', function () {
    expect($this->adminNavLabels())->toContain(__('qalam-seo::messages.group'))
        ->not->toContain(__('qalam-seo::messages.redirects'))
        ->not->toContain(__('qalam-seo::messages.not_found'))
        ->and(array_keys($this->adminNav()))->not->toContain(__('qalam-seo::messages.group'));

    foreach (['/admin/plugins/settings?plugin=qalam-seo', '/admin/qalam-seo/redirects', '/admin/qalam-seo/404'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/plugins/settings?plugin=qalam-seo')
            ->assertSee('/admin/qalam-seo/redirects')
            ->assertSee('/admin/qalam-seo/404');
    }
});

it('hides the 404 monitor while 404 logging is off, keeps its entries, and brings it back unchanged', function () {
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-seo', ['org_name' => 'Kept Name', 'log_404' => true]);
    NotFound::query()->create(['path' => '/kept-missing-page', 'hits' => 3, 'last_seen_at' => now()]);

    $settings->set('plugin.qalam-seo', ['org_name' => 'Kept Name', 'log_404' => false]);

    $this->get('/admin/qalam-seo/redirects')->assertOk()->assertDontSee('/admin/qalam-seo/404');
    $this->get('/admin/qalam-seo/404')->assertOk()
        ->assertSee('qa-feature-off')
        ->assertSee('/admin/plugins/settings?plugin=qalam-seo')
        ->assertSee('/kept-missing-page');
    $this->get('/this-page-is-missing')->assertNotFound();
    expect(NotFound::query()->count())->toBe(1);

    $settings->set('plugin.qalam-seo', ['org_name' => 'Kept Name', 'log_404' => true]);

    $this->get('/admin/qalam-seo/404')->assertOk()->assertDontSee('qa-feature-off')->assertSee('/kept-missing-page');
    $this->get('/admin/qalam-seo/redirects')->assertOk()->assertSee('/admin/qalam-seo/404');
    expect($settings->get('plugin.qalam-seo')['org_name'])->toBe('Kept Name');
});
