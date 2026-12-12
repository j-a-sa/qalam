<?php

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Models\Post;
use App\Models\User;
use App\Themes\ViewData;
use Livewire\Livewire;

beforeEach(function () {
    app(PageCache::class)->flush();
    $this->landing = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'welcome', 'title' => 'أهلاً بكم في المنشأة', 'locale' => 'ar']);
    $this->blog = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'articles', 'title' => 'المدونة', 'locale' => 'ar']);
    $this->article = Post::factory()->published()->create(['title' => 'مقالة حديثة', 'locale' => 'ar']);
});

it('shows the latest posts on the home page by default', function () {
    $this->get('/')->assertOk()->assertSee('مقالة حديثة')->assertDontSee('أهلاً بكم في المنشأة');
    $this->get('/welcome')->assertOk()->assertSee('أهلاً بكم في المنشأة');
});

it('shows a chosen page on the home page and moves the posts to a posts page', function () {
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $this->landing->id, 'reading.posts_page_id' => $this->blog->id]);

    $this->get('/')->assertOk()->assertSee('أهلاً بكم في المنشأة')->assertDontSee('مقالة حديثة');
    $this->get('/welcome')->assertRedirect(url('/'))->assertStatus(301);
    $this->get('/articles')->assertOk()->assertSee('مقالة حديثة');
    $this->get('/blog/'.$this->article->slug)->assertOk();

    expect(ViewData::postUrl($this->landing))->toBe(url('/'))
        ->and(ViewData::postUrl($this->blog))->toBe(url('/articles'));

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect(substr_count($sitemap, '<loc>'.url('/').'</loc>'))->toBe(1)->and($sitemap)->not->toContain('/welcome');
});

it('falls back to the latest posts when the chosen page is unpublished', function () {
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $this->landing->id]);
    $this->landing->update(['status' => Post::DRAFT]);

    $this->get('/')->assertOk()->assertSee('مقالة حديثة');
});

it('lets admins choose the front page in settings', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->fillForm(['reading' => ['front_page' => 'page', 'front_page_id' => null]])
        ->call('save')
        ->assertHasFormErrors(['reading.front_page_id' => 'required']);

    Livewire::test(SiteSettings::class)
        ->fillForm(['reading' => ['front_page' => 'page', 'front_page_id' => $this->landing->id, 'posts_page_id' => $this->landing->id]])
        ->call('save')
        ->assertHasFormErrors(['reading.posts_page_id']);

    Livewire::test(SiteSettings::class)
        ->fillForm(['reading' => ['front_page' => 'page', 'front_page_id' => $this->landing->id, 'posts_page_id' => $this->blog->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((int) app(Settings::class)->get('reading.front_page_id'))->toBe($this->landing->id);
    $this->get('/')->assertOk()->assertSee('أهلاً بكم في المنشأة');
});
