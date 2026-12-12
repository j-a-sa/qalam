<?php

use App\Filament\Pages\HealthCheck;
use App\Filament\Pages\ManageThemes;
use App\Filament\Pages\Marketplace;
use App\Filament\Pages\Plugins\ManagePlugins;
use App\Filament\Pages\Updates;
use App\Marketplace\MarketApi;
use App\Marketplace\MarketCatalog;
use App\Models\Post;
use App\Models\User;
use App\Plugins\SafeMode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    app(SafeMode::class)->clear();
    Cache::flush();
    config(['qalam.market_api' => 'https://market.test/api/v1']);
    $this->marketCalls = 0;
    $this->marketUp = null;

    Http::fake(function (Request $request) {
        if (str_contains($request->url(), 'market.test')) {
            $this->marketCalls++;

            if ($this->marketUp !== null) {
                return Http::response($this->marketUp);
            }

            throw new ConnectionException('cURL error 28: Connection timed out');
        }

        return Http::response('', 404);
    });
});

it('keeps every external market call short', function () {
    $options = MarketApi::request()->getOptions();

    expect($options['timeout'])->toBeLessThanOrEqual(8)
        ->and($options['connect_timeout'])->toBeLessThanOrEqual(3);
});

it('serves the public site and the dashboard without calling the market server', function () {
    $admin = User::factory()->role('admin')->create();
    Post::factory()->create(['slug' => 'offline-post', 'type' => 'post', 'locale' => 'ar', 'status' => 'published', 'published_at' => now()->subDay()]);

    $this->get('/')->assertOk();
    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->get(ManagePlugins::getUrl())->assertOk();
    $this->get(ManageThemes::getUrl())->assertOk();

    expect($this->marketCalls)->toBe(0);
});

it('shows clear messages instead of errors when the market server is down', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(Marketplace::class)->assertOk()->assertSee(__('market.errors.unreachable'));
    Livewire::test(ManagePlugins::class)->call('loadMarket')->assertOk();
    Livewire::test(ManageThemes::class)->call('loadMarket')->assertOk();
    Livewire::test(Marketplace::class)->callAction('refreshMarket')->assertNotified(__('market.refresh_failed'));
    Livewire::test(Updates::class)->call('checkNow')->assertOk()->assertNotified();
    Livewire::test(HealthCheck::class)->call('checkUpdates')->assertOk();

    $calls = $this->marketCalls;
    Livewire::test(Marketplace::class)->assertOk();
    expect($this->marketCalls)->toBe($calls);
});

it('keeps showing the last market results while the server is down', function () {
    $this->marketUp = ['data' => [['slug' => 'cached-theme', 'type' => 'theme', 'name' => ['ar' => 'قالب', 'en' => 'Cached theme'], 'version' => '1.0.0']], 'meta' => ['current_page' => 1, 'last_page' => 1]];
    $catalog = app(MarketCatalog::class);
    expect($catalog->items('theme')['data'][0]['slug'] ?? null)->toBe('cached-theme');

    $this->travel(MarketCatalog::TTL_MINUTES + 1)->minutes();
    $this->marketUp = null;

    $result = app(MarketCatalog::class)->items('theme');
    expect($result['data'][0]['slug'] ?? null)->toBe('cached-theme')
        ->and($result['stale'])->toBeTrue();
});
