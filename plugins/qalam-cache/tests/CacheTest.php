<?php

use App\Core\Cache\PageCache;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamCache\Config;
use QalamCache\Filament\CachePage;
use QalamCache\Plugin;
use QalamCache\Store;
use QalamCache\Warmer;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-cache'))->toBe([]);
    app(PageCache::class)->flush();
    Cache::forget(Warmer::QUEUE);
});

afterEach(fn () => app(PageCache::class)->flush());

it('skips excluded paths when caching', function () {
    $post = Post::factory()->published()->create(['slug' => 'secret-offer']);
    Config::save(['exclude' => "/blog/secret-*\n"]);

    $this->get('/blog/secret-offer')->assertOk()->assertHeaderMissing('X-Qalam-Cache');
    $this->get('/')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');

    expect(Store::isCached(url('/')))->toBeTrue()->and(Store::stats()['count'])->toBe(1);
    expect(Store::purgeUrl(url('/')))->toBeTrue()->and(Store::isCached(url('/')))->toBeFalse();
});

it('warms sitemap pages in batches', function () {
    Post::factory()->published()->count(3)->create();

    $count = Warmer::enqueueAll();
    expect($count)->toBeGreaterThanOrEqual(4)->and(Warmer::queue())->toContain(url('/'));

    expect(Warmer::tick(2))->toBe(2)->and(count(Warmer::queue()))->toBe($count - 2);
    expect(Store::isCached(url('/')))->toBeTrue();

    Warmer::tick(50);
    expect(Warmer::queue())->toBe([])->and(Store::stats()['count'])->toBeGreaterThanOrEqual(4);
});

it('purges Cloudflare when content changes and leaves warming the affected pages to Qalam', function () {
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true, 'result' => ['name' => 'example.com']])]);
    Config::save(['cloudflare' => true, 'cf_zone' => str_repeat('a', 32), 'cf_token' => 'token']);

    $post = Post::factory()->published()->create(['slug' => 'news']);

    // The purge runs after the response, not while the post is being saved.
    Http::assertNothingSent();
    app()->terminate();

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/zones/'.str_repeat('a', 32).'/purge_cache')
        && in_array(url('/blog/news'), $request['files'] ?? [], true)
        && $request->hasHeader('Authorization', 'Bearer token'));
    expect(Cache::get(Plugin::REBUILD))->toBeNull()
        ->and(\App\Core\Cache\PageWarmer::queue())->toContain(url('/blog/news'));
});

it('keeps the saved Cloudflare token when the field is left empty', function () {
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true, 'result' => ['name' => 'example.com']])]);
    Config::save(['cloudflare' => true, 'cf_zone' => str_repeat('b', 32), 'cf_token' => 'secret-token']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CachePage::class)
        ->assertSet('data.cf_token', '')
        ->set('data.warm_per_minute', 20)
        ->call('save')
        ->assertHasNoFormErrors()
        ->call('testCloudflare');

    expect(Config::get())->cf_token->toBe('secret-token')->warm_per_minute->toEqual(20);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/zones/'.str_repeat('b', 32)));
});

it('queues every sitemap URL for warming again after the cache store is cleared', function () {
    Post::factory()->page()->published()->count(2)->create();
    Warmer::enqueue([url('/old-queued-page')]);

    // "Clear all caches" runs cache:clear, which also empties the warm-up queue.
    $this->artisan('cache:clear')->assertSuccessful();

    expect(Warmer::queue())->toBe([])
        ->and(Cache::get(Plugin::REBUILD))->toBeTrue();

    // The every-minute warm job turns the flag into a full sitemap queue (and warms the first batch).
    Config::save(['warm_per_minute' => 1]);
    $warm = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event) => $event->description === 'qalam-cache:warm');
    expect($warm)->not->toBeNull();
    $warm->run(app());

    expect(Cache::get(Plugin::REBUILD))->toBeNull()
        ->and(count(Warmer::queue()))->toBeGreaterThanOrEqual(2)
        ->and(Warmer::queue())->not->toContain(url('/old-queued-page'));
});

it('purges the category, tag and listing pages of a changed post', function () {
    $category = \App\Models\Category::query()->create(['name' => 'أخبار', 'slug' => 'news']);
    $tag = \App\Models\Tag::query()->create(['name' => 'تقنية', 'slug' => 'tech']);
    $post = Post::factory()->published()->create(['slug' => 'launch']);
    $post->categories()->attach($category);
    $post->tags()->attach($tag);

    $urls = app(PluginManager::class)->instance('qalam-cache')->purgeUrls($post->fresh());

    expect($urls)->toContain(url('/blog/launch'))->toContain(url('/category/news'))->toContain(url('/tag/tech'))
        ->toContain(url('/'))->toContain(url('/feed'))->toContain(url('/sitemap.xml'));
});

it('continues warming where it left off instead of restarting the queue', function () {
    Post::factory()->published()->count(3)->create();
    Config::save(['auto_warm' => true]);
    Warmer::enqueue([url('/blog/waiting-1'), url('/blog/waiting-2')]);

    $rewarm = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event) => $event->description === 'qalam-cache:rewarm');
    $rewarm->run(app());

    // the hourly job leaves a busy queue alone
    expect(Warmer::queue())->toBe([url('/blog/waiting-1'), url('/blog/waiting-2')]);

    // a rebuild keeps waiting URLs first and appends the rest
    $count = Warmer::enqueueAll();
    expect(array_slice(Warmer::queue(), 0, 2))->toBe([url('/blog/waiting-1'), url('/blog/waiting-2')])
        ->and($count)->toBeGreaterThanOrEqual(6);

    Cache::forget(Warmer::QUEUE);
    $rewarm->run(app());
    expect(Warmer::queue())->toContain(url('/'));
});

it('queues the admin "Warm" action for the scheduler instead of rendering pages in the admin request', function () {
    Post::factory()->published()->count(2)->create();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CachePage::class)->callAction('warm');

    expect(Warmer::queue())->toContain(url('/'))
        ->and(Store::isCached(url('/')))->toBeFalse();
});
