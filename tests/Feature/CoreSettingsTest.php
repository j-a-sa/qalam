<?php

use App\Core\Content\DefaultCategory;
use App\Core\Content\PrivacyPage;
use App\Core\Security\SecurityConfig;
use App\Core\Settings\AdminEmail;
use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use Livewire\Livewire;

function coreSettingsToken(User $user, array $abilities): string
{
    app('auth')->forgetGuards();

    return $user->createToken('test', $abilities)->plainTextToken;
}

it('sends staff notices to a feature address, then the admin email, then every administrator', function () {
    User::factory()->role('admin')->create(['email' => 'first@example.com']);
    User::factory()->role('admin')->create(['email' => 'second@example.com']);

    expect(AdminEmail::recipients())->toBe(['first@example.com', 'second@example.com']);

    app(Settings::class)->set('general.admin_email', 'office@example.com');

    expect(AdminEmail::recipients())->toBe(['office@example.com'])
        ->and(AdminEmail::recipients(' sales@example.com, not-an-email ,ops@example.com'))->toBe(['sales@example.com', 'ops@example.com'])
        ->and(SecurityConfig::recipients())->toBe(['office@example.com']);

    app(Settings::class)->set('general.admin_email', 'broken');

    expect(AdminEmail::get())->toBeNull()
        ->and(AdminEmail::recipients())->toBe(['first@example.com', 'second@example.com']);
});

it('fills the admin email on an existing site from its first administrator', function () {
    User::factory()->role('editor')->create(['email' => 'editor@example.com']);
    User::factory()->role('admin')->create(['email' => 'owner@example.com']);
    User::factory()->role('admin')->create(['email' => 'later@example.com']);

    (require database_path('migrations/2026_12_18_000200_set_site_admin_email.php'))->up();

    expect(app(Settings::class)->get('general.admin_email'))->toBe('owner@example.com');

    app(Settings::class)->set('general.admin_email', 'kept@example.com');
    (require database_path('migrations/2026_12_18_000200_set_site_admin_email.php'))->up();

    expect(app(Settings::class)->get('general.admin_email'))->toBe('kept@example.com');
});

it('links the chosen privacy page in the footer, the head and the sign-up page', function () {
    $page = Post::factory()->page()->published()->create(['title' => 'سياسة الخصوصية', 'slug' => 'privacy']);
    Post::factory()->published()->create(['title' => 'مقالة']);

    $this->get('/')->assertOk()->assertDontSee('rel="privacy-policy"', false);

    app(Settings::class)->set('privacy.page_id', $page->id);
    $url = PrivacyPage::url();

    expect($url)->toEndWith('/privacy');

    $this->get('/')->assertOk()
        ->assertSee('<link rel="privacy-policy" href="'.e($url).'">', false)
        ->assertSee('class="q-privacy-link"', false);

    app(Settings::class)->setMany(['users.registration' => true, 'users.default_role' => 'contributor']);
    $this->get('/admin/register')->assertOk()->assertSee($url, false)->assertSee(__('settings.privacy.link'));

    $page->update(['status' => Post::DRAFT]);

    expect(PrivacyPage::url())->toBeNull();
    $this->get('/admin/register')->assertOk()->assertDontSee(__('settings.privacy.signup_notice'));
});

it('gives a post saved without a category the default category in its language', function () {
    $news = Category::query()->create(['name' => 'عام', 'slug' => 'general', 'locale' => 'ar']);
    $english = Category::query()->create(['name' => 'General', 'slug' => 'general-en', 'locale' => 'en']);
    $other = Category::query()->create(['name' => 'رياضة', 'slug' => 'sport', 'locale' => 'ar']);
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'بلا تصنيف', 'status' => Post::DRAFT, 'locale' => 'ar'])
        ->call('create')->assertHasNoFormErrors();

    expect(Post::query()->where('title', 'بلا تصنيف')->sole()->categories)->toBeEmpty();

    app(Settings::class)->set(DefaultCategory::KEY, $news->id);

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'مقالة جديدة', 'status' => Post::DRAFT, 'locale' => 'ar'])
        ->call('create')->assertHasNoFormErrors();

    $post = Post::query()->where('title', 'مقالة جديدة')->sole();
    expect($post->categories->pluck('id')->all())->toBe([$news->id]);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['categories' => [$other->id]])
        ->call('save')->assertHasNoFormErrors();

    expect($post->fresh()->categories->pluck('id')->all())->toBe([$other->id]);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['categories' => []])
        ->call('save')->assertHasNoFormErrors();

    expect($post->fresh()->categories->pluck('id')->all())->toBe([$news->id]);

    $this->withToken(coreSettingsToken($admin, ['content:write', 'content:read']))
        ->postJson('/api/v1/posts', ['title' => 'From the API', 'locale' => 'ar'])->assertCreated()
        ->assertJsonPath('data.categories.0.id', $news->id);

    $page = Post::factory()->page()->create();
    DefaultCategory::apply($page);
    $english->refresh();
    $englishPost = Post::factory()->create(['locale' => 'en']);
    DefaultCategory::apply($englishPost);

    expect($page->categories()->exists())->toBeFalse()
        ->and($englishPost->categories()->exists())->toBeFalse();
});

it('lists the chosen number of posts in the feed, with the full text when asked', function () {
    foreach (range(1, 4) as $i) {
        Post::factory()->published()->create(['title' => 'خبر رقم '.$i, 'published_at' => now()->subMinutes(10 - $i), 'excerpt' => 'ملخص '.$i]);
    }

    Hooks::filter('post.content', fn (string $html, Post $post) => '<p>النص الكامل '.$post->title.' ]]> نهاية</p>');

    $this->get('/feed')->assertOk()->assertSee('خبر رقم 1')->assertDontSee('content:encoded>', false);

    app(Settings::class)->setMany(['reading.feed_items' => 2, 'reading.feed_content' => 'full']);

    $xml = $this->get('/feed')->assertOk()->getContent();

    expect(substr_count($xml, '<item>'))->toBe(2)
        ->and($xml)->toContain('خبر رقم 4')->not->toContain('خبر رقم 2')
        ->toContain('<content:encoded><![CDATA[<p>النص الكامل خبر رقم 4 ]]]]><![CDATA[> نهاية</p>]]></content:encoded>')
        ->and(simplexml_load_string($xml))->not->toBeFalse();
});

it('saves the new settings and drops a category or page that does not exist', function () {
    $page = Post::factory()->page()->published()->create(['title' => 'الخصوصية']);
    $category = Category::query()->create(['name' => 'عام', 'slug' => 'general', 'locale' => 'ar']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->set('data.general.admin_email', 'office@example.com')
        ->set('data.writing.default_category', $category->id)
        ->set('data.privacy.page_id', $page->id)
        ->set('data.reading.feed_items', 15)
        ->set('data.reading.feed_content', 'full')
        ->call('save')->assertHasNoErrors();

    $settings = app(Settings::class);
    expect($settings->get('general.admin_email'))->toBe('office@example.com')
        ->and((int) $settings->get('writing.default_category'))->toBe($category->id)
        ->and((int) $settings->get('privacy.page_id'))->toBe($page->id)
        ->and((int) $settings->get('reading.feed_items'))->toBe(15)
        ->and($settings->get('reading.feed_content'))->toBe('full');

    Livewire::test(SiteSettings::class)
        ->set('data.general.admin_email', 'not an email')
        ->call('save')->assertHasErrors(['data.general.admin_email']);

    $category->delete();
    $page->update(['status' => Post::DRAFT]);
    Livewire::test(SiteSettings::class)
        ->assertSet('data.writing.default_category', null)
        ->assertSet('data.privacy.page_id', null)
        ->call('save')->assertHasNoErrors();

    expect($settings->get('writing.default_category'))->toBeNull()
        ->and($settings->get('privacy.page_id'))->toBeNull();
});
