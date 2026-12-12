<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use QalamCookieConsent\Catalogue;
use QalamCookieConsent\CookieList;
use QalamCookieConsent\Filament\CookieScanPage;
use QalamCookieConsent\Plugin;
use QalamCookieConsent\Scanner;
use QalamCookieConsent\Store;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
});

function qcsHome(): string
{
    return '<html><head>'
        .'<script async src="https://connect.facebook.net/en_US/fbevents.js"></script>'
        .'<script type="text/plain" data-qalam-consent="analytics" async src="https://www.googletagmanager.com/gtag/js?id=G-TEST"></script>'
        .'<script type="text/plain" data-qalam-consent="analytics">!function(){var s=document.createElement("script");s.src="https://analytics.tiktok.com/i18n/pixel/events.js"}()</script>'
        .'<script type="application/ld+json">{"embedUrl":"https://www.youtube.com/embed/ld"}</script>'
        .'<script src="/build/app.js"></script>'
        .'<script src="https://js.stripe.com/v3/"></script>'
        .'</head><body><iframe src="//www.youtube.com/embed/abc"></iframe></body></html>';
}

function qcsFake(string $page = '<html><body>page</body></html>'): void
{
    Http::fake(function (Request $request) use ($page) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if (! str_starts_with($request->url(), Scanner::home())) {
            return Http::response('external', 500);
        }

        return match (true) {
            $path === '/' || $path === '' => Http::response(qcsHome(), 200, ['Content-Type' => 'text/html', 'Set-Cookie' => [config('session.cookie').'=abc; path=/; httponly', 'XSRF-TOKEN=xyz; path=/', 'mystery_id=1; path=/']]),
            str_contains($path, 'moved') => Http::response('', 302, ['Location' => 'https://elsewhere.example/landing']),
            default => Http::response($page, 200, ['Content-Type' => 'text/html']),
        };
    });
}

it('classifies known cookies and tracker sources from the catalogue', function () {
    expect(count(Catalogue::cookies()))->toBeGreaterThanOrEqual(40)
        ->and(Catalogue::cookie('_ga_ABC123')['provider'])->toBe('Google Analytics')
        ->and(Catalogue::cookie('_ga')['category'])->toBe('analytics')
        ->and(Catalogue::cookie((string) config('session.cookie'))['category'])->toBe('necessary')
        ->and(Catalogue::cookie('remember_web_59ba36')['category'])->toBe('necessary')
        ->and(Catalogue::cookie('_hjSessionUser_1'))->not->toBeNull()
        ->and(Catalogue::cookie('_fbp')['category'])->toBe('marketing')
        ->and(Catalogue::cookie('something_else'))->toBeNull();

    expect(Catalogue::tracker('https://www.googletagmanager.com/gtag/js?id=AW-1')['key'])->toBe('google-ads')
        ->and(Catalogue::tracker('https://www.googletagmanager.com/gtag/js?id=G-1')['key'])->toBe('google-analytics')
        ->and(Catalogue::tracker('https://www.googletagmanager.com/gtm.js?id=GTM-1')['key'])->toBe('google-tag-manager')
        ->and(Catalogue::tracker('//connect.facebook.net/en_US/fbevents.js')['key'])->toBe('meta')
        ->and(Catalogue::tracker('https://www.clarity.ms/tag/x')['key'])->toBe('clarity')
        ->and(Catalogue::tracker('https://www.youtube.com/embed/abc')['key'])->toBe('youtube')
        ->and(Catalogue::tracker('https://www.youtube.com/watch?v=abc'))->toBeNull()
        ->and(Catalogue::tracker('https://googletagmanager.com.evil.test/gtm.js'))->toBeNull()
        ->and(Catalogue::tracker('https://notclarity.ms/x'))->toBeNull();
});

it('scans the home page and published pages for cookies and trackers', function () {
    $page = Post::factory()->page()->published()->create(['slug' => 'about']);
    Post::factory()->page()->published()->create(['slug' => 'moved']);
    Post::factory()->page()->create(['slug' => 'draft-page']);
    qcsFake();

    $result = Scanner::run();

    expect($result['pages'])->toContain(Scanner::home())->toContain(url('/about'))
        ->and(collect($result['pages'])->contains(fn ($u) => str_contains($u, 'draft-page')))->toBeFalse();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'elsewhere.example'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'draft-page'));

    $cookies = collect($result['cookies'])->keyBy('name');
    expect($cookies[config('session.cookie')]['sources'])->toBe(['header'])
        ->and($cookies['mystery_id']['sources'])->toBe(['header'])
        ->and($cookies['_fbp']['sources'])->toBe(['script'])
        ->and($cookies['_ga']['sources'])->toBe(['script'])
        ->and($cookies->has('YSC'))->toBeTrue();

    $trackers = collect($result['trackers'])->keyBy('key');
    expect($trackers['meta']['gated'])->toBeFalse()
        ->and($trackers['google-analytics']['gated'])->toBeTrue()
        ->and($trackers['google-analytics']['gated_as'])->toBe('analytics')
        ->and($trackers['tiktok']['gated'])->toBeTrue()
        ->and($trackers['youtube']['tag'])->toBe('iframe')
        ->and($trackers['stripe']['category'])->toBe('necessary')
        ->and(collect($result['trackers'])->where('key', 'youtube')->count())->toBe(1);

    $warnings = collect($result['warnings']);
    expect($warnings->where('key', 'before_consent')->pluck('params.provider')->all())->toEqualCanonicalizing(['Meta Pixel', 'YouTube'])
        ->and($warnings->firstWhere('key', 'wrong_category')['params'])->toBe(['provider' => 'TikTok Pixel', 'category' => 'marketing', 'gated_as' => 'analytics'])
        ->and($warnings->where('key', 'unreachable')->pluck('params.url')->all())->toBe([url('/moved')]);

    expect(Store::get()['result']['scanned_at'])->toBe($result['scanned_at']);
});

it('only scans addresses on the site host', function () {
    expect(Scanner::internal(Scanner::home().'blog/x'))->toBeTrue()
        ->and(Scanner::internal('https://evil.example/'))->toBeFalse()
        ->and(Scanner::internal('javascript:alert(1)'))->toBeFalse()
        ->and(Scanner::internal('ftp://'.parse_url(Scanner::home(), PHP_URL_HOST).'/'))->toBeFalse();

    Post::factory()->published()->count(15)->create();
    expect(Scanner::urls())->toHaveCount(Scanner::PAGES);
});

it('merges browser sightings and admin overrides into the cookie list', function () {
    qcsFake();
    Scanner::run();

    expect(Store::seen(['seen_cookie', '_clck', 'bad name', '<x>', 42]))->toBe(2)
        ->and(Store::seen(['seen_cookie']))->toBe(0);

    $rows = collect(Store::rows())->keyBy('name');
    expect($rows['mystery_id']['category'])->toBe('unclassified')
        ->and($rows['seen_cookie']['sources'])->toBe(['browser'])
        ->and($rows['_clck']['category'])->toBe('analytics')
        ->and($rows[Plugin::COOKIE]['sources'])->toBe(['banner'])
        ->and($rows->has('bad name'))->toBeFalse();

    Store::override('mystery_id', ['category' => 'marketing', 'provider' => 'Acme', 'purpose_ar' => 'غرض', 'purpose_en' => 'Purpose <b>', 'duration_en' => '1 day']);
    Store::override('bad name', ['category' => 'marketing']);
    Store::override('seen_cookie', ['category' => 'root']);

    $rows = collect(Store::rows())->keyBy('name');
    expect($rows['mystery_id'])->toMatchArray(['category' => 'marketing', 'provider' => 'Acme', 'overridden' => true])
        ->and($rows['seen_cookie']['category'])->toBe('necessary')
        ->and(Store::get()['overrides'])->not->toHaveKey('bad name')
        ->and(collect(Store::byCategory()['marketing'])->pluck('name'))->toContain('mystery_id');

    Store::forget('seen_cookie');
    expect(collect(Store::rows())->pluck('name'))->not->toContain('seen_cookie');
});

it('accepts browser cookie names only from a signed-in administrator', function () {
    $route = Route::getRoutes()->getByName('qalam-cookie-consent.seen');
    expect($route->gatherMiddleware())->toContain('web')->and($route->methods())->toBe(['POST']);

    $this->postJson('/qalam-cookie-consent/seen', ['names' => ['_ga']])->assertForbidden();
    $this->actingAs(User::factory()->role('editor')->create())->postJson('/qalam-cookie-consent/seen', ['names' => ['_ga']])->assertForbidden();

    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin)->postJson('/qalam-cookie-consent/seen', ['names' => 'x'])->assertStatus(422);
    $this->actingAs($admin)->postJson('/qalam-cookie-consent/seen', ['names' => array_fill(0, 101, 'a')])->assertStatus(422);
    $this->actingAs($admin)->postJson('/qalam-cookie-consent/seen', ['names' => ['_ga', 'a=b', ['nested']]])->assertNoContent();

    expect(array_keys(Store::get()['browser']))->toBe(['_ga']);
});

it('adds the cookie name reporter to the banner for administrators only', function () {
    $guest = $this->get('/')->assertOk()->getContent();
    expect($guest)->not->toContain('qalam-cookie-consent/seen')->not->toContain('qcc-seen');

    $this->actingAs(User::factory()->role('admin')->create());
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('"\/qalam-cookie-consent\/seen"')
        ->toContain("'X-CSRF-TOKEN': token")
        ->toContain('document.cookie.split')
        ->not->toContain('c.split(\'=\')[1]');
});

it('lists each category\'s cookies in the banner details view', function () {
    Store::seen(['_ga', '_fbp', 'unknown_thing']);

    $html = $this->get('/')->assertOk()->getContent();
    $prefs = substr($html, strpos($html, 'class="qcc-prefs"'));

    expect($prefs)->toContain('<code>_ga</code>')
        ->toContain('<code>_fbp</code>')
        ->toContain('<code>'.Plugin::COOKIE.'</code>')
        ->not->toContain('unknown_thing');
});

it('replaces the {{cookie-list}} paragraph with an escaped cookie table', function () {
    Store::seen(['_ga', 'evil_cookie', 'unknown_thing']);
    Store::override('evil_cookie', ['category' => 'marketing', 'provider' => '<script>alert(1)</script>', 'purpose_ar' => 'غرض <img src=x onerror=alert(1)>', 'purpose_en' => 'English purpose']);

    $post = Post::factory()->page()->published()->create([
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'قبل']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '{{cookie-list}}']]],
        ]],
    ]);

    $html = $this->get('/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('class="qalam-cookie-list"')
        ->toContain('<code>_ga</code>')
        ->toContain('<h3>'.__('qalam-cookie-consent::messages.marketing', [], 'ar').'</h3>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->toContain('غرض &lt;img')
        ->not->toContain('{{cookie-list}}')
        ->not->toContain('<script>alert(1)')
        ->not->toContain('unknown_thing');

    expect(CookieList::render('en'))->toContain('English purpose')->toContain('<th>Purpose</th>')
        ->and(CookieList::expand('<p>no list here</p>'))->toBe('<p>no list here</p>')
        ->and(CookieList::expand('<p>see {{cookie-list}} inline</p>'))->toBe('<p>see {{cookie-list}} inline</p>');
});

it('shows the cookie scan page to administrators and scans from it', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    expect(CookieScanPage::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->role('admin')->create());
    $this->get(CookieScanPage::getUrl())->assertOk()->assertSee(CookieList::PLACEHOLDER);
    qcsFake();

    Livewire::test(CookieScanPage::class)
        ->assertSee(__('qalam-cookie-consent::messages.never_scanned'))
        ->callAction('scan')
        ->assertNotified()
        ->assertSee('mystery_id')
        ->assertSee(__('qalam-cookie-consent::messages.warn_before_consent', ['provider' => 'Meta Pixel', 'count' => 1, 'page' => Scanner::home()]))
        ->assertSee(__('qalam-cookie-consent::messages.warn_unclassified', ['count' => 1]))
        ->callAction('classify', ['category' => 'analytics', 'provider' => 'Acme', 'purpose_ar' => 'قياس', 'purpose_en' => 'Measuring'], ['name' => 'mystery_id'])
        ->assertHasNoActionErrors()
        ->assertDontSee(__('qalam-cookie-consent::messages.warn_unclassified', ['count' => 1]));

    expect(Store::get()['overrides']['mystery_id']['category'])->toBe('analytics');
});

it('schedules a weekly scan only when the setting is on', function () {
    $plugin = Plugin::instance();
    $events = function () use ($plugin) {
        $schedule = new Schedule;
        $plugin->schedule($schedule);

        return collect($schedule->events())->pluck('description')->all();
    };

    expect($events())->not->toContain('qalam-cookie-consent:scan');

    app(Settings::class)->set('plugin.qalam-cookie-consent', ['weekly_scan' => true]);
    expect($events())->toContain('qalam-cookie-consent:scan');
});
