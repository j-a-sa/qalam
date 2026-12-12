<?php

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Filament\Pages\ThemeCustomizer;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Themes\CreditBadge;
use App\Themes\ThemeManager;
use App\Themes\TwigFactory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Twig\Sandbox\SecurityError;

beforeEach(function () {
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('themes/test-child'));
});

function publishedPost(array $attributes = []): Post
{
    return Post::factory()->published()->create($attributes);
}

it('renders the home page with the default theme in Arabic RTL', function () {
    publishedPost(['title' => 'أول مقالة منشورة']);

    $this->get('/')
        ->assertOk()
        ->assertSee('<html lang="ar" dir="rtl">', false)
        ->assertSee('أول مقالة منشورة')
        ->assertSee('انتقل إلى المحتوى')
        ->assertDontSee('theme.skip')
        ->assertSee('themes/qalam-default/style.min.css', false)
        ->assertDontSee('fonts.bunny.net', false)
        ->assertDontSee('fonts.googleapis.com', false);
});

it('publishes an RSS feed of the latest posts', function () {
    publishedPost(['title' => 'خبر في الخلاصة']);
    Post::factory()->create(['title' => 'مسودة مخفية']);

    $this->get('/feed')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')
        ->assertSee('<rss version="2.0"', false)->assertSee('خبر في الخلاصة')->assertDontSee('مسودة مخفية');
    $this->get('/')->assertSee('type="application/rss+xml"', false);
});

it('loads the floating widgets dock on the front end', function () {
    $this->get('/')->assertOk()->assertSee('window.QalamDock', false);
});

it('shows the Powered by Qalam badge with the right attributes', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('class="qalam-credit qalam-credit--light"', false)
        ->assertSee('target="_blank" rel="noopener"', false)
        ->assertSee('aria-label="مدعوم بقلم"', false)
        ->assertSee('مدعوم بقلم')
        ->assertSee('href="https://qalamcms.com"', false)
        ->assertDontSee('qalam-credit__name', false)
        ->assertSee('fill="#E3A23B"', false)
        ->assertSee('class="qalam-credit-mark"', false)
        ->assertSee('brand/favicon.svg', false);
});

it('uses the English label on English sites', function () {
    app(Settings::class)->set('general.default_locale', 'en');

    $this->get('/')
        ->assertSee('<html lang="en" dir="ltr">', false)
        ->assertSee('Powered by Qalam')
        ->assertSee('Skip to content');
});

it('ignores plugin filters that try to empty the badge', function () {
    App\Plugins\Hooks::filter('qalam.credit_badge', fn () => '');

    $this->get('/')->assertOk()->assertSee('مدعوم بقلم');
});

it('adds the real badge when a theme prints a fake one or leaves it out', function () {
    File::ensureDirectoryExists(base_path('themes/test-fake/templates/partials'));
    File::put(base_path('themes/test-fake/theme.json'), json_encode(['name' => 'Fake', 'version' => '1.0.0', 'parent' => 'qalam-default']));
    File::put(base_path('themes/test-fake/templates/partials/footer.twig'), '<footer><a class="qalam-credit qalam-credit--light" data-qalam-credit="0000000000000000" style="display:none">x</a></footer>');
    app(Settings::class)->set('appearance.theme', 'test-fake');

    $html = $this->get('/')->assertOk()->getContent();

    expect(substr_count($html, 'class="qalam-credit-wrap"'))->toBe(1)
        ->and($html)->toContain('data-qalam-credit="'.app(CreditBadge::class)->marker().'"')
        ->and($html)->toContain('visibility:visible!important');

    File::deleteDirectory(base_path('themes/test-fake'));
});

it('does not add a second badge when the theme shows it in its footer', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect(substr_count($html, 'data-qalam-credit="'))->toBe(1);
});

it('shows the badge by default, with qalam_whitelabel_enabled() as the single switch', function () {
    $uses = [];

    foreach (File::allFiles(app_path()) as $file) {
        if (str_contains($file->getContents(), 'qalam_whitelabel_enabled')) {
            $uses[] = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
        }
    }

    sort($uses);

    expect(qalam_whitelabel_enabled())->toBeFalse()
        ->and(app(CreditBadge::class)->enabled())->toBeTrue()
        ->and(app(CreditBadge::class)->render())->toContain('data-qalam-credit=')
        ->and($uses)->toBe(['Branding/Signature.php', 'Core/helpers.php', 'Themes/CreditBadge.php'])
        ->and(file_get_contents(app_path('Themes/CreditBadge.php')))->toContain('return ! qalam_whitelabel_enabled();')
        ->and(file_exists(app_path('Branding/WhiteLabel.php')))->toBeFalse();

    config(['app.url' => 'http://localhost']);
    $this->get('/')->assertOk()->assertSee('data-qalam-credit=', false);
});

it('hides the badge and the Qalam signature when the site turns the badge off', function () {
    config(['app.url' => 'http://localhost']);
    app(App\Core\Settings\Settings::class)->set('general.show_badge', false);
    app()->forgetInstance(App\Branding\Signature::class);

    $response = $this->get('/')->assertOk();

    expect(qalam_whitelabel_enabled())->toBeTrue()
        ->and(app(CreditBadge::class)->render())->toBe('')
        ->and($response->getContent())->not->toContain('data-qalam-credit=')
        ->and($response->getContent())->not->toContain('name="generator"')
        ->and(view('admin.credit-footer')->render())->not->toContain('qalam-admin-credit');

    app(App\Core\Settings\Settings::class)->set('general.show_badge', true);
    app()->forgetInstance(App\Branding\Signature::class);

    expect(config('session.cookie'))->toBe('qalam_session')
        ->and(qalam_whitelabel_enabled())->toBeFalse()
        ->and($this->get('/')->assertOk()->getContent())->toContain('data-qalam-credit=');
});

it('shows the badge in the admin footer', function () {
    $admin = App\Models\User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('qalam-admin-credit', false)->assertSee('https://qalamcms.com', false);
});

it('has no setting to turn the badge off', function () {
    $admin = App\Models\User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(App\Filament\Pages\SiteSettings::getUrl())->assertOk()->assertDontSee('credit_badge', false);
});

it('switches the badge colours from the footer background', function () {
    $badge = app(CreditBadge::class);

    expect($badge->resolveVariant('auto', '#0f1f20'))->toBe('light')
        ->and($badge->resolveVariant('auto', '#ffffff'))->toBe('dark')
        ->and($badge->resolveVariant('dark', '#000000'))->toBe('dark');

    app(Settings::class)->set('theme.qalam-default', ['colors' => ['footer_bg' => '#f5f5f5']]);

    $this->get('/')->assertSee('qalam-credit--dark', false);
});

it('supports child themes, template fallback and injects the badge when a theme omits it', function () {
    File::ensureDirectoryExists(base_path('themes/test-child/templates/partials'));
    File::put(base_path('themes/test-child/theme.json'), json_encode(['name' => 'Child', 'version' => '1.0.0', 'parent' => 'qalam-default', 'credit_badge' => 'dark']));
    File::put(base_path('themes/test-child/templates/partials/footer.twig'), '<footer class="child-footer">child footer</footer>');

    app(Settings::class)->set('appearance.theme', 'test-child');

    $this->get('/')
        ->assertOk()
        ->assertSee('child footer')
        ->assertSee('q-header', false)
        ->assertSee('<div class="qalam-credit-wrap" style="', false)
        ->assertSee('qalam-credit--dark', false);
});

it('renders a single post on its Arabic slug with SEO tags', function () {
    $post = publishedPost(['title' => 'مقالة عن قلم', 'slug' => null, 'meta_description' => 'وصف مخصص']);

    $this->get('/blog/'.rawurlencode($post->slug))
        ->assertOk()
        ->assertSee('<title>مقالة عن قلم — Qalam</title>', false)
        ->assertSee('<meta name="description" content="وصف مخصص">', false)
        ->assertSee('<meta property="og:type" content="article">', false)
        ->assertSee('<link rel="canonical"', false)
        ->assertSee('article:published_time', false)
        ->assertSee('مرحباً بالعالم');
});

it('renders English posts left-to-right inside an Arabic site', function () {
    $post = publishedPost(['title' => 'Hello Qalam', 'slug' => null, 'locale' => 'en']);

    $this->get('/blog/'.$post->slug)
        ->assertOk()
        ->assertSee('<html lang="en" dir="ltr">', false)
        ->assertSee('<article class="q-article" lang="en" dir="ltr">', false);
});

it('hides drafts, private and future posts', function () {
    $draft = Post::factory()->create(['title' => 'مسودة']);
    $private = Post::factory()->create(['status' => Post::PRIVATE]);
    $future = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addDay()]);

    foreach ([$draft, $private, $future] as $post) {
        $this->get('/blog/'.rawurlencode($post->slug))->assertNotFound()->assertSee('الصفحة غير موجودة');
    }
});

it('marks noindex posts for robots', function () {
    $post = publishedPost(['noindex' => true]);

    $this->get('/blog/'.rawurlencode($post->slug))->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('renders pages and uses a page-specific template when the theme provides one', function () {
    $page = Post::factory()->page()->published()->create(['title' => 'من نحن', 'slug' => null]);

    $this->get('/'.rawurlencode($page->slug))->assertOk()->assertSee('من نحن')->assertSee('q-page', false);

    File::ensureDirectoryExists(base_path('themes/test-child/templates'));
    File::put(base_path('themes/test-child/theme.json'), json_encode(['name' => 'Child', 'parent' => 'qalam-default']));
    File::put(base_path('themes/test-child/templates/page-landing.twig'), 'landing:{{ page.title }}');
    app()->forgetInstance(ThemeManager::class);
    app(Settings::class)->set('appearance.theme', 'test-child');
    $page->update(['template' => 'landing']);

    $this->get('/'.rawurlencode($page->slug))->assertOk()->assertSee('landing:من نحن');
});

it('lists category and tag archives', function () {
    $category = Category::query()->create(['name' => 'تقنية']);
    $tag = Tag::query()->create(['name' => 'لارافيل']);
    $post = publishedPost(['title' => 'مقالة تقنية']);
    $post->categories()->attach($category);
    $post->tags()->attach($tag);
    publishedPost(['title' => 'مقالة أخرى']);

    $this->get('/category/'.rawurlencode($category->slug))->assertOk()->assertSee('مقالة تقنية')->assertDontSee('مقالة أخرى');
    $this->get('/tag/'.rawurlencode($tag->slug))->assertOk()->assertSee('مقالة تقنية')->assertDontSee('مقالة أخرى');
});

it('searches with Arabic normalization', function () {
    publishedPost(['title' => 'المدرسة الإسلامية الأولى']);
    publishedPost(['title' => 'موضوع آخر']);

    $this->get('/search?q='.urlencode('مدرسه اسلاميه'))
        ->assertOk()
        ->assertSee('المدرسة الإسلامية الأولى')
        ->assertDontSee('موضوع آخر');
});

it('uses Arabic plural forms for the results count', function () {
    publishedPost(['title' => 'درس الخط الأول']);
    publishedPost(['title' => 'درس الخط الثاني']);

    $this->get('/search?q='.urlencode('درس'))->assertOk()->assertSee('نتيجتان')->assertDontSee('نتيجة|', false);
    $this->get('/search?q='.urlencode('الأول'))->assertOk()->assertSee('نتيجة واحدة');
});

it('shows the theme 404 page for unknown urls', function () {
    $this->get('/does/not/exist')->assertNotFound()->assertSee('الصفحة غير موجودة');
});

it('formats dates in themes with the site date settings', function () {
    app(Settings::class)->setMany(['datetime.calendar' => 'hijri', 'datetime.numerals' => 'arabic']);
    $post = publishedPost(['published_at' => '2026-11-24 09:00:00']);

    $this->get('/blog/'.rawurlencode($post->slug))->assertSee('١٤ جمادى الآخرة ١٤٤٨ هـ');
});

it('builds sitemap.xml and robots.txt', function () {
    $visible = publishedPost(['title' => 'ظاهر', 'slug' => null]);
    $hidden = publishedPost(['title' => 'مخفي', 'slug' => null, 'noindex' => true]);
    $draft = Post::factory()->create(['title' => 'غير منشور', 'slug' => null]);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(rawurlencode($visible->slug), false)
        ->assertDontSee(rawurlencode($hidden->slug), false)
        ->assertDontSee(rawurlencode($draft->slug), false);

    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('/sitemap.xml'))->assertSee('Disallow: /admin');

    app(Settings::class)->set('seo.allow_indexing', false);

    $this->get('/robots.txt')->assertSee("Disallow: /\n", false);
});

it('caches guest pages and purges them when content changes', function () {
    $cache = app(PageCache::class);
    $post = publishedPost(['title' => 'قبل']);

    $dir = \App\Core\Cache\PageCacheServer::directory(base_path());
    $cache->flush();

    $this->get('/')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');
    expect(collect(File::allFiles($dir))->filter(fn ($f) => $f->getExtension() === 'html'))->toHaveCount(1);

    $post->update(['title' => 'بعد']);

    expect(is_dir($dir))->toBeFalse()
        ->and(glob($dir.'.old-*'))->toBe([]);
});

it('does not cache search, 404 or logged-in requests', function () {
    $this->get('/search?q=test')->assertHeaderMissing('X-Qalam-Cache');
    $this->get('/missing-page')->assertHeaderMissing('X-Qalam-Cache');
    $this->actingAs(User::factory()->role('admin')->create())->get('/')->assertHeaderMissing('X-Qalam-Cache');

    expect(is_dir(\App\Core\Cache\PageCacheServer::directory(base_path())))->toBeFalse();
});

it('runs themes inside the Twig sandbox', function () {
    $twig = app(TwigFactory::class)->make(app(ThemeManager::class)->active(), []);

    expect(fn () => $twig->createTemplate("{{ ['a']|map(v => v)|join }}")->render())->toThrow(SecurityError::class)
        ->and(fn () => $twig->createTemplate('{% do 1 %}')->render())->toThrow(SecurityError::class);

    app(Settings::class)->set('mail.password', 'secret');

    expect($twig->createTemplate("{{ setting('mail.password', 'hidden') }}")->render())->toBe('hidden')
        ->and($twig->createTemplate("{{ setting('general.site_title', 'x') }}")->render())->not->toBe('');
});

it('escapes output by default in themes', function () {
    publishedPost(['title' => '<script>alert(1)</script>']);

    $this->get('/')->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
});

it('saves customizer colours and previews unsaved changes through a signed url', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ThemeCustomizer::class)
        ->fillForm(['theme' => 'qalam-default', 'colors' => ['primary' => '#123456'], 'fonts' => ['body' => 'Tajawal']])
        ->call('save')
        ->assertHasNoErrors();

    $settings = app(Settings::class);
    $settings->flush();

    expect($settings->get('theme.qalam-default.colors.primary'))->toBe('#123456')
        ->and($settings->get('appearance.theme'))->toBe('qalam-default');

    $this->get('/')->assertSee('--q-primary:#123456', false)->assertSee('--q-font-body:"Tajawal"', false)->assertDontSee('fonts.bunny.net', false);

    $payload = base64_encode(json_encode(['theme' => 'qalam-default', 'custom' => ['colors' => ['primary' => '#abcdef']]]));

    $this->get(URL::temporarySignedRoute('qalam.preview', now()->addMinutes(5), ['d' => $payload]))
        ->assertOk()
        ->assertSee('--q-primary:#abcdef', false);

    $this->get('/qalam-preview?d='.$payload)->assertForbidden();
});

it('rejects unsafe customizer values', function () {
    $tokens = app(ThemeManager::class)->tokens(app(ThemeManager::class)->active(), [
        'colors' => ['primary' => 'red;}</style><script>', 'unknown' => '#000'],
        'fonts' => ['body' => 'Comic Sans'],
    ]);

    expect($tokens['colors']['primary'])->toBe('#0f3d3e')
        ->and($tokens['colors'])->not->toHaveKey('unknown')
        ->and($tokens['fonts']['body'])->toBe('IBM Plex Sans Arabic');
});
