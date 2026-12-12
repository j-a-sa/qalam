<?php

use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Models\Post;
use App\Plugins\Hooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    $this->cache = app(PageCache::class);
    $this->cache->flush();
    $this->dir = PageCacheServer::directory(base_path());
});

afterEach(function () {
    $this->cache->flush();
    @unlink($this->dir.'.generation');
});

it('changes the cache generation on every flush', function () {
    $before = $this->cache->generation();
    $this->cache->flush();

    expect($this->cache->generation())->not->toBe($before)->not->toBe('');
});

it('does not cache a page that was rendering while the cache was flushed', function () {
    Post::factory()->create(['status' => Post::PUBLISHED, 'title' => 'محتوى قديم']);

    // Something changes mid-render (e.g. a members-only rule is saved), which flushes the cache.
    $flushed = false;
    Hooks::filter('theme.context', function (array $context) use (&$flushed) {
        if (! $flushed) {
            $flushed = true;
            app(PageCache::class)->flush();
        }

        return $context;
    });

    $this->get('/')->assertOk();

    expect($flushed)->toBeTrue()
        ->and(is_dir($this->dir) ? File::allFiles($this->dir) : [])->toBe([]);

    // The next, clean render is cached as usual.
    $this->get('/')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');
    expect(collect(File::allFiles($this->dir))->filter(fn ($f) => $f->getExtension() === 'html'))->toHaveCount(1);
});

it('skips a store whose generation is out of date', function () {
    $request = Request::create('http://localhost/some-page');
    $response = new Response('<html>old</html>', 200, ['Content-Type' => 'text/html']);

    $stale = $this->cache->generation();
    $this->cache->flush();
    $this->cache->store($request, $response, $stale);

    $cached = fn (Request $request) => is_file(PageCacheServer::path(base_path(), PageCacheServer::key($request->getHttpHost(), $request->getRequestUri())));

    expect($cached($request))->toBeFalse();

    $this->cache->store($request, $response, $this->cache->generation());
    expect($cached($request))->toBeTrue();
});
