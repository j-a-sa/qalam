<?php

use App\Filament\Pages\Marketplace;
use App\Marketplace\MarketItemDetails;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Cache::flush();
    config(['qalam.market_api' => 'https://qalamcms.test/api/v1', 'qalam.version' => '0.3.5']);
});

function detailEntry(array $overrides = []): array
{
    return array_replace([
        'slug' => 'qalam-gallery',
        'type' => 'plugin',
        'name' => ['ar' => 'المعرض', 'en' => 'Gallery'],
        'summary' => ['ar' => 'معرض صور', 'en' => 'Photo galleries'],
        'description' => ['ar' => 'وصف كامل', 'en' => "Full description\nSecond line"],
        'developer' => 'Qalam',
        'downloads' => 42,
        'url' => 'https://qalamcms.test/market/items/qalam-gallery',
        'homepage' => 'javascript:alert(1)',
        'screenshots' => ['https://qalamcms.test/market/items/qalam-gallery/screenshots/one.png', 'https://evil.example/track.png', 'http://qalamcms.test/insecure.png'],
        'version' => ['number' => '1.2.0', 'requires_qalam' => '>=0.3.0', 'requires_php' => '>=8.3'],
        'updated_at' => '2026-11-20T10:00:00+00:00',
        'history' => [
            ['version' => '1.2.0', 'changelog' => ['ar' => 'جديد', 'en' => 'New albums'], 'date' => '2026-11-20'],
            ['version' => '1.1.0', 'changelog' => 'Older fix', 'date' => '2026-10-01'],
        ],
    ], $overrides);
}

it('keeps only safe values from the remote item', function () {
    $details = MarketItemDetails::present(detailEntry(), '1.1.0', 'en');

    expect($details['screenshots'])->toBe(['https://qalamcms.test/market/items/qalam-gallery/screenshots/one.png'])
        ->and($details['homepage'])->toBe('')
        ->and($details['compatible'])->toBeTrue()
        ->and($details['history'][0])->toMatchArray(['version' => '1.2.0', 'text' => 'New albums', 'new' => true])
        ->and($details['history'][1]['new'])->toBeFalse()
        ->and(MarketItemDetails::present(detailEntry(['version' => ['number' => '2.0.0', 'requires_qalam' => '>=0.4.0']]), null)['compatible'])->toBeFalse();
});

it('opens the item details inside the admin with screenshots and changelog', function () {
    Http::fake(['qalamcms.test/api/v1/market/items/qalam-gallery' => Http::response(detailEntry())]);
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)
        ->call('openDetails', 'qalam-gallery', 'plugin')
        ->assertDispatched('open-modal', id: 'market-item')
        ->assertSee('Full description')
        ->assertSee('New albums')
        ->assertSee('one.png')
        ->assertDontSee('evil.example')
        ->assertSee(__('market.item.compatible'))
        ->call('closeDetails')
        ->assertSet('detailSlug', null);

    expect(Http::recorded(fn ($request) => str_contains($request->url(), '/items/qalam-gallery'))->count())->toBe(1);
});

it('ignores bad slugs and types the user may not manage', function () {
    Http::fake();
    $this->actingAs(User::factory()->role('editor')->create());

    expect(Marketplace::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)
        ->call('openDetails', '../etc', 'plugin')
        ->assertSet('detailSlug', null)
        ->call('openDetails', 'qalam-gallery', 'module')
        ->assertSet('detailSlug', null);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/items/'));
});

it('sends an anonymous site id with the update check and shows ratings and active sites', function () {
    Http::fake([
        'qalamcms.test/api/v1/market/updates' => Http::response(['updates' => [], 'deprecated' => [], 'withdrawn' => [], 'advisories' => []]),
        'qalamcms.test/api/v1/market/items/qalam-gallery' => Http::response(detailEntry(['installs' => 120, 'rating' => ['average' => 4.6, 'count' => 9]])),
        'qalamcms.test/api/v1/market/items*' => Http::response(['data' => [], 'meta' => []]),
    ]);

    app(\App\Marketplace\MarketCatalog::class)->updates();

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/updates')
        && $request['site'] === hash('sha256', 'qalam-market|'.app(\App\Core\System\InstallId::class)->get())
        && preg_match('/^[a-f0-9]{64}$/', $request['site']) === 1
        && ! str_contains($request->body(), 'example.com'));

    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Marketplace::class)
        ->call('openDetails', 'qalam-gallery', 'plugin')
        ->assertSee('4.6')
        ->assertSee(__('market.active_sites', ['count' => '120']));
});

it('sends the same anonymous site id from every install, local ones and the demo included', function () {
    $hash = \App\Marketplace\MarketClient::siteHash();

    config(['app.url' => 'http://localhost', 'qalam.demo.enabled' => true]);

    expect($hash)->toMatch('/^[a-f0-9]{64}$/')
        ->and(\App\Marketplace\MarketClient::siteHash())->toBe($hash)
        ->and(app(\App\Core\Settings\Settings::class)->get('site.install_id'))->toMatch('/^[0-9A-Z]{26}$/');
});

it('tells Qalam Market which installed items are switched on', function () {
    Http::fake(['qalamcms.test/api/v1/market/updates' => Http::response(['updates' => [], 'deprecated' => [], 'withdrawn' => [], 'advisories' => []])]);

    app(\App\Marketplace\MarketCatalog::class)->updates();

    $theme = app(\App\Themes\ThemeManager::class)->active()->slug;

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/updates')
        && in_array($theme, (array) $request['active'], true)
        && array_diff((array) $request['active'], array_keys((array) $request['installed'])) === []
        && count((array) $request['active']) < count((array) $request['installed']));
});
