<?php

use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamSeo\Models\NotFound;
use QalamSeo\Models\Redirect;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
});

function seoGraph(string $html): array
{
    preg_match('#<script[^>]* type="application/ld\+json"[^>]*>(.+?)</script>#s', $html, $m);

    return json_decode($m[1] ?? 'null', true)['@graph'] ?? [];
}

it('adds Article, breadcrumb and organisation schema to posts', function () {
    app(Settings::class)->set('plugin.qalam-seo', ['org_name' => 'جمعة الأعمال', 'social' => "https://x.com/qalam\nnot a url", 'google_verification' => 'abc123']);
    $category = Category::query()->create(['locale' => 'ar', 'name' => 'أخبار']);
    $post = Post::factory()->published()->create(['title' => 'مقالة عن قلم', 'author_id' => User::factory()->create(['name' => 'سارة'])->id]);
    $post->categories()->attach($category);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->assertSee('name="google-site-verification" content="abc123"', false)->getContent();
    $graph = collect(seoGraph($html))->keyBy('@type');

    expect($graph['Organization']['name'])->toBe('جمعة الأعمال')
        ->and($graph['Organization']['sameAs'])->toBe(['https://x.com/qalam'])
        ->and($graph['BlogPosting']['headline'])->toBe('مقالة عن قلم')
        ->and($graph['BlogPosting']['author']['name'])->toBe('سارة')
        ->and($graph['BlogPosting']['articleSection'])->toBe('أخبار')
        ->and(collect($graph['BreadcrumbList']['itemListElement'])->pluck('name')->all())->toContain('أخبار', 'مقالة عن قلم')
        ->and($graph['WebSite']['potentialAction']['@type'])->toBe('SearchAction');
});

it('redirects old paths with 301, wildcards and 410', function () {
    Redirect::query()->create(['from_path' => '/old-page/', 'to_url' => '/new-page', 'status' => 301]);
    Redirect::query()->create(['from_path' => '/blog-old/*', 'to_url' => '/blog/*', 'status' => 301]);
    Redirect::query()->create(['from_path' => '/gone', 'status' => 410]);
    Redirect::query()->create(['from_path' => '/عروض', 'to_url' => 'https://example.com/offers', 'status' => 302]);

    $this->get('/old-page')->assertStatus(301)->assertRedirect(url('/new-page'));
    $this->get('/blog-old/hello-world?ref=x')->assertStatus(301)->assertRedirect(url('/blog/hello-world').'?ref=x');
    $this->get('/gone')->assertStatus(410);
    $this->get('/'.rawurlencode('عروض'))->assertStatus(302)->assertRedirect('https://example.com/offers');

    expect(Redirect::query()->where('from_path', '/old-page')->value('hits'))->toBe(1);
});

it('logs 404s, ignores bot probes and can turn a 404 into a redirect', function () {
    $this->get('/missing-article')->assertNotFound();
    $this->get('/missing-article')->assertNotFound();
    $this->get('/wp-login.php')->assertNotFound();

    $row = NotFound::query()->firstOrFail();

    expect(NotFound::query()->count())->toBe(1)
        ->and($row->path)->toBe('/missing-article')
        ->and($row->hits)->toBe(2);

    Redirect::query()->create(['from_path' => $row->path, 'to_url' => '/']);
    $this->get('/missing-article')->assertRedirect(url('/'));
});

it('limits SEO tools to administrators', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    expect(\QalamSeo\Filament\Resources\Redirects\RedirectResource::canViewAny())->toBeFalse();

    $this->actingAs(User::factory()->role('admin')->create());
    expect(\QalamSeo\Filament\Resources\Redirects\RedirectResource::canViewAny())->toBeTrue();
});

it('rejects /path/ when /path already exists with a clear message, and still allows editing', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $existing = Redirect::query()->create(['from_path' => '/old-page', 'to_url' => '/new-page', 'status' => 301]);

    \Livewire\Livewire::test(\QalamSeo\Filament\Resources\Redirects\Pages\CreateRedirect::class)
        ->fillForm(['from_path' => '/Old-Page/', 'status' => 301, 'to_url' => '/other'])
        ->call('create')
        ->assertHasFormErrors(['from_path'])
        ->assertSee(__('qalam-seo::messages.duplicate', ['path' => '/old-page']));

    expect(Redirect::query()->count())->toBe(1);

    \Livewire\Livewire::test(\QalamSeo\Filament\Resources\Redirects\Pages\EditRedirect::class, ['record' => $existing->getKey()])
        ->fillForm(['from_path' => '/old-page/', 'to_url' => '/newer-page'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($existing->fresh()->to_url)->toBe('/newer-page');

    \Livewire\Livewire::test(\QalamSeo\Filament\Resources\Redirects\Pages\CreateRedirect::class)
        ->fillForm(['from_path' => '/another-page/', 'status' => 301, 'to_url' => '/x'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Redirect::query()->where('from_path', '/another-page')->exists())->toBeTrue();
});

it('rejects redirect loops on save and ignores old looping rules at runtime', function () {
    expect(Redirect::loops('/a', '/A/'))->toBeTrue()
        ->and(Redirect::loops('/old/*', '/old/new/*'))->toBeTrue()
        ->and(Redirect::loops('/old/*', '/old/landing'))->toBeTrue()
        ->and(Redirect::loops('/old/*', '/old'))->toBeTrue()
        ->and(Redirect::loops('/a', url('/a')))->toBeTrue()
        ->and(Redirect::loops('/a', 'https://other.example/a'))->toBeFalse()
        ->and(Redirect::loops('/blog-old/*', '/blog/*'))->toBeFalse()
        ->and(Redirect::loops('/old/*', '/older/*'))->toBeFalse();

    expect(fn () => Redirect::query()->create(['from_path' => '/loop/', 'to_url' => '/loop', 'status' => 301]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $this->actingAs(User::factory()->role('admin')->create());
    \Livewire\Livewire::test(\QalamSeo\Filament\Resources\Redirects\Pages\CreateRedirect::class)
        ->fillForm(['from_path' => '/shop/*', 'status' => 301, 'to_url' => '/shop/new/*'])
        ->call('create')
        ->assertHasFormErrors(['to_url']);
    expect(Redirect::query()->count())->toBe(0);

    // rows saved by older versions
    \DB::table('qalam_seo_redirects')->insert([
        ['from_path' => '/self', 'to_url' => '/self', 'status' => 301, 'hits' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ['from_path' => '/deep/*', 'to_url' => '/deep/more/*', 'status' => 301, 'hits' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);
    \Illuminate\Support\Facades\Cache::forget(Redirect::CACHE);

    expect($this->get('/self')->isRedirection())->toBeFalse()
        ->and($this->get('/deep/x')->isRedirection())->toBeFalse();
});

it('noindexes language-prefixed tag archives too', function () {
    expect(\QalamSeo\Plugin::isTagArchive('tag/news'))->toBeTrue()
        ->and(\QalamSeo\Plugin::isTagArchive('en/tag/news'))->toBeTrue()
        ->and(\QalamSeo\Plugin::isTagArchive('en/tags'))->toBeFalse()
        ->and(\QalamSeo\Plugin::isTagArchive('blog/tag'))->toBeFalse()
        ->and(\QalamSeo\Plugin::isTagArchive('tag'))->toBeFalse();
});

it('redirects the old address when a published post gets a new one, without chains or loops', function () {
    $post = \App\Models\Post::factory()->published()->create(['slug' => 'first-name']);

    $post->update(['slug' => 'second-name']);
    $this->get('/blog/first-name')->assertRedirect(url('/blog/second-name'));

    $post->update(['slug' => 'third-name']);
    $this->get('/blog/first-name')->assertRedirect(url('/blog/third-name'));
    $this->get('/blog/second-name')->assertRedirect(url('/blog/third-name'));

    $post->update(['slug' => 'first-name']);
    $this->get('/blog/first-name')->assertOk();
    $this->get('/blog/third-name')->assertRedirect(url('/blog/first-name'));

    $draft = \App\Models\Post::factory()->create(['slug' => 'draft-one', 'status' => \App\Models\Post::DRAFT]);
    $draft->update(['slug' => 'draft-two']);

    expect(\QalamSeo\Models\Redirect::query()->where('from_path', '/blog/draft-one')->exists())->toBeFalse();
});

it('keeps Arabic addresses working when they change', function () {
    $post = \App\Models\Post::factory()->published()->create(['slug' => 'مقال-قديم']);
    $post->update(['slug' => 'مقال-جديد']);

    $this->get('/blog/'.rawurlencode('مقال-قديم'))->assertRedirect(url('/blog/'.rawurlencode('مقال-جديد')));
});

it('lets a new post take over an address that redirects elsewhere', function () {
    $post = \App\Models\Post::factory()->published()->create(['slug' => 'foo']);
    $post->update(['slug' => 'bar']);
    \QalamSeo\Models\Redirect::query()->create(['from_path' => '/partner', 'to_url' => 'https://partner.example/blog/foo', 'status' => 301]);

    $this->get('/blog/foo')->assertRedirect(url('/blog/bar'));

    \App\Models\Post::factory()->published()->create(['slug' => 'foo']);

    $this->get('/blog/foo')->assertOk();
    $post->update(['slug' => 'baz']);

    expect(\QalamSeo\Models\Redirect::query()->where('from_path', '/partner')->value('to_url'))->toBe('https://partner.example/blog/foo');
});

it('switches off a rule a new post takes the address of, and drops rules to a post that is deleted or unpublished', function () {
    $gone = \QalamSeo\Models\Redirect::query()->create(['from_path' => '/blog/launch', 'to_url' => '', 'status' => 410]);
    $launch = \App\Models\Post::factory()->published()->create(['slug' => 'launch']);

    expect($gone->fresh())->not->toBeNull()->and($gone->fresh()->is_active)->toBeFalse();
    $this->get('/blog/launch')->assertOk();

    $post = \App\Models\Post::factory()->published()->create(['slug' => 'old-name']);
    $post->update(['slug' => 'new-name']);
    expect(\QalamSeo\Models\Redirect::query()->where('from_path', '/blog/old-name')->exists())->toBeTrue();

    $post->delete();
    expect(\QalamSeo\Models\Redirect::query()->where('from_path', '/blog/old-name')->exists())->toBeFalse();

    $launch->update(['slug' => 'launch-2026']);
    expect(\QalamSeo\Models\Redirect::query()->where('from_path', '/blog/launch')->where('is_active', true)->exists())->toBeTrue();

    $launch->update(['status' => \App\Models\Post::DRAFT]);
    expect(\QalamSeo\Models\Redirect::query()->where('from_path', '/blog/launch')->where('to_url', 'like', '%launch-2026%')->exists())->toBeFalse();
});
