<?php

use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Core\Settings\Settings;
use App\Filament\Pages\ManageThemes;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PackageInstaller;
use App\Themes\Theme;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(PageCache::class)->flush();
    $this->themeSlug = 'test-broken-'.substr(md5(uniqid('', true)), 0, 8);
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('themes/'.$this->themeSlug));
});

function brokenTheme(string $slug, array $manifest, ?string $index): void
{
    File::ensureDirectoryExists(base_path("themes/{$slug}/templates"));
    File::put(base_path("themes/{$slug}/theme.json"), json_encode(['name' => 'Broken', 'version' => '1.0.0'] + $manifest));

    if ($index !== null) {
        File::put(base_path("themes/{$slug}/templates/index.twig"), $index);
    }

    app(ThemeManager::class)->refresh();
}

it('returns 404, uncached, for listing pages past the last one', function () {
    Post::factory()->published()->create(['title' => 'الوحيدة']);

    $this->get('/?page=1')->assertOk()->assertSee('الوحيدة');
    $this->get('/?page=2')->assertNotFound();
    $this->get('/?page=999999')->assertNotFound();

    expect(is_file(PageCacheServer::path(base_path(), PageCacheServer::key('example.com', '/?page=2'))))->toBeFalse();
});

it('only caches plain page numbers, and only on listings', function () {
    expect(PageCacheServer::isCacheable('GET', [], ['page' => '2']))->toBeTrue()
        ->and(PageCacheServer::isCacheable('GET', [], ['page' => '02']))->toBeFalse()
        ->and(PageCacheServer::isCacheable('GET', [], ['page' => 'x']))->toBeFalse()
        ->and(PageCacheServer::isCacheable('GET', [], ['page' => ['2']]))->toBeFalse();

    $post = Post::factory()->published()->create();
    $this->get('/blog/'.rawurlencode($post->slug).'?page=7')->assertOk();

    expect(is_file(PageCacheServer::path(base_path(), PageCacheServer::key('example.com', '/blog/'.rawurlencode($post->slug).'?page=7'))))->toBeFalse();
});

it('rate limits search', function () {
    for ($i = 0; $i < 30; $i++) {
        $this->get('/search?q=abc')->assertOk();
    }

    $this->get('/search?q=abc')->assertStatus(429);
});

it('treats array query values as empty instead of failing', function () {
    $this->get('/?q[]=x')->assertOk();
    $this->get('/search?q[]=x')->assertOk();
    $this->get('/?qalam-preview[]=x')->assertOk();
});

it('falls back to the default theme when the active theme fails to render', function () {
    Post::factory()->published()->create(['title' => 'مقالة ظاهرة']);
    brokenTheme($this->themeSlug, [], '{{ no_such_function() }}');
    app(Settings::class)->set('appearance.theme', $this->themeSlug);

    $this->get('/')->assertOk()->assertSee('مقالة ظاهرة')->assertSee('q-header', false);
});

it('does not loop when the default theme itself fails', function () {
    $renderer = app(\App\Themes\ThemeRenderer::class);
    $default = app(ThemeManager::class)->find(ThemeManager::DEFAULT);
    $renderer->preview(new Theme(ThemeManager::DEFAULT, base_path('themes/'.$this->themeSlug), ['name' => 'x']), []);

    expect(fn () => $renderer->render(['index']))->toThrow(Exception::class)
        ->and($default)->not->toBeNull();
});

it('ignores theme.json tokens and customizer that are not objects', function () {
    $theme = new Theme('x', base_path('themes/x'), ['tokens' => 'oops', 'customizer' => 'oops']);

    expect($theme->tokens())->toBe([])
        ->and($theme->customizer())->toBe(['colors' => [], 'fonts' => []]);
});

it('requires templates/index.twig when installing or activating a theme', function () {
    $zip = PluginFixture::zip('', $this->themeSlug, [
        $this->themeSlug.'/theme.json' => json_encode(['name' => 'No index', 'version' => '1.0.0']),
        $this->themeSlug.'/templates/page.twig' => 'x',
    ]);

    expect(fn () => app(PackageInstaller::class)->install($zip, 'theme'))->toThrow(RuntimeException::class, __('plugins.errors.theme_index'))
        ->and(is_dir(base_path('themes/'.$this->themeSlug)))->toBeFalse();

    brokenTheme($this->themeSlug, [], null);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ManageThemes::class)
        ->call('activate', $this->themeSlug)
        ->assertNotified(__('plugins.errors.theme_index'));

    expect(app(ThemeManager::class)->active()->slug)->toBe(ThemeManager::DEFAULT);
});

it('survives plugin filters that return the wrong type on the front end', function () {
    $registry = app(\App\Plugins\HookRegistry::class);
    $safeMode = app(\App\Plugins\SafeMode::class);
    $safeMode->clear();
    Post::factory()->published()->create(['title' => 'ما زالت تعمل']);

    $registry->withOwner('bad-query', fn () => \App\Plugins\Hooks::filter('frontend.query', fn () => 'oops'));
    $registry->withOwner('bad-context', fn () => \App\Plugins\Hooks::filter('theme.context', fn () => null));
    $registry->withOwner('bad-response', fn () => \App\Plugins\Hooks::filter('frontend.response', fn () => 'oops'));

    $this->get('/')->assertOk()->assertSee('ما زالت تعمل');

    expect($safeMode->pending())->toHaveKeys(['bad-query', 'bad-context', 'bad-response']);
    $safeMode->clear();
});

it('builds the sitemap with localized category links and tolerates plugin URLs without lastmod', function () {
    $category = \App\Models\Category::query()->create(['name' => 'تقنية', 'locale' => 'ar']);
    \App\Plugins\Hooks::filter('frontend.url', fn (string $url, string $path) => str_starts_with($path, '/category/') ? $url.'#localized' : $url);
    \App\Plugins\Hooks::filter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => 'https://example.com/extra'], 'junk', ['loc' => 'https://example.com/bad-date', 'lastmod' => 'not a date']]);

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('/category/'.rawurlencode($category->slug).'#localized', false)
        ->assertSee('<url><loc>https://example.com/extra</loc></url>', false)
        ->assertSee('<url><loc>https://example.com/bad-date</loc></url>', false);

    app(\App\Plugins\HookRegistry::class)->clear('frontend.url');
    app(\App\Plugins\HookRegistry::class)->clear('sitemap.urls');
});

it('keeps ?page=N in the canonical URL of later listing pages', function () {
    Post::factory()->published()->count(\App\Http\Controllers\FrontendController::PER_PAGE + 1)->create();

    $this->get('/?page=2')->assertOk()->assertSee('<link rel="canonical" href="https://example.com?page=2">', false);
    $this->get('/?page=1')->assertOk()->assertSee('<link rel="canonical" href="https://example.com">', false);
});
