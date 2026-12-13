<?php

use App\Core\Cache\ObjectCache;
use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Core\Cache\PageWarmer;
use App\Core\Media\ImageProcessor;
use App\Core\Media\ResponsiveImages;
use App\Http\Middleware\CacheBypassCookies;
use App\Jobs\ProcessImage;
use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Themes\Fragments;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

afterEach(function () {
    app(PageCache::class)->flush();
    Cache::forget(PageWarmer::QUEUE);
});

function uploadJpeg(int $width, int $height, string $path = '2026/12/photo.jpg'): Media
{
    $image = imagecreatetruecolor($width, $height);

    for ($x = 0; $x < $width; $x += 40) {
        imagefilledrectangle($image, $x, 0, $x + 20, $height, imagecolorallocate($image, ($x * 7) % 255, ($x * 3) % 255, 120));
    }

    ob_start();
    imagejpeg($image, null, 95);
    Storage::disk('uploads')->put($path, ob_get_clean());

    return Media::query()->create([
        'disk' => 'uploads', 'path' => $path, 'filename' => basename($path), 'original_name' => basename($path),
        'mime' => 'image/jpeg', 'size' => Storage::disk('uploads')->size($path),
    ])->fresh();
}

it('keeps object cache entries until their group is forgotten', function () {
    $cache = app(ObjectCache::class);
    $built = 0;
    $build = function () use (&$built) {
        $built++;

        return ['menu' => $built];
    };

    expect($cache->remember('menus', ['main', 'ar'], 60, $build))->toBe(['menu' => 1])
        ->and($cache->remember('menus', ['main', 'ar'], 60, $build))->toBe(['menu' => 1])
        ->and($cache->remember('menus', ['main', 'en'], 60, $build))->toBe(['menu' => 2]);

    $cache->forget('menus');

    expect($cache->remember('menus', ['main', 'ar'], 60, $build))->toBe(['menu' => 3])
        ->and(ObjectCache::driver())->toBeIn(['redis', 'apcu', 'file', 'array']);
});

it('retires menu and term entries when the page cache is flushed, but keeps settings', function () {
    $cache = app(ObjectCache::class);
    $settings = $cache->version('settings');
    $menus = $cache->remember('menus', 'x', 60, fn () => 'old');

    Category::query()->create(['name' => 'أخبار', 'slug' => 'news']);

    expect($cache->remember('menus', 'x', 60, fn () => 'new'))->toBe('new')
        ->and($cache->version('settings'))->toBe($settings)
        ->and($menus)->toBe('old');
});

it('builds values directly when the object store fails', function () {
    $cache = Mockery::mock(ObjectCache::class)->makePartial();
    $cache->shouldReceive('store')->andThrow(new RuntimeException('redis gone'));

    expect($cache->remember('settings', 'k', 60, fn () => 'built'))->toBe('built');
});

it('caches theme fragments for visitors only', function () {
    app()->instance('request', \Illuminate\Http\Request::create(url('/')));
    $renders = 0;
    $render = function () use (&$renders) {
        $renders++;

        return 'html-'.$renders;
    };

    expect(Fragments::remember('sidebar', 60, $render))->toBe('html-1')
        ->and(Fragments::remember('sidebar', 60, $render))->toBe('html-1');

    $this->actingAs(User::factory()->create());

    expect(Fragments::remember('sidebar', 60, $render))->toBe('html-2');
});

it('compiles the cache tag inside the theme sandbox', function () {
    $twig = app(\App\Themes\TwigFactory::class)->make(app(\App\Themes\ThemeManager::class)->active(), []);
    $template = $twig->createTemplate("{% cache 'box' 120 %}{{ value }}{% endcache %}");

    expect($template->render(['value' => 'first']))->toBe('first')
        ->and($template->render(['value' => 'second']))->toBe('first');
});

it('stores compressed copies and picks the best encoding the browser accepts', function () {
    Post::factory()->page()->published()->create(['slug' => 'about']);
    $this->get('/about')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');

    $html = collect(File::allFiles(PageCacheServer::directory(base_path())))->first(fn ($f) => $f->getExtension() === 'html')->getPathname();

    expect(is_file($html.'.gz'))->toBeTrue()
        ->and(gzdecode(file_get_contents($html.'.gz')))->toBe(file_get_contents($html))
        ->and(PageCacheServer::encoding('gzip, deflate', $html))->toBe('gzip')
        ->and(PageCacheServer::encoding('gzip;q=0, identity', $html))->toBeNull()
        ->and(PageCacheServer::encoding(null, $html))->toBeNull();

    if (function_exists('brotli_compress')) {
        expect(PageCacheServer::encoding('gzip, br', $html))->toBe('br');
    }

    expect(app(PageCache::class)->forgetUrl(url('/about')))->toBeTrue()
        ->and(array_filter(PageCacheServer::copies($html), 'is_file'))->toBe([]);
});

it('bypasses the page cache only for the signed-in and message cookies', function () {
    expect(PageCacheServer::isCacheable('GET', ['qalam_session' => 'x', 'XSRF-TOKEN' => 'y'], []))->toBeTrue()
        ->and(PageCacheServer::isCacheable('GET', [CacheBypassCookies::SIGNED_IN => '1'], []))->toBeFalse()
        ->and(PageCacheServer::isCacheable('GET', [CacheBypassCookies::MESSAGE => '1'], []))->toBeFalse()
        ->and(PageCacheServer::isCacheable('GET', ['remember_web_abc' => 'z'], []))->toBeFalse();
});

it('sets the signed-in cookie when a user signs in and clears it after', function () {
    $user = User::factory()->role('admin')->create();

    $this->actingAs($user)->get('/admin')->assertCookie(CacheBypassCookies::SIGNED_IN, '1', false);

    auth()->logout();

    $this->withUnencryptedCookie(CacheBypassCookies::SIGNED_IN, '1')->get('/')
        ->assertCookieExpired(CacheBypassCookies::SIGNED_IN);
});

it('queues only the pages that show a changed post for warming', function () {
    $category = Category::query()->create(['name' => 'أخبار', 'slug' => 'news']);
    Post::factory()->published()->create(['slug' => 'other']);
    Cache::forget(PageWarmer::QUEUE);

    $post = Post::factory()->published()->create(['slug' => 'launch']);
    $post->categories()->attach($category);
    $post->touch();

    expect(PageWarmer::queue())->toContain(url('/blog/launch'))->toContain(url('/category/news'))->toContain(url('/'))
        ->not->toContain(url('/blog/other'));

    expect(PageWarmer::tick(50))->toBeGreaterThanOrEqual(2)
        ->and(PageWarmer::queue())->toBe([])
        ->and(app(PageCache::class)->has(url('/blog/launch')))->toBeTrue();
});

it('makes a modern copy of the original and of every size', function () {
    Storage::fake('uploads');
    $media = uploadJpeg(1600, 1000);
    $type = ImageProcessor::modernType();

    if ($type === null) {
        expect($media->formats)->toBeNull();

        return;
    }

    expect($media->formats)->toHaveKey($type)
        ->and($media->formats[$type])->toHaveKey('original')
        ->and(Storage::disk('uploads')->exists($media->formats[$type]['original']))->toBeTrue()
        ->and(ResponsiveImages::sources($media))->toHaveKey($type);

    $paths = $media->storedPaths();
    $media->delete();

    foreach ($paths as $path) {
        expect(Storage::disk('uploads')->exists($path))->toBeFalse();
    }
});

it('wraps content images in picture with dimensions and keeps the lead image eager', function () {
    Storage::fake('uploads');
    $media = uploadJpeg(1600, 1000);
    $second = uploadJpeg(1600, 1000, '2026/12/second.jpg');

    $html = ResponsiveImages::apply('<img src="'.$media->url().'" alt="a"><img src="'.$second->url().'" alt="b">', true);

    expect($html)->toContain('fetchpriority="high"')
        ->and(substr_count($html, 'loading="lazy"'))->toBe(1)
        ->and(substr_count($html, 'decoding="async"'))->toBe(2)
        ->and($html)->toContain('width="1600" height="1000"');

    if (ImageProcessor::modernType()) {
        expect(substr_count($html, '<picture>'))->toBe(2)
            ->and($html)->toContain('<source type="'.ImageProcessor::modernType().'"');
    }
});

it('builds theme image markup with sizes, dimensions and priority', function () {
    Storage::fake('uploads');
    $image = \App\Themes\ViewData::image(uploadJpeg(1600, 1000));

    $lead = ResponsiveImages::tag($image, ['priority' => true, 'sizes' => '100vw']);
    $card = ResponsiveImages::tag($image, ['size' => 'medium']);

    expect($lead)->toContain('fetchpriority="high"')->toContain('sizes="100vw"')->not->toContain('loading=')
        ->and($card)->toContain('loading="lazy"')->toContain('width="768" height="480"');
});

it('sends large uploads to the queue when a real queue runs', function () {
    Storage::fake('uploads');
    Queue::fake();
    config(['queue.default' => 'database']);

    $media = uploadJpeg(4000, 2100);

    Queue::assertPushed(ProcessImage::class, fn ($job) => $job->mediaId === $media->id);
    expect($media->variants)->toBeNull()->and($media->width)->toBe(4000);

    (new ProcessImage($media->id))->handle(app(ImageProcessor::class));

    expect($media->fresh()->variants)->toHaveKey('large');
});

it('queues existing images without a modern copy in batches', function () {
    Storage::fake('uploads');
    Media::withoutEvents(fn () => uploadJpeg(300, 200));
    Queue::fake();

    $this->artisan('qalam:media:optimize', ['--json' => true])->assertSuccessful();

    Queue::assertPushed(ProcessImage::class, 1);
});

it('minifies theme files and joins declared bundles when the theme is published', function () {
    $dir = storage_path('framework/testing/theme-assets-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($dir.'/assets');
    File::put($dir.'/assets/base.css', "/* base */\nbody {\n  color : red;\n  content: \"a  b\";\n}\n");
    File::put($dir.'/assets/blog.css', ".post > p { margin: 0 ; }\n");
    File::put($dir.'/assets/app.js', "// setup\nconst a = 1\n\n  /* note */\nconsole.log(a)\n");
    File::put($dir.'/assets/critical.css', "header { display : flex; }\n");
    $theme = new \App\Themes\Theme('zz-assets-test', $dir, ['version' => '1.0.0', 'bundles' => ['site.css' => ['base.css', 'blog.css'], '../bad.css' => ['base.css']]]);
    $public = public_path('themes/zz-assets-test');

    try {
        File::copyDirectory($dir.'/assets', $public);
        \App\Themes\ThemeAssets::build($theme);

        expect(File::get($public.'/base.min.css'))->toBe('body{color : red;content: "a  b"}')
            ->and(File::get($public.'/site.css'))->toBe('body{color : red;content: "a  b"}.post>p{margin: 0}')
            ->and(File::get($public.'/app.min.js'))->toBe("const a = 1\nconsole.log(a)")
            ->and(\App\Themes\ThemeAssets::bundles($theme))->toBe(['site.css' => ['base.css', 'blog.css']])
            ->and(app(\App\Themes\ThemeManager::class)->assetUrl($theme, 'base.css'))->toContain('themes/zz-assets-test/base.min.css')
            ->and(app(\App\Themes\ThemeManager::class)->assetUrl($theme, 'site.css'))->toContain('themes/zz-assets-test/site.css');

        $head = \App\Themes\ThemeAssets::stylesheet($theme, 'https://example.com/site.css');
        $html = \App\Themes\ThemeAssets::inject('<head>'.\App\Themes\ThemeAssets::PRELOAD_MARKER.$head.'</head><body><p>x</p></body>');

        expect($head)->toBe('<style>header{display : flex}</style>')
            ->and($html)->toEndWith('<link rel="stylesheet" href="https://example.com/site.css"></body>');
    } finally {
        File::deleteDirectory($dir);
        File::deleteDirectory($public);
    }
});

it('preloads the main image in the head and sends preloads as a Link header', function () {
    Storage::fake('uploads');
    $media = uploadJpeg(1600, 1000);
    $post = Post::factory()->published()->create(['slug' => 'hero', 'featured_media_id' => $media->id]);

    $response = $this->get('/blog/hero')->assertOk();
    $link = (string) $response->headers->get('Link');
    $head = \Illuminate\Support\Str::before($response->getContent(), '</head>');

    expect($link)->toContain('rel=preload; as=style')->toContain('rel=preload; as=image')->toContain('fetchpriority="high"')
        ->and($head)->toContain('<link rel="preload" as="image"')
        ->and($head)->not->toContain(\App\Themes\ThemeAssets::PRELOAD_MARKER)
        ->and(substr_count($response->getContent(), 'fetchpriority="high"'))->toBe(2);
});

it('caches config, routes, views and events and undoes a failed step', function () {
    $ran = [];
    $exec = function (string $command) use (&$ran) {
        $ran[] = $command;

        if ($command === 'route:cache') {
            throw new RuntimeException('closure route');
        }
    };

    $result = \App\Core\System\AutoOptimizer::run($exec, fn () => true);

    expect($result['cached'])->toBe(['config', 'view', 'event'])
        ->and($result['failed'])->toHaveKey('route')
        ->and($ran)->toBe(['config:cache', 'route:cache', 'route:clear', 'view:cache', 'event:cache'])
        ->and($result['rolled_back'])->toBeFalse();
});

it('clears every new cache when the site does not start from them', function () {
    $ran = [];
    $result = \App\Core\System\AutoOptimizer::run(function (string $command) use (&$ran) {
        $ran[] = $command;
    }, fn () => false);

    expect($result['rolled_back'])->toBeTrue()
        ->and($result['cached'])->toBe([])
        ->and(array_slice($ran, 4))->toBe(['event:clear', 'view:clear', 'route:clear', 'config:clear']);
});

it('only optimizes automatically in production', function () {
    expect(\App\Core\System\AutoOptimizer::enabled())->toBeFalse();
});

it('gives the run after a response enough time and leaves an unlimited one alone', function () {
    $original = ini_get('max_execution_time');

    try {
        ini_set('max_execution_time', '30');
        \App\Core\System\AutoOptimizer::allowTime();
        $raised = ini_get('max_execution_time');

        ini_set('max_execution_time', '0');
        \App\Core\System\AutoOptimizer::allowTime();
        $unlimited = ini_get('max_execution_time');
    } finally {
        ini_set('max_execution_time', (string) $original);
    }

    expect($raised)->toBe('300')
        ->and($unlimited)->toBe('0')
        ->and(file_get_contents(app_path('Core/System/AutoOptimizer.php')))->toContain("PHP_SAPI !== 'cli-server'");
});

it('benchmarks the main pages and compares with an earlier version', function () {
    Post::factory()->published()->create(['slug' => 'bench']);
    $dir = storage_path(\App\Console\Commands\Qalam\BenchmarkCommand::DIRECTORY);
    File::deleteDirectory($dir);
    File::ensureDirectoryExists($dir);
    File::put($dir.'/0.0.1-20260101-000000.json', json_encode(['version' => '0.0.1', 'pages' => ['home' => ['warm' => ['ms' => 1000]]]]));

    try {
        $this->artisan('qalam:benchmark', ['--runs' => 1, '--json' => true])->assertSuccessful();

        $saved = collect(File::glob($dir.'/*.json'))->reject(fn ($f) => str_contains($f, '0.0.1-'))->first();
        $report = json_decode(File::get($saved), true);

        expect($report['version'])->toBe(config('qalam.version'))
            ->and($report['pages'])->toHaveKeys(['home', 'post', 'feed'])
            ->and($report['pages']['home']['cold']['queries'])->toBeGreaterThan(0)
            ->and($report['pages']['home']['cached'])->not->toBeNull();
    } finally {
        File::deleteDirectory($dir);
    }
});
