<?php

use App\Core\Business\VatCalculator;
use App\Core\Cache\PageCacheServer;
use App\Filament\Resources\Media\Pages\CreateMedia;
use App\Models\Media;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('refuses another user\'s file in the current upload folder on the media create form', function () {
    Storage::fake('uploads');
    $path = now()->format('Y/m').'/someone-elses.jpg';
    Storage::disk('uploads')->put($path, 'keep me');
    $this->actingAs(User::factory()->role('author')->create());

    Livewire::test(CreateMedia::class)
        ->set('data.path', ['x' => $path])
        ->call('create')
        ->assertHasFormErrors(['path']);

    expect(Storage::disk('uploads')->exists($path))->toBeTrue()
        ->and(Media::query()->count())->toBe(0);
});

it('accepts a file the same user uploaded recently, and only that one', function () {
    $this->actingAs(User::factory()->role('author')->create());
    $this->startSession();

    AppServiceProvider::rememberUpload('uploads', 'sections/2026/12/mine.jpg');

    expect(AppServiceProvider::uploadedByUser('uploads', 'sections/2026/12/mine.jpg'))->toBeTrue()
        ->and(AppServiceProvider::uploadedByUser('local', 'sections/2026/12/mine.jpg'))->toBeFalse()
        ->and(AppServiceProvider::uploadedByUser('uploads', 'sections/2026/12/other.jpg'))->toBeFalse()
        ->and(AppServiceProvider::uploadedByUser('uploads', 'sections/2026/12/../12/mine.jpg'))->toBeFalse();

    session()->flush();
    expect(AppServiceProvider::uploadedByUser('uploads', 'sections/2026/12/mine.jpg'))->toBeTrue();

    $this->actingAs(User::factory()->role('author')->create());
    expect(AppServiceProvider::uploadedByUser('uploads', 'sections/2026/12/mine.jpg'))->toBeFalse();
});

it('keeps the price shown when prices include VAT, with the difference as rounding', function () {
    $document = VatCalculator::document([['quantity' => 1, 'unit_price' => '10.00', 'tax_category' => 'S']], 15, true);

    expect($document['subtotal'])->toBe(870)
        ->and($document['vat'])->toBe(131)
        ->and($document['total'])->toBe(1001)
        ->and($document['rounding'])->toBe(-1)
        ->and($document['payable'])->toBe(1000);

    $exclusive = VatCalculator::document([['quantity' => 1, 'unit_price' => '10.00', 'tax_category' => 'S']], 15, false);

    expect($exclusive['rounding'])->toBe(0)
        ->and($exclusive['payable'])->toBe($exclusive['total'])
        ->and($exclusive['payable'])->toBe(1150);
});

it('needs no rounding when an inclusive price splits evenly', function () {
    $document = VatCalculator::document([
        ['quantity' => 2, 'unit_price' => '115', 'tax_category' => 'S'],
        ['quantity' => 1, 'unit_price' => '50', 'tax_category' => 'Z'],
    ], 15, true);

    expect($document['rounding'])->toBe(0)
        ->and($document['payable'])->toBe(28000);
});

it('answers 304 for the exact time and ETag the browser was given', function () {
    $etag = PageCacheServer::etag(1000, 512);

    expect(PageCacheServer::notModified(gmdate('D, d M Y H:i:s', 1000).' GMT', 1000))->toBeTrue()
        ->and(PageCacheServer::notModified(gmdate('D, d M Y H:i:s', 999).' GMT', 1000))->toBeFalse()
        ->and(PageCacheServer::notModified(null, 1000, $etag, $etag))->toBeTrue()
        ->and(PageCacheServer::notModified(null, 1000, '"x", '.$etag, $etag))->toBeTrue()
        ->and(PageCacheServer::notModified(gmdate('D, d M Y H:i:s', 2000).' GMT', 1000, PageCacheServer::etag(1000, 513), $etag))->toBeFalse();
});

it('does not offer an autosave typed over an older version of the post', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $post = \App\Models\Post::factory()->published()->create(['title' => 'الأصل']);

    \Livewire\Livewire::test(\App\Filament\Resources\Posts\Pages\EditPost::class, ['record' => $post->getKey()])
        ->set('data.title', 'نص من نافذة قديمة')
        ->call('autosaveDraft');

    $this->travel(1)->minutes();
    $post->update(['title' => 'حفظ زميل أحدث']);
    $this->travel(1)->minutes();
    \App\Models\PostAutosave::query()->where('post_id', $post->id)->update(['updated_at' => now()]);

    \Livewire\Livewire::test(\App\Filament\Resources\Posts\Pages\EditPost::class, ['record' => $post->getKey()])
        ->assertSet('hasAutosave', false);
});

it('accepts a stored path only from the field\'s own value or a JSON block, not from another text column', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('private/other.pdf', 'x');
    Storage::disk('uploads')->put('2026/12/cover.jpg', 'x');
    $post = \App\Models\Post::factory()->create(['title' => 'private/other.pdf', 'excerpt' => '2026/12/cover.jpg', 'content' => ['type' => 'doc', 'content' => []]]);
    $disk = Storage::disk('uploads');

    expect(AppServiceProvider::storedOnRecord('private/other.pdf', $post->fresh(), $disk))->toBeFalse()
        ->and(AppServiceProvider::storedOnRecord('private/other.pdf', $post->fresh(), $disk, 'excerpt'))->toBeFalse()
        ->and(AppServiceProvider::storedOnRecord('2026/12/cover.jpg', $post->fresh(), $disk, 'excerpt'))->toBeTrue();
});

it('stores only the plain spelling of an address in the page cache', function () {
    expect(\App\Core\Cache\PageCache::isCanonicalPath('/blog/about'))->toBeTrue()
        ->and(\App\Core\Cache\PageCache::isCanonicalPath('/'))->toBeTrue()
        ->and(\App\Core\Cache\PageCache::isCanonicalPath('/blog/'.rawurlencode('مقال-جديد').'?page=2'))->toBeTrue()
        ->and(\App\Core\Cache\PageCache::isCanonicalPath('/blog/ABOUT'))->toBeFalse()
        ->and(\App\Core\Cache\PageCache::isCanonicalPath('/blog/%61bout'))->toBeFalse()
        ->and(\App\Core\Cache\PageCache::isCanonicalPath('/blog/'.strtolower(rawurlencode('مقال'))))->toBeFalse();
});

it('writes amounts in the business currency, with a minus sign and digits for huge amounts', function () {
    expect(\App\Core\Business\AmountInWords::arabic(150050))->toBe('فقط ألف وخمسمائة ريال سعودي وخمسون هللة لا غير')
        ->and(\App\Core\Business\AmountInWords::arabic(1000, 'AED'))->toBe('فقط عشرة درهم إماراتي لا غير')
        ->and(\App\Core\Business\AmountInWords::english(101, 'USD'))->toBe('One US Dollar and one Cent only')
        ->and(\App\Core\Business\AmountInWords::english(-500))->toBe('Minus five Saudi Riyals only')
        ->and(\App\Core\Business\AmountInWords::arabic(-500))->toStartWith('فقط سالب خمسة')
        ->and(\App\Core\Business\AmountInWords::english(100_000_000_000_000))->toBe('1,000,000,000,000 Saudi Riyals only');
});

it('formats money in the currency the business sets', function () {
    expect(\App\Core\Business\Currency::code())->toBe('SAR')
        ->and(\App\Core\Business\Currency::format(125050, 'ar'))->toBe('1,250.50 ر.س')
        ->and(\App\Core\Business\Currency::format(125000, 'en', null, true))->toBe('SAR 1,250');

    \App\Plugins\Hooks::filter('business.currency', fn () => 'aed');

    expect(\App\Core\Business\Currency::code())->toBe('AED')
        ->and(\App\Core\Business\Currency::format(100, 'en'))->toBe('AED 1.00')
        ->and(\App\Core\Business\Currency::symbol('ar'))->toBe('د.إ');

    \App\Plugins\Hooks::filter('business.currency', fn () => 'XYZ', 99);
    expect(\App\Core\Business\Currency::code())->toBe('SAR');
});

it('reads theme texts written per language', function () {
    $theme = new \App\Themes\Theme('demo', base_path('themes/qalam-default'), ['description' => ['ar' => 'وصف', 'en' => 'About'], 'notes' => 'ملاحظة']);

    expect($theme->text('description', 'en'))->toBe('About')
        ->and($theme->text('description', 'ar'))->toBe('وصف')
        ->and($theme->text('notes', 'en'))->toBe('ملاحظة')
        ->and($theme->text('missing'))->toBe('');
});
