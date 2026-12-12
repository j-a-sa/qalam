<?php

use App\Core\Cache\PageCache;
use App\Core\Content\ReservedSlugs;
use App\Core\Content\Translations;
use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Translations\Pages\ListTranslations;
use App\Filament\Resources\Translations\TranslationResource;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\SafeMode;
use App\Support\Locales;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\PluginFixture;

function mlcEnable(array $languages = ['ar', 'en']): void
{
    app(Settings::class)->set('languages.enabled', $languages);
}

beforeEach(function () {
    app(Settings::class)->set('general.default_locale', 'ar');

    $this->ar = Post::factory()->published()->create(['title' => 'مقال عربي', 'slug' => 'maqal', 'locale' => 'ar']);
    $this->en = Post::factory()->published()->create(['title' => 'English article', 'slug' => 'article', 'locale' => 'en']);
    Translations::link($this->ar, $this->en);
});

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
});

it('leaves a single-language site as it was', function () {
    expect(Locales::multilingual())->toBeFalse()
        ->and(Locales::enabled())->toBe(['ar'])
        ->and(Locales::prefixed())->toBe([])
        ->and(array_keys(Locales::editable()))->toBe(['ar'])
        ->and(Locales::url('/blog/article', 'en'))->toBe(url('/blog/article'));

    $this->get('/')->assertOk()
        ->assertSee('مقال عربي')
        ->assertSee('English article')
        ->assertDontSee('qml-switch', false)
        ->assertDontSee('qml-suggest', false)
        ->assertDontSee('hreflang', false);

    $this->get('/blog/article')->assertOk()
        ->assertSee('English article')
        ->assertDontSee('hreflang', false)
        ->assertDontSee('class="q-wrap qml-notice"', false);

    $this->get('/en/blog/article')->assertRedirect(url('/blog/article'))->assertStatus(301);
    $this->get('/en/missing')->assertNotFound();
    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /search')->assertDontSee('Disallow: /en/search');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee(url('/en'), false);

    $this->actingAs(User::factory()->role('admin')->create());
    expect(TranslationResource::canViewAny())->toBeFalse();
});

it('keeps a single language when the stored list has one entry and the default language changes', function () {
    mlcEnable(['ar']);
    app(Settings::class)->set('general.default_locale', 'en');

    expect(Locales::enabled())->toBe(['en'])->and(Locales::multilingual())->toBeFalse();

    mlcEnable(['ar', 'en', 'xx']);
    expect(Locales::enabled())->toBe(['en', 'ar'])->and(Locales::prefixed())->toBe(['ar']);
});

it('serves each language under its own URL with filtered listings', function () {
    mlcEnable();

    $this->get('/')->assertOk()->assertSee('مقال عربي')->assertDontSee('English article');

    $this->get('/en')->assertOk()
        ->assertSee('lang="en"', false)
        ->assertSee('dir="ltr"', false)
        ->assertSee('English article')
        ->assertDontSee('مقال عربي')
        ->assertSee('href="'.url('/en/blog/article').'"', false)
        ->assertCookieMissing(config('session.cookie'));

    $this->get('/en/search?q=article')->assertOk()->assertSee('English article');
    $this->get('/en/search?q=عربي')->assertOk()->assertDontSee('مقال عربي');
});

it('redirects posts and pages to the URL of their language', function () {
    mlcEnable();

    $this->get('/blog/article')->assertRedirect(url('/en/blog/article'))->assertStatus(301);
    $this->get('/en/blog/maqal')->assertRedirect(url('/blog/maqal'))->assertStatus(301);
    $this->get('/en/blog/article')->assertOk()->assertSee('English article');

    $location = (string) $this->get('/blog/article?utm=1&next=https://evil.example')->assertStatus(301)->headers->get('Location');
    expect($location)->toStartWith(url('/en/blog/article').'?')
        ->and(parse_url($location, PHP_URL_HOST))->toBe('example.com')
        ->and($location)->toContain('utm=1')->toContain('next=https%3A%2F%2Fevil.example');
    $this->get('//evil.example/blog/article')->assertNotFound();

    Post::factory()->page()->published()->create(['title' => 'About', 'slug' => 'about', 'locale' => 'en']);
    $this->get('/about')->assertRedirect(url('/en/about'))->assertStatus(301);
    $this->get('/en/about')->assertOk()->assertSee('About');
    $this->get('/en/missing')->assertNotFound();
});

it('links translations with hreflang, a switcher and a notice', function () {
    mlcEnable();

    $html = $this->get('/en/blog/article')->assertOk()
        ->assertSee('<link rel="alternate" hreflang="ar" href="'.url('/blog/maqal').'">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/blog/article').'">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/blog/maqal').'">', false)
        ->assertSee('اقرأ هذه الصفحة بالعربية')
        ->getContent();

    expect(substr_count($html, 'class="qml-switch qml-switch--header"'))->toBe(1)
        ->and(substr_count($html, 'hreflang="x-default"'))->toBe(1);

    $this->get('/en')->assertOk()
        ->assertSee('<link rel="alternate" hreflang="ar" href="'.url('/').'">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en').'">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/').'">', false);

    $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.url('/en').'</loc>', false)->assertSee(url('/en/blog/article'), false);
});

it('gives each language its own feed', function () {
    mlcEnable();

    $this->get('/en/feed')->assertOk()
        ->assertSee('<language>en</language>', false)
        ->assertSee('English article')
        ->assertDontSee('مقال عربي');

    $this->get('/feed')->assertOk()->assertSee('<language>ar</language>', false)->assertSee('مقال عربي')->assertDontSee('English article');
    $this->get('/en/blog/article')->assertOk()->assertSee('href="'.url('/en/feed').'"', false);
});

it('puts the switcher where the setting says', function () {
    mlcEnable();
    app(Settings::class)->set('languages.switcher', 'footer');
    $this->get('/en')->assertOk()->assertSee('class="qml-switch qml-switch--footer"', false)->assertDontSee('class="qml-switch qml-switch--header"', false);

    app(Settings::class)->set('languages.switcher', 'floating');
    $this->get('/en')->assertOk()->assertSee('class="qml-switch qml-switch--floating"', false)->assertDontSee('class="qml-switch qml-switch--footer"', false);

    app(Settings::class)->set('languages.switcher', 'none');
    $this->get('/en')->assertOk()->assertDontSee('qml-switch', false);
});

it('links the switcher only to translated pages when asked', function () {
    mlcEnable();
    Post::factory()->published()->create(['title' => 'مقال منفرد', 'slug' => 'solo', 'locale' => 'ar']);

    $this->get('/blog/solo')->assertOk()->assertSee('class="qml-switch qml-switch--header"', false)->assertSee('href="'.url('/en').'" hreflang="en"', false);

    app(Settings::class)->set('languages.translated_only', true);
    $this->get('/blog/solo')->assertOk()->assertDontSee('class="qml-switch', false);
    $this->get('/blog/maqal')->assertOk()->assertSee('href="'.url('/en/blog/article').'" hreflang="en"', false);
});

it('creates and links translations from the dashboard', function () {
    mlcEnable();
    $solo = Post::factory()->published()->create(['title' => 'مقال بلا ترجمة', 'locale' => 'ar']);
    $this->actingAs(User::factory()->role('admin')->create());

    expect(TranslationResource::canViewAny())->toBeTrue();

    Livewire::test(ListTranslations::class)
        ->callTableAction('translate', $solo, ['locale' => 'en'])
        ->assertHasNoTableActionErrors();

    $copy = Post::query()->where('locale', 'en')->where('title', 'مقال بلا ترجمة')->sole();
    expect($copy->status)->toBe(Post::DRAFT)
        ->and($copy->translation_group)->toBe($solo->fresh()->translation_group)
        ->and(Translations::of($solo->fresh(), false)->keys()->sort()->values()->all())->toBe(['ar', 'en']);

    Translations::unlink($copy);
    expect($solo->fresh()->translation_group)->toBeNull();

    $this->actingAs(User::factory()->role('author')->create());
    expect(TranslationResource::canViewAny())->toBeFalse();
});

it('uses the site title and tagline of the current language', function () {
    mlcEnable();
    app(Settings::class)->setMany([
        'general.site_title' => 'بلو وي',
        'general.tagline' => 'حلول واضحة',
        'languages.site_titles' => ['en' => 'Blue Way'],
        'languages.taglines' => ['en' => 'Clear solutions'],
    ]);

    $this->get('/en/blog/article')->assertOk()
        ->assertSee('<title>English article — Blue Way</title>', false)
        ->assertSee('<meta property="og:site_name" content="Blue Way">', false)
        ->assertSee('title="Blue Way" href="'.url('/en/feed').'"', false)
        ->assertDontSee('بلو وي');

    $this->get('/en')->assertOk()
        ->assertSee('<title>Blue Way</title>', false)
        ->assertSee('<meta property="og:title" content="Blue Way">', false)
        ->assertSee('<meta name="description" content="Clear solutions">', false)
        ->assertDontSee('بلو وي')
        ->assertDontSee('حلول واضحة');

    $this->get('/blog/maqal')->assertOk()
        ->assertSee('<title>مقال عربي — بلو وي</title>', false)
        ->assertSee('<meta property="og:site_name" content="بلو وي">', false)
        ->assertDontSee('Blue Way');

    $this->get('/en/feed')->assertOk()->assertSee('<title>Blue Way</title>', false)->assertSee('<description>Clear solutions</description>', false);
});

it('keeps the general site title when no title is set for the language', function () {
    mlcEnable();
    app(Settings::class)->set('general.site_title', 'بلو وي');

    $this->get('/en/blog/article')->assertOk()->assertSee('<title>English article — بلو وي</title>', false);
});

it('shows the translation notice or the language suggestion, never both', function () {
    mlcEnable();

    $this->get('/en/blog/article')->assertOk()
        ->assertSee('class="q-wrap qml-notice"', false)
        ->assertDontSee('class="qml-suggest"', false);

    Post::factory()->published()->create(['title' => 'مقال منفرد', 'slug' => 'solo', 'locale' => 'ar']);

    $this->get('/blog/solo')->assertOk()
        ->assertDontSee('class="q-wrap qml-notice"', false)
        ->assertSee('class="qml-suggest"', false);

    $this->get('/en')->assertOk()
        ->assertDontSee('class="q-wrap qml-notice"', false)
        ->assertSee('class="qml-suggest"', false)
        ->assertSee("document.querySelector('.qml-notice')", false)
        ->assertSee("try { localStorage.setItem('qml-dismissed', '1'); } catch (e) {}", false)
        ->assertCookieMissing(config('session.cookie'));

    app(Settings::class)->setMany(['languages.notice' => false, 'languages.suggest' => false]);
    $this->get('/en/blog/article')->assertOk()->assertDontSee('qml-notice', false)->assertDontSee('qml-suggest', false)->assertSee('class="qml-switch qml-switch--header"', false);
});

it('escapes titles and names in the language bars', function () {
    mlcEnable();
    config(['qalam.locales.en.name' => 'Eng<script>alert(1)</script>']);

    $html = $this->get('/blog/maqal')->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->toContain('Eng&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('only prefixes paths the language routes can serve', function () {
    mlcEnable();
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'About', 'slug' => 'about', 'locale' => 'en']);

    expect(Locales::url('/blog/article', 'en'))->toBe(url('/en/blog/article'))
        ->and(Locales::url('/about', 'en'))->toBe(url('/en/about'))
        ->and(Locales::url('/category/news', 'en'))->toBe(url('/en/category/news'))
        ->and(Locales::url('/portfolio', 'en'))->toBe(url('/portfolio'))
        ->and(Locales::url('/portfolio/some-project', 'en'))->toBe(url('/portfolio/some-project'))
        ->and(Locales::url('/blog/article', 'xx'))->toBe(url('/blog/article'))
        ->and(Locales::switchUrl('/portfolio', 'en'))->toBe(url('/en'))
        ->and(Locales::switchUrl('/portfolio', 'ar'))->toBe(url('/portfolio'))
        ->and(Locales::switchUrl('/about', 'en'))->toBe(url('/en/about'));

    $this->get('/portfolio-missing')->assertSee('href="'.url('/en').'"', false)->assertDontSee(url('/en/portfolio-missing'), false);
});

it('prefixes plugin paths that a plugin serves in every language', function () {
    mlcEnable();
    App\Plugins\Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || str_starts_with($path, '/portfolio/'));

    expect(Locales::url('/portfolio/some-project', 'en'))->toBe(url('/en/portfolio/some-project'))
        ->and(Locales::switchUrl('/portfolio/some-project', 'en'))->toBe(url('/en/portfolio/some-project'))
        ->and(Locales::url('/portfolio', 'en'))->toBe(url('/portfolio'));
});

it('matches reserved segments whole, not as prefixes', function () {
    expect(Locales::localizes('/js'))->toBeFalse()
        ->and(Locales::localizes('/css/app.css'))->toBeFalse()
        ->and(Locales::localizes('/admin'))->toBeFalse()
        ->and(Locales::localizes('/qalam-forms/submit'))->toBeFalse()
        ->and(Locales::localizes('/jsx-tips'))->toBeTrue()
        ->and(Locales::localizes('/update-notes'))->toBeTrue()
        ->and(Locales::localizes('/cssgrid'))->toBeTrue();
});

it('serves a page whose slug is a language code until that language is enabled', function () {
    Post::factory()->page()->published()->create(['title' => 'English courses', 'slug' => 'en', 'locale' => 'ar']);

    expect(ReservedSlugs::isReserved('en'))->toBeFalse();
    $this->get('/en')->assertOk()->assertSee('English courses');

    mlcEnable();

    expect(ReservedSlugs::isReserved('en'))->toBeTrue()->and(ReservedSlugs::isReserved('ar'))->toBeFalse();
    $this->get('/en')->assertOk()->assertSee('lang="en"', false)->assertSee('English article')->assertDontSee('English courses');
    $this->get('/ar')->assertRedirect(url('/'))->assertStatus(301);

    expect(Post::factory()->page()->create(['title' => 'English', 'slug' => 'en', 'locale' => 'ar'])->slug)->not->toBe('en');
});

it('turns multilingual on and off from site settings', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->assertFormSet(['languages.enabled' => ['ar']])
        ->assertFormFieldHidden('languages.switcher')
        ->assertFormFieldHidden('languages.site_titles.en')
        ->fillForm(['languages.enabled' => ['en']])
        ->assertFormFieldVisible('languages.switcher')
        ->assertFormFieldVisible('languages.site_titles.en')
        ->fillForm(['languages.switcher' => 'footer', 'languages.suggest' => false, 'languages.site_titles.en' => ' Blue Way ', 'languages.taglines.en' => 'Clear solutions'])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);
    expect($settings->get('languages.enabled'))->toBe(['ar', 'en'])
        ->and($settings->get('languages.switcher'))->toBe('footer')
        ->and($settings->get('languages.suggest'))->toBeFalse()
        ->and($settings->get('languages.notice'))->toBeTrue()
        ->and($settings->get('languages.site_titles'))->toBe(['en' => 'Blue Way'])
        ->and(Locales::multilingual())->toBeTrue();

    $this->get('/en')->assertOk()->assertSee('class="qml-switch qml-switch--footer"', false)->assertSee('<title>Blue Way</title>', false);

    Livewire::test(SiteSettings::class)
        ->assertFormSet(['languages.enabled' => ['ar', 'en'], 'languages.site_titles.en' => 'Blue Way'])
        ->fillForm(['languages.enabled' => ['ar']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($settings->get('languages.enabled'))->toBe(['ar'])
        ->and($settings->get('languages.site_titles'))->toBe(['en' => 'Blue Way'])
        ->and($settings->get('languages.switcher'))->toBe('footer')
        ->and(Locales::multilingual())->toBeFalse();

    $this->get('/en')->assertRedirect(url('/'))->assertStatus(301);
});

it('refuses to turn on a language whose address a page already uses', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $page = Post::factory()->page()->create(['title' => 'English courses', 'slug' => 'en', 'locale' => 'ar', 'status' => Post::DRAFT]);

    Livewire::test(SiteSettings::class)
        ->fillForm(['languages.enabled' => ['ar', 'en']])
        ->call('save')
        ->assertHasFormErrors(['languages.enabled'])
        ->assertSee('English courses');

    expect(Locales::multilingual())->toBeFalse()
        ->and(__('settings.languages.slug_taken', ['language' => 'English', 'page' => 'English courses', 'slug' => 'en'], 'ar'))->toContain('English courses')->toContain('/en')
        ->and(__('settings.languages.slug_taken', ['language' => 'English', 'page' => 'English courses', 'slug' => 'en'], 'en'))->toContain('English courses')->toContain('/en');

    $page->update(['slug' => 'english-courses']);

    Livewire::test(SiteSettings::class)
        ->fillForm(['languages.enabled' => ['ar', 'en']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Locales::multilingual())->toBeTrue();
});

it('empties the page cache when the languages change', function () {
    $cache = app(PageCache::class);
    $before = $cache->generation();

    mlcEnable();
    $enabled = $cache->generation();
    expect($enabled)->not->toBe($before);

    app(Settings::class)->set('languages.switcher', 'footer');
    $moved = $cache->generation();
    expect($moved)->not->toBe($enabled);

    $solo = Post::factory()->published()->create(['locale' => 'en']);
    $linked = $cache->generation();
    Translations::unlink($this->en);
    expect($cache->generation())->not->toBe($linked);

    $unlinked = $cache->generation();
    Translations::link($this->ar, $solo);
    expect($cache->generation())->not->toBe($unlinked);
});

it('adds no queries for languages on a single-language site', function () {
    $queries = function (string $uri): Illuminate\Support\Collection {
        DB::flushQueryLog();
        $this->get($uri)->assertOk();

        return collect(DB::getQueryLog())->pluck('query');
    };
    $languageQueries = fn (Illuminate\Support\Collection $log) => $log->filter(fn (string $sql) => str_contains($sql, 'translation_group') && str_contains($sql, 'select *'))->count();

    DB::enableQueryLog();

    $single = $queries('/blog/maqal');
    $home = $queries('/');

    mlcEnable();
    $multi = $queries('/blog/maqal');
    DB::disableQueryLog();

    expect($languageQueries($single))->toBe(0)
        ->and($languageQueries($home))->toBe(0)
        ->and($languageQueries($multi))->toBe(1)
        ->and($multi->count() - $single->count())->toBeLessThanOrEqual(2);
});

it('still lets plugins change the locale, links and listings through the hooks', function () {
    mlcEnable();
    Hooks::filter('frontend.query', fn ($query) => $query->where('posts.slug', '!=', 'article'));
    Hooks::filter('frontend.url', fn (string $url, string $path = '/') => $path === '/blog/maqal' ? $url.'?ref=hook' : $url);

    $this->get('/en')->assertOk()->assertDontSee('English article');
    $this->get('/')->assertOk()->assertSee(e(url('/blog/maqal').'?ref=hook'), false);
});

it('registers language routes that do not depend on the database and can be cached', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'localized.'));

    expect($routes->count())->toBe(7)
        ->and(Locales::routePattern())->toBe('ar|en');

    foreach ($routes as $route) {
        expect($route->wheres['locale'])->toBe('ar|en');
        (clone $route)->prepareForSerialization();
    }

    mlcEnable();
    $this->get('/en')->assertOk()->assertSee('English article');
    mlcEnable(['ar']);
    $this->get('/en')->assertRedirect(url('/'))->assertStatus(301);
});

it('does not redirect a page to itself when its address cannot take a language prefix', function () {
    mlcEnable();
    $page = Post::factory()->page()->published()->create(['title' => 'Guide', 'slug' => 'guide', 'locale' => 'en']);
    Post::query()->whereKey($page->id)->update(['slug' => 'qalam-guide']);

    expect(Locales::url('/qalam-guide', 'en'))->toBe(url('/qalam-guide'));
    $this->get('/qalam-guide')->assertOk()->assertSee('Guide');

    $page->refresh()->update(['title' => 'Guide two']);
    expect($page->fresh()->slug)->toBe('qalam-guide');

    Hooks::filter('frontend.url', fn (string $url, string $path = '/') => $path === '/blog/article' ? url('/blog/article') : $url);
    $this->get('/blog/article')->assertOk()->assertSee('English article');
});

it('keeps new pages off addresses that cannot take a language prefix', function () {
    expect(ReservedSlugs::isReserved('qalam-guide'))->toBeTrue()
        ->and(ReservedSlugs::isReserved('livewire'))->toBeTrue()
        ->and(ReservedSlugs::isReserved('plugins'))->toBeTrue()
        ->and(ReservedSlugs::isReserved('filament'))->toBeTrue()
        ->and(ReservedSlugs::isReserved('css'))->toBeTrue()
        ->and(ReservedSlugs::isReserved('js'))->toBeTrue()
        ->and(ReservedSlugs::isReserved('jsx-tips'))->toBeFalse()
        ->and(Post::factory()->page()->create(['title' => 'Guide', 'slug' => 'qalam-guide'])->slug)->toBe('page-qalam-guide')
        ->and(Post::factory()->page()->create(['title' => 'Styles', 'slug' => 'css'])->slug)->toBe('css-2')
        ->and(Post::factory()->create(['title' => 'Guide', 'slug' => 'qalam-guide'])->slug)->toBe('qalam-guide');

    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => 'Guide', 'slug' => 'qalam-guide', 'status' => Post::DRAFT])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    $old = Post::factory()->page()->create(['title' => 'Old', 'slug' => 'old']);
    Post::query()->whereKey($old->id)->update(['slug' => 'qalam-old']);

    Livewire::test(EditPage::class, ['record' => $old->id])
        ->fillForm(['title' => 'Old guide'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($old->fresh()->slug)->toBe('qalam-old')->and($old->fresh()->title)->toBe('Old guide');
});

it('moves old language addresses to the ones without a prefix once the language is off or the default', function () {
    Post::factory()->page()->published()->create(['title' => 'About', 'slug' => 'about', 'locale' => 'ar']);
    mlcEnable();
    $this->get('/en/blog/article')->assertOk();
    mlcEnable(['ar']);

    $this->get('/en/blog/article?b=2&utm=1')->assertRedirect(url('/blog/article').'?b=2&utm=1')->assertStatus(301);
    $this->get('/blog/article')->assertOk()->assertSee('English article');
    $this->get('/en')->assertRedirect(url('/'))->assertStatus(301);
    $this->get('/en/about')->assertRedirect(url('/about'))->assertStatus(301);
    $this->get('/en/feed')->assertRedirect(url('/feed'))->assertStatus(301);
    $this->get('/en/search?q=article')->assertRedirect(url('/search').'?q=article')->assertStatus(301);
    $this->get('/en/category/news')->assertRedirect(url('/category/news'))->assertStatus(301);
    $this->get('/en/missing')->assertNotFound();
    $this->get('/en/portfolio/project')->assertNotFound();
    $this->get('/en/admin')->assertNotFound();
    $this->get('/en/en')->assertNotFound();
    $this->post('/en/about')->assertStatus(405);

    mlcEnable();
    app(Settings::class)->set('general.default_locale', 'en');

    expect(Locales::prefixed())->toBe(['ar']);
    $this->get('/en/blog/article')->assertRedirect(url('/blog/article'))->assertStatus(301);
    $this->get('/blog/article')->assertOk()->assertSee('English article');
    $this->get('/en')->assertRedirect(url('/'))->assertStatus(301);
    $this->get('/ar/blog/maqal')->assertOk();
});

it('keeps one post per language when linking translations', function () {
    $other = Post::factory()->published()->create(['title' => 'مقال آخر', 'locale' => 'ar']);

    expect(Translations::link($other, $this->en))->toBeTrue()
        ->and($other->fresh()->translation_group)->not->toBeNull()->toBe($this->en->fresh()->translation_group)
        ->and($this->ar->fresh()->translation_group)->toBeNull()
        ->and(Post::query()->where('translation_group', $other->translation_group)->pluck('locale')->sort()->values()->all())->toBe(['ar', 'en']);

    $english = Post::factory()->published()->create(['title' => 'Another', 'locale' => 'en']);
    $solo = Post::factory()->published()->create(['title' => 'منفرد', 'locale' => 'ar']);
    Translations::link($solo, $english);
    $merged = $this->en->fresh();

    expect(Translations::link($solo, $merged))->toBeTrue()
        ->and(Post::query()->where('translation_group', $solo->translation_group)->pluck('id')->sort()->values()->all())->toBe(collect([$solo->id, $merged->id])->sort()->values()->all())
        ->and($other->fresh()->translation_group)->toBeNull()
        ->and($english->fresh()->translation_group)->toBeNull();
});

it('refuses to link posts of the same language or of different types', function () {
    $same = Post::factory()->published()->create(['locale' => 'ar']);
    $page = Post::factory()->page()->published()->create(['locale' => 'en']);
    $group = $this->ar->fresh()->translation_group;

    expect(Translations::link($this->ar, $same))->toBeFalse()
        ->and(Translations::link($this->ar, $page))->toBeFalse()
        ->and(Translations::link($this->ar, $this->ar))->toBeFalse()
        ->and($same->fresh()->translation_group)->toBeNull()
        ->and($page->fresh()->translation_group)->toBeNull()
        ->and($this->ar->fresh()->translation_group)->toBe($group)
        ->and($this->en->fresh()->translation_group)->toBe($group);
});

it('keeps search results of every language out of robots.txt', function () {
    mlcEnable();

    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /search')->assertSee('Disallow: /en/search')->assertDontSee('Disallow: /ar/search');
});

it('looks up the pages a language can serve once per request', function () {
    mlcEnable();

    foreach (['about', 'contact', 'services'] as $slug) {
        Post::factory()->page()->published()->create(['title' => $slug, 'slug' => $slug, 'locale' => 'en']);
    }

    request()->attributes->remove('qalam.locales.pages');
    DB::enableQueryLog();
    DB::flushQueryLog();

    expect(Locales::url('/about', 'en'))->toBe(url('/en/about'))
        ->and(Locales::url('/contact', 'en'))->toBe(url('/en/contact'))
        ->and(Locales::url('/services', 'en'))->toBe(url('/en/services'))
        ->and(Locales::url('/nothing', 'en'))->toBe(url('/nothing'))
        ->and(Locales::switchUrl('/nothing', 'en'))->toBe(url('/en'));

    $multilingual = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'posts'))->count();

    mlcEnable(['ar']);
    request()->attributes->remove('qalam.locales.pages');
    DB::flushQueryLog();
    Locales::url('/about', 'en');
    Locales::switchUrl('/contact', 'en');
    $single = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'posts'))->count();
    DB::disableQueryLog();

    expect($multilingual)->toBe(1)->and($single)->toBe(0);
});

it('offers only the enabled languages in the editor', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    app(Settings::class)->set('general.default_locale', 'en');

    Livewire::test(CreatePage::class)
        ->assertFormFieldHidden('locale')
        ->fillForm(['title' => 'Only language', 'status' => Post::DRAFT])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Post::query()->where('title', 'Only language')->value('locale'))->toBe('en');

    $arabic = Post::factory()->page()->create(['title' => 'صفحة', 'locale' => 'ar']);

    Livewire::test(EditPage::class, ['record' => $arabic->id])
        ->assertFormFieldVisible('locale')
        ->assertFormFieldExists('locale', fn (Select $field) => array_keys($field->getOptions()) === ['en', 'ar'])
        ->fillForm(['title' => 'صفحة معدلة'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($arabic->fresh()->locale)->toBe('ar');

    mlcEnable();

    Livewire::test(CreatePage::class)
        ->assertFormFieldVisible('locale')
        ->assertFormFieldExists('locale', fn (Select $field) => array_keys($field->getOptions()) === ['en', 'ar'])
        ->assertFormSet(['locale' => 'en']);
});
