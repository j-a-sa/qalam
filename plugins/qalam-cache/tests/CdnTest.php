<?php

use App\Core\Cache\PageCache;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamCache\Cdn;
use QalamCache\Config;
use QalamCache\Filament\CachePage;
use QalamCache\Store;
use QalamCache\Warmer;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-cache'))->toBe([]);
    app(PageCache::class)->flush();
    Cache::forget(Warmer::QUEUE);
    $this->uploadsUrl = config('filesystems.disks.uploads.url');
});

afterEach(function () {
    config(['filesystems.disks.uploads.url' => $this->uploadsUrl]);
    Storage::forgetDisk('uploads');
    app(PageCache::class)->flush();
});

function cdnConfig(array $overrides = []): array
{
    return array_replace(Config::defaults(), ['cdn_enabled' => true, 'cdn_url' => 'https://cdn.example.net', 'cdn_assets' => ['uploads', 'theme']], $overrides);
}

it('accepts only https CDN addresses on another host without a query or fragment', function () {
    foreach (['https://cdn.example.net', 'https://cdn.example.net/site', 'https://CDN.Example.net:8443/a/b', 'https://example.com.cdn.net'] as $url) {
        expect(Cdn::validUrl($url))->toBeTrue($url);
    }

    foreach (['', 'http://cdn.example.net', 'https://cdn.example.net/?a=1', 'https://cdn.example.net/#x', 'https://user@cdn.example.net', 'https://example.com', 'https://EXAMPLE.com/cdn', 'https://localhost', '//cdn.example.net', 'javascript:alert(1)', 'https://cdn.example.net/a b', "https://cdn.example.net\n"] as $url) {
        expect(Cdn::validUrl($url))->toBeFalse($url);
    }

    expect(Cdn::base(cdnConfig(['cdn_url' => 'https://cdn.example.net/'])))->toBe('https://cdn.example.net')
        ->and(Cdn::base(cdnConfig(['cdn_enabled' => false])))->toBeNull()
        ->and(Cdn::base(cdnConfig(['cdn_url' => 'http://cdn.example.net'])))->toBeNull()
        ->and(Cdn::base(cdnConfig(['cdn_assets' => []])))->toBeNull();
});

it('leaves the HTML unchanged when the CDN is off', function () {
    $html = '<img src="/uploads/a.jpg"><link rel="stylesheet" href="https://example.com/themes/t/style.css">';

    expect(Cdn::html($html, cdnConfig(['cdn_enabled' => false])))->toBe($html)
        ->and(Cdn::html($html, cdnConfig(['cdn_assets' => []])))->toBe($html)
        ->and(Cdn::html($html, Config::defaults()))->toBe($html)
        ->and(Cdn::preconnect("<meta>\n", cdnConfig(['cdn_enabled' => false])))->toBe("<meta>\n");
});

it('rewrites same-origin media and theme asset addresses to the CDN and keeps the rest of the HTML as written', function () {
    $html = <<<'HTML'
<!doctype html>
<html><head>
<link rel="stylesheet" href="https://example.com/themes/t/style.css?v=1.2&amp;x=1">
<link rel="preload" as="font" href="/themes/t/font.woff2" crossorigin>
<link rel="canonical" href="https://example.com/uploads/a.jpg">
<meta property="og:url" content="https://example.com/uploads/a.jpg">
<style>.hero{background:url('/uploads/hero.webp')} .x{background:url(/admin/x.png)}</style>
</head>
<body>
  <IMG SRC="https://example.com/uploads/2026/12/a.jpg" alt="a > b" srcset="/uploads/a-300.jpg 300w,https://example.com/uploads/a-600.jpg 600w, //example.com/uploads/a-900.jpg 900w">
  <picture><source type="image/webp" srcset='/uploads/a.webp'><img src=/uploads/b.png data-x="1"></picture>
  <video poster="http://example.com/uploads/p.jpg" src="/uploads/v.mp4"></video>
  <div style="background-image:url(&quot;/uploads/bg.jpg&quot;)">x</div>
</body></html>
HTML;

    $expected = <<<'HTML'
<!doctype html>
<html><head>
<link rel="stylesheet" href="https://cdn.example.net/themes/t/style.css?v=1.2&amp;x=1">
<link rel="preload" as="font" href="https://cdn.example.net/themes/t/font.woff2" crossorigin>
<link rel="canonical" href="https://example.com/uploads/a.jpg">
<meta property="og:url" content="https://example.com/uploads/a.jpg">
<style>.hero{background:url('https://cdn.example.net/uploads/hero.webp')} .x{background:url(/admin/x.png)}</style>
</head>
<body>
  <IMG SRC="https://cdn.example.net/uploads/2026/12/a.jpg" alt="a > b" srcset="https://cdn.example.net/uploads/a-300.jpg 300w,https://cdn.example.net/uploads/a-600.jpg 600w, https://cdn.example.net/uploads/a-900.jpg 900w">
  <picture><source type="image/webp" srcset='https://cdn.example.net/uploads/a.webp'><img src=https://cdn.example.net/uploads/b.png data-x="1"></picture>
  <video poster="https://cdn.example.net/uploads/p.jpg" src="https://cdn.example.net/uploads/v.mp4"></video>
  <div style="background-image:url(&quot;https://cdn.example.net/uploads/bg.jpg&quot;)">x</div>
</body></html>
HTML;

    expect(Cdn::html($html, cdnConfig()))->toBe($expected);
});

it('never rewrites links, forms, scripts, JSON-LD, other hosts or protected paths', function () {
    $html = <<<'HTML'
<a href="/uploads/file.pdf">file</a>
<a href="https://example.com/themes/t/style.css" style="color:red">t</a>
<form action="/uploads/up.php"><input name="q" value="/uploads/a.jpg"></form>
<script>var img = "/uploads/a.jpg"; var tag = '<img src="/uploads/b.jpg">';</script>
<script type="application/ld+json">{"image":"https://example.com/uploads/a.jpg"}</script>
<!-- <img src="/uploads/commented.jpg"> -->
<textarea><img src="/uploads/t.jpg"></textarea>
<img src="https://other.com/uploads/a.jpg">
<img src="https://example.com.evil.net/uploads/a.jpg">
<img src="uploads/relative.jpg">
<img src="/uploads/">
<img src="/uploads/../admin/x.png">
<img src="/admin/logo.png">
<img src="/qalam/logo.png">
<img src="/api/media/1.jpg">
<iframe src="/uploads/page.html"></iframe>
<link rel="alternate" href="/uploads/feed.xml">
<link rel="icon" href="/brand/favicon.svg">
<script src="/js/app.js"></script>
<img src="data:image/png;base64,AAAA">
HTML;

    expect(Cdn::html($html, cdnConfig()))->toBe($html);
});

it('rewrites core static files and script sources only when chosen', function () {
    $html = '<link rel="shortcut icon" href="/brand/favicon.svg"><script src="https://example.com/js/filament/app.js?v=1" defer></script><script>var x = "/js/a.js";</script>';

    expect(Cdn::html($html, cdnConfig(['cdn_assets' => ['static']])))
        ->toBe('<link rel="shortcut icon" href="https://cdn.example.net/brand/favicon.svg"><script src="https://cdn.example.net/js/filament/app.js?v=1" defer></script><script>var x = "/js/a.js";</script>');

    expect(Cdn::html('<img src="/uploads/a.jpg"><link rel="stylesheet" href="/themes/t/a.css">', cdnConfig(['cdn_assets' => ['theme']])))
        ->toBe('<img src="/uploads/a.jpg"><link rel="stylesheet" href="https://cdn.example.net/themes/t/a.css">');
});

it('keeps the CDN path and handles a site installed in a sub-folder', function () {
    config(['app.url' => 'https://example.com/blog']);

    expect(Cdn::html('<img src="/blog/uploads/a.jpg"><img src="/uploads/b.jpg"><img src="https://example.com/blog/themes/t/x.png">', cdnConfig(['cdn_url' => 'https://cdn.example.net/site'])))
        ->toBe('<img src="https://cdn.example.net/site/uploads/a.jpg"><img src="/uploads/b.jpg"><img src="https://cdn.example.net/site/themes/t/x.png">');
});

it('points the uploads disk at the CDN on public requests only', function () {
    Config::save(cdnConfig());
    $plugin = app(PluginManager::class)->instance('qalam-cache');

    Storage::disk('uploads')->url('a.jpg');
    $this->app->instance('request', Request::create('/admin/media'));
    $plugin->boot();
    expect(Storage::disk('uploads')->url('2026/a.jpg'))->toBe('https://example.com/uploads/2026/a.jpg');

    $this->app->instance('request', Request::create('/blog/news'));
    $plugin->boot();
    expect(Storage::disk('uploads')->url('2026/a.jpg'))->toBe('https://cdn.example.net/uploads/2026/a.jpg');

    config(['filesystems.disks.uploads.url' => $this->uploadsUrl]);
    Storage::forgetDisk('uploads');
    Config::save(['cdn_assets' => ['theme']]);
    $plugin->boot();
    expect(Storage::disk('uploads')->url('2026/a.jpg'))->toBe('https://example.com/uploads/2026/a.jpg');
});

it('rewrites theme pages and adds a preconnect hint when switched on', function () {
    $plain = $this->get('/')->assertOk()->getContent();
    expect($plain)->not->toContain('cdn.example.net')->toContain('https://example.com/themes/');

    Config::save(cdnConfig(['cdn_url' => 'https://cdn.example.net/']));
    $page = $this->get('/?cdn=1')->assertOk()->getContent();

    expect($page)->toContain('<link rel="preconnect" href="https://cdn.example.net">')
        ->toContain('https://cdn.example.net/themes/')
        ->not->toContain('href="https://example.com/themes/')
        ->not->toContain('src="https://example.com/themes/');
});

it('validates the CDN settings and rebuilds cached pages when they change', function () {
    $admin = User::factory()->role('admin')->create();
    $warm = function () use ($admin) {
        $this->app['auth']->forgetGuards();
        $this->get('/')->assertOk();
        $this->actingAs($admin);
    };
    $warm();
    expect(Store::isCached(url('/')))->toBeTrue();

    foreach (['http://cdn.example.net', 'https://example.com', 'https://cdn.example.net/?v=1', 'https://cdn.example.net/#a', 'not a url'] as $bad) {
        Livewire::test(CachePage::class)->set('data.cdn_enabled', true)->set('data.cdn_url', $bad)->call('save')->assertHasFormErrors(['cdn_url']);
    }

    Livewire::test(CachePage::class)->set('data.cdn_enabled', true)->set('data.cdn_url', '')->call('save')->assertHasFormErrors(['cdn_url' => 'required']);
    Livewire::test(CachePage::class)->set('data.cdn_enabled', true)->set('data.cdn_url', 'https://cdn.example.net')->set('data.cdn_assets', [])->call('save')->assertHasFormErrors(['cdn_assets']);
    expect(Config::get()['cdn_enabled'])->toBeFalse();

    $warm();
    expect(Store::isCached(url('/')))->toBeTrue();

    Livewire::test(CachePage::class)->set('data.cdn_enabled', true)->set('data.cdn_url', ' https://cdn.example.net/ ')->call('save')->assertHasNoFormErrors();
    expect(Config::get())->cdn_enabled->toBeTrue()->cdn_url->toBe('https://cdn.example.net')->cdn_assets->toBe(['uploads', 'theme'])
        ->and(Store::isCached(url('/')))->toBeFalse();

    $warm();
    Livewire::test(CachePage::class)->set('data.cdn_assets', ['uploads', 'theme', 'static'])->call('save')->assertHasNoFormErrors();
    expect(Store::isCached(url('/')))->toBeFalse();

    $warm();
    Livewire::test(CachePage::class)->set('data.cdn_enabled', false)->call('save')->assertHasNoFormErrors();
    expect(Store::isCached(url('/')))->toBeFalse()->and(Config::get()['cdn_enabled'])->toBeFalse();
});

it('tests the CDN by comparing a theme file with what the CDN returns', function () {
    $this->get('/')->assertOk();
    $file = Cdn::sampleFile();
    expect($file)->not->toBeNull()->and(is_file(public_path($file)))->toBeTrue();
    $body = file_get_contents(public_path($file));

    $reply = [$body, 200];
    Http::fake(['cdn.example.net/*' => function () use (&$reply) {
        return Http::response(...$reply);
    }]);
    Config::save(cdnConfig());
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CachePage::class)->call('testCdn')->assertNotified(__('qalam-cache::messages.cdn_ok'));
    Http::assertSent(fn ($request) => $request->url() === 'https://cdn.example.net/'.$file);

    $reply = ['short', 200];
    expect(Cdn::test(cdnConfig()))->ok->toBeFalse()->remote->toBe(5)->local->toBe(strlen($body));

    $reply = [$body, 404];
    Livewire::test(CachePage::class)->call('testCdn')->assertNotified(__('qalam-cache::messages.cdn_bad'));

    expect(Cdn::test(cdnConfig(['cdn_enabled' => false])))->ok->toBeFalse()->url->toBeNull();
});
