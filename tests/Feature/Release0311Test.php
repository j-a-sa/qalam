<?php

use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Core\Media\ResponsiveImages;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Plugins\HookRegistry;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Plugins\PreviousVersions;
use App\Plugins\SafeMode;
use App\Support\SiteHealth;
use App\Themes\ThemeManager;
use App\Themes\TwigFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();
    app(PageCache::class)->flush();
});

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
    app(PageCache::class)->flush();
    File::deleteDirectory(storage_path('app/qalam/previous'));
    File::deleteDirectory(base_path('plugins/not-a-plugin'));
});

it('lists every posts column for listings except the large ones listings never show', function () {
    $columns = array_values(array_diff(Schema::getColumnListing('posts'), ['content', 'search_text', 'search_index', 'custom_code']));

    expect(array_diff($columns, Post::LISTING_COLUMNS))->toBe([])
        ->and(array_diff(Post::LISTING_COLUMNS, $columns))->toBe([]);

    Post::factory()->published()->create(['title' => 'في القائمة']);
    $this->get('/')->assertOk()->assertSee('في القائمة');
    $this->get('/feed')->assertOk()->assertSee('في القائمة');
});

it('answers 304 when the browser copy of a cached page is current', function () {
    expect(PageCacheServer::notModified(gmdate('D, d M Y H:i:s', 2000).' GMT', 1000))->toBeTrue()
        ->and(PageCacheServer::notModified(gmdate('D, d M Y H:i:s', 500).' GMT', 1000))->toBeFalse()
        ->and(PageCacheServer::notModified(null, 1000))->toBeFalse()
        ->and(PageCacheServer::notModified('not a date', 1000))->toBeFalse();
});

it('sends a baseline content security policy', function () {
    $this->get('/')->assertOk()->assertHeader('Content-Security-Policy', SecurityHeaders::BASELINE_CSP);
});

it('adds srcset, dimensions and lazy loading to post images that have resized copies', function () {
    $media = Media::withoutEvents(fn () => Media::query()->create([
        'disk' => 'uploads', 'path' => '2026/11/photo.jpg', 'filename' => 'photo.jpg', 'original_name' => 'photo.jpg',
        'mime' => 'image/jpeg', 'size' => 1000, 'width' => 2400, 'height' => 1600,
        'variants' => ['medium' => ['path' => '2026/11/photo-medium.jpg', 'width' => 768, 'height' => 512], 'large' => ['path' => '2026/11/photo-large.jpg', 'width' => 1536, 'height' => 1024]],
    ]));

    $html = ResponsiveImages::apply('<p><img src="'.$media->url().'" alt="x"></p><img src="https://elsewhere.test/a.jpg">');

    expect($html)->toContain('srcset="'.$media->url('medium').' 768w, '.$media->url('large').' 1536w, '.$media->url().' 2400w"')
        ->toContain('loading="lazy"')
        ->toContain('width="2400" height="1600"')
        ->toContain('<img decoding="async" loading="lazy" src="https://elsewhere.test/a.jpg">')
        ->not->toContain('<picture>');
});

it('refuses to go back to a plugin version that does not know newer database changes', function () {
    $migration = '2026_12_09_000000_add_fixture_column';
    $slug = PluginFixture::make('', [], ["database/migrations/{$migration}.php" => "<?php\nreturn new class extends Illuminate\\Database\\Migrations\\Migration { public function up(): void {} };\n"]);
    $previous = storage_path('app/qalam/previous/plugin/'.$slug);
    File::ensureDirectoryExists($previous);
    File::put($previous.'/plugin.json', str_replace('"1.0.0"', '"0.9.0"', File::get(base_path("plugins/{$slug}/plugin.json"))));
    DB::table('migrations')->insert(['migration' => $migration, 'batch' => 99]);

    expect(fn () => app(PreviousVersions::class)->restore('plugin', $slug))->toThrow(RuntimeException::class)
        ->and(is_dir(base_path('plugins/'.$slug.'/database')))->toBeTrue();
});

it('lists plugin folders without a valid plugin.json in site health', function () {
    File::ensureDirectoryExists(base_path('plugins/not-a-plugin'));
    File::put(base_path('plugins/not-a-plugin/plugin.json'), '{broken');
    app(PluginManager::class)->refresh();

    $check = collect(app(SiteHealth::class)->checks(User::factory()->role('admin')->create()))->firstWhere('key', 'plugins');

    expect($check['status'])->toBe(SiteHealth::WARNING)
        ->and($check['detail'])->toContain('not-a-plugin');
});

it('uses the safe value instead of the unfiltered one when a protecting plugin fails', function () {
    Post::factory()->published()->create(['title' => 'نتيجة مخفية']);
    app(HookRegistry::class)->withOwner('fixture-gate', function () {
        Hooks::filter('frontend.search_query', fn () => throw new RuntimeException('gate broke'));
        Hooks::filter('page_cache.store', fn () => throw new RuntimeException('cache rule broke'));
        Hooks::filter('admin.mfa_required', fn () => 'not a bool');
    });

    $this->get('/search?q='.urlencode('نتيجة'))->assertOk()->assertDontSee('نتيجة مخفية');
    $this->get('/')->assertOk()->assertHeaderMissing('X-Qalam-Cache');

    expect(Hooks::applyTypedFilters('bool', 'admin.mfa_required', false))->toBeTrue()
        ->and(app(SafeMode::class)->pending())->toBe([]);
});

it('keeps the first editor block when two plugins use the same id', function () {
    $copy = PluginFixture::make('public function editorBlocks(): array { return [get_class(new class extends \\HelloQalam\\Blocks\\CalloutBlock {})]; }');
    $plugins = app(PluginManager::class);
    $plugins->refresh();
    expect($plugins->activate('hello-qalam'))->toBe([])
        ->and($plugins->activate($copy))->toBe([]);

    $ids = array_map(fn (string $block) => $block::getId(), $plugins->editorBlocks());

    expect(array_count_values($ids))->each->toBe(1);
});

it('compiles theme templates into a folder that changes with versions', function () {
    $theme = app(ThemeManager::class)->active();
    $before = TwigFactory::compiledFolder($theme);
    config(['qalam.version' => '9.9.9']);

    expect(TwigFactory::compiledFolder($theme))->not->toBe($before);
});
