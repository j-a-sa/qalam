<?php

use App\Core\Business\AmountInWords;
use App\Core\Business\VatCalculator;
use App\Core\Business\ZatcaTlv;
use App\Plugins\PluginManager;
use App\Support\Locales;

it('writes amounts in Arabic and English words', function () {
    expect(AmountInWords::arabic(150050))->toBe('فقط ألف وخمسمائة ريال سعودي وخمسون هللة لا غير')
        ->and(AmountInWords::english(150050))->toBe('One thousand five hundred Saudi Riyals and fifty Halalas only');
});

it('encodes ZATCA QR fields and refuses values over 255 bytes', function () {
    $payload = ZatcaTlv::phase1('شركة', '300000000000003', '2026-12-01T10:00:00Z', '115.00', '15.00');

    expect(ZatcaTlv::decode($payload))->toBe([1 => 'شركة', 2 => '300000000000003', 3 => '2026-12-01T10:00:00Z', 4 => '115.00', 5 => '15.00'])
        ->and(fn () => ZatcaTlv::encode([1 => str_repeat('a', 256)]))->toThrow(InvalidArgumentException::class);
});

it('works out VAT once per rate from the summed lines', function () {
    $document = VatCalculator::document([
        ['quantity' => 1, 'unit_price' => '0.33', 'tax_category' => 'S'],
        ['quantity' => 1, 'unit_price' => '0.33', 'tax_category' => 'S'],
        ['quantity' => 1, 'unit_price' => '0.33', 'tax_category' => 'S'],
    ], 15, false);

    expect($document['subtotal'])->toBe(99)
        ->and($document['vat'])->toBe(15)
        ->and(array_sum(array_column($document['lines'], 'vat')))->toBe(15);
});

it('shares one site-language helper', function () {
    expect(Locales::default())->toBe('ar')
        ->and(array_key_first(Locales::editable()))->toBe('ar')
        ->and(Locales::exists('en'))->toBeTrue();
});

it('links every active plugin to where its settings are edited', function () {
    $plugins = app(PluginManager::class);
    expect($plugins->activate('hello-qalam'))->toBe([]);
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());

    expect($plugins->settingsUrl($plugins->manifest('hello-qalam')))->toContain('plugins/settings');
});

it('checks the version of a required plugin and refuses to switch off a plugin others need', function () {
    $plugins = app(PluginManager::class);
    expect($plugins->activate('hello-qalam'))->toBe([]);
    $tooNew = \Tests\Support\PluginFixture::make('', ['requires' => ['plugins' => ['hello-qalam:>=99.0.0']]]);
    $fine = \Tests\Support\PluginFixture::make('', ['name' => 'Needs Hello', 'requires' => ['plugins' => ['hello-qalam:>=1.0.0']]]);
    $plugins->refresh();

    expect(PluginManager::dependency('hello-qalam:>=1.0.0'))->toBe(['hello-qalam', '>=1.0.0'])
        ->and(PluginManager::dependency('hello-qalam'))->toBe(['hello-qalam', null])
        ->and(implode(' ', $plugins->activate($tooNew)))->toContain('99.0.0')
        ->and($plugins->activate($fine))->toBe([])
        ->and($plugins->dependents('hello-qalam'))->toBe(['Needs Hello']);

    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    \Livewire\Livewire::test(\App\Filament\Pages\Plugins\ManagePlugins::class)->call('deactivate', 'hello-qalam');

    expect($plugins->isActive('hello-qalam'))->toBeTrue();
    \Tests\Support\PluginFixture::cleanup();
});

it('splits a large sitemap into an index of files and lists tags', function () {
    $tag = \App\Models\Tag::query()->create(['name' => 'وسم', 'slug' => 'wasm', 'locale' => 'ar']);
    \App\Models\Post::factory()->published()->create()->tags()->attach($tag);
    $this->get('/sitemap.xml')->assertOk()->assertSee('/tag/wasm', false)->assertSee('<urlset', false);
    $this->get('/sitemap-1.xml')->assertNotFound();

    \App\Models\Post::factory()->count(2)->published()->create();
    config(['qalam.sitemap_per_file' => 2]);
    app(\App\Core\Cache\PageCache::class)->flush();

    $this->get('/sitemap.xml')->assertOk()->assertSee('<sitemapindex', false)->assertSee('/sitemap-site.xml', false)->assertSee('/sitemap-2.xml', false);
    $this->get('/sitemap-site.xml')->assertOk()->assertSee('/tag/wasm', false);
    $this->get('/sitemap-1.xml')->assertOk()->assertSee('<urlset', false);
    $this->get('/sitemap-3.xml')->assertNotFound();
    expect(count(app(\App\Http\Controllers\SeoController::class)->sitemapFiles()))->toBe(3);
});
