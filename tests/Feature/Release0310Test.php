<?php

use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Plugins\SafeMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();
    $this->cache = app(PageCache::class);
    $this->cache->flush();
    $this->cached = fn (string $host, string $uri) => is_file(PageCacheServer::path(base_path(), PageCacheServer::key($host, $uri)));
});

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
    $this->cache->flush();
});

it('stores cached pages only for the site address and its www twin', function () {
    $this->get('/')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');
    $this->get('http://www.example.com/')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');
    $this->get('http://stranger.test/')->assertOk()->assertHeaderMissing('X-Qalam-Cache');

    expect(($this->cached)('stranger.test', '/'))->toBeFalse()
        ->and(($this->cached)('example.com', '/'))->toBeTrue()
        ->and(($this->cached)('www.example.com', '/'))->toBeTrue();
});

it('keeps the page cache when only an admin-side setting is saved', function () {
    $this->get('/')->assertOk();
    app(Settings::class)->set('updates.checked_at', now()->toIso8601String());
    app(Settings::class)->set('onboarding.dismissed', true);

    expect(($this->cached)('example.com', '/'))->toBeTrue();

    app(Settings::class)->setMany(['updates.dismissed' => '0.3.10', 'general.site_title' => 'جديد']);

    expect(($this->cached)('example.com', '/'))->toBeFalse()
        ->and(app(Settings::class)->get('general.site_title'))->toBe('جديد');
});

it('removes one address from the page cache', function () {
    $post = Post::factory()->published()->create();
    $uri = '/blog/'.rawurlencode($post->slug);
    $this->get($uri)->assertOk();
    $this->get('/')->assertOk();

    $this->cache->forget($uri);

    expect(($this->cached)('example.com', $uri))->toBeFalse()
        ->and(($this->cached)('example.com', '/'))->toBeTrue();
});

it('caches the sitemap and feed until the page cache is emptied', function () {
    $this->get('/sitemap.xml')->assertOk();
    $this->get('/feed')->assertOk();

    $post = Post::withoutEvents(fn () => Post::factory()->published()->create(['title' => 'مقالة صامتة', 'slug' => 'silent-post']));

    $this->get('/sitemap.xml')->assertDontSee(rawurlencode($post->slug));
    $this->get('/feed')->assertDontSee('مقالة صامتة');
    $this->get('/sitemap.xml?x=1')->assertSee(rawurlencode($post->slug));
    $this->actingAs(User::factory()->role('admin')->create())->get('/feed')->assertSee('مقالة صامتة');
    auth()->logout();
    $this->get('/feed')->assertDontSee('مقالة صامتة');

    $this->cache->flush();

    $this->get('/sitemap.xml')->assertSee(rawurlencode($post->slug));
    $this->get('/feed')->assertSee('مقالة صامتة');
});

it('keeps a plugin whose clean-up failed instead of deleting it', function () {
    $slug = PluginFixture::make('public function uninstall(): void { throw new \RuntimeException("tables are locked"); }');
    $plugins = app(PluginManager::class);
    $plugins->refresh();
    expect($plugins->activate($slug))->toBe([]);

    expect(fn () => $plugins->uninstall($slug))->toThrow(RuntimeException::class, 'tables are locked');

    expect(is_dir(base_path('plugins/'.$slug)))->toBeTrue()
        ->and(PluginRecord::query()->where('slug', $slug)->value('status'))->toBe(PluginRecord::FAILED);
});

it('reuses the parsed plugin list until a plugin folder changes', function () {
    $plugins = app(PluginManager::class);
    $plugins->refresh();
    $before = array_keys($plugins->manifests());

    expect(Cache::get('qalam.plugin-manifests'))->toBeArray();

    $slug = PluginFixture::make();
    $fresh = new PluginManager(app(SafeMode::class), app(\App\Plugins\HookRegistry::class));

    expect(array_keys($fresh->manifests()))->toContain($slug)
        ->and(array_diff($before, array_keys($fresh->manifests())))->toBe([]);
});

it('runs on defaults without caching the page when settings cannot be read', function () {
    $this->mock(\App\Core\Cache\ObjectCache::class, fn ($mock) => $mock->shouldReceive('remember')->andThrow(new RuntimeException('database gone')));
    $settings = new Settings;

    expect($settings->get('general.site_title', 'fallback'))->toBe('fallback')
        ->and(request()->attributes->get('qalam.no_cache'))->toBeTrue();
});

it('gives the business permissions to administrators only', function () {
    $admin = User::factory()->role('admin')->create();
    $editor = User::factory()->role('editor')->create();

    foreach (['sales.manage', 'customers.manage', 'newsletter.send'] as $permission) {
        expect($admin->can($permission))->toBeTrue()
            ->and($editor->can($permission))->toBeFalse();
    }
});

it('indexes posts for the scheduled-publish check', function () {
    expect(collect(Schema::getIndexes('posts'))->pluck('columns')->all())->toContain(['status', 'published_at']);
});
