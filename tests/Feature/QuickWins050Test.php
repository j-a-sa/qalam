<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Plugins\Hooks;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

function qw050Settings(array $overrides = []): array
{
    return array_replace_recursive([
        'general' => ['site_title' => 'موقعي', 'tagline' => null, 'default_locale' => 'ar', 'logo' => null, 'favicon' => null],
        'datetime' => ['calendar' => 'gregorian', 'preset' => 'long', 'custom_format' => null, 'time_format' => '12', 'numerals' => 'western', 'timezone' => 'Asia/Riyadh', 'first_day_of_week' => 'sunday'],
        'reading' => ['front_page' => 'posts', 'front_page_id' => null, 'posts_page_id' => null],
        'seo' => ['meta_description' => null, 'allow_indexing' => true],
        'mail' => ['mailer' => 'mail', 'host' => null, 'port' => 587, 'encryption' => 'tls', 'username' => null, 'password' => null, 'from_address' => null, 'from_name' => null],
        'code' => ['head' => null, 'body_start' => null, 'body_end' => null],
    ], $overrides);
}

it('adds site-wide and per-page custom code in the right places', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->fillForm(qw050Settings(['code' => [
            'head' => '<meta name="site-verification" content="abc123">',
            'body_start' => '<noscript id="gtm-ns"></noscript>',
            'body_end' => '<script id="chat-widget"></script>',
        ]]))
        ->call('save')
        ->assertHasNoFormErrors();

    Post::factory()->page()->published()->create(['slug' => 'offer', 'custom_code' => ['head' => '<meta name="page-only" content="1">', 'body_end' => '<script id="page-pixel"></script>']]);
    Post::factory()->page()->published()->create(['slug' => 'about']);

    $html = $this->get('/offer')->assertOk()->getContent();
    [$head, $body] = explode('</head>', $html, 2);

    expect($head)->toContain('name="site-verification"')->toContain('name="page-only"')
        ->and(preg_match('/<body\b[^>]*>\s*<noscript id="gtm-ns">/', $body))->toBe(1)
        ->and($body)->toMatch('/<script nonce="[^"]+" id="chat-widget"><\/script>/')->toMatch('/<script nonce="[^"]+" id="page-pixel"><\/script>/')
        ->and(strpos($body, 'chat-widget'))->toBeLessThan(strpos($body, 'page-pixel'))
        ->and(strpos($body, 'page-pixel'))->toBeLessThan(strrpos($body, '</body>'));

    expect($this->get('/about')->getContent())->toContain('chat-widget')->not->toContain('page-pixel')->not->toContain('page-only');
});

it('lets only settings managers edit custom code, and never on the demo', function () {
    $post = Post::factory()->create(['custom_code' => ['head' => '<meta name="keep" content="1">']]);

    $this->actingAs(User::factory()->role('editor')->create());
    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertFormFieldHidden('custom_code.head')
        ->fillForm(['title' => 'تعديل المحرر'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($post->fresh()->custom_code)->toBe(['head' => '<meta name="keep" content="1">']);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])->assertFormFieldVisible('custom_code.head');

    config(['qalam.demo.enabled' => true]);
    app(Settings::class)->set('code.head', '<meta name="demo-leak" content="1">');
    Post::factory()->published()->create(['slug' => 'demo-post']);
    expect($this->get('/blog/demo-post')->getContent())->not->toContain('demo-leak');
});

it('duplicates a post into a draft with its content, SEO, terms and code', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    $seen = null;
    Hooks::action('post.duplicated', function (Post $copy, Post $original) use (&$seen) {
        $seen = [$copy->id, $original->id];
    });

    $original = Post::factory()->published()->create([
        'title' => 'مقالة الأصل', 'slug' => 'original', 'excerpt' => 'ملخص', 'meta_title' => 'عنوان SEO', 'meta_description' => 'وصف',
        'noindex' => true, 'translation_group' => '01JABCDEFGHJKMNPQRSTVWXYZ0', 'custom_code' => ['head' => '<meta name="x" content="1">'],
        'author_id' => User::factory()->create()->id,
    ]);
    $original->categories()->sync([Category::query()->create(['name' => 'أخبار'])->id]);
    $original->tags()->sync([Tag::query()->create(['name' => 'تقنية'])->id]);

    Livewire::test(ListPosts::class)->callAction(TestAction::make('duplicate')->table($original))->assertHasNoErrors();

    $copy = Post::query()->whereKeyNot($original->id)->latest('id')->firstOrFail();
    expect($copy)
        ->title->toBe('مقالة الأصل (نسخة)')
        ->slug->not->toBe('original')
        ->status->toBe(Post::DRAFT)
        ->published_at->toBeNull()
        ->translation_group->toBeNull()
        ->author_id->toBe($admin->id)
        ->excerpt->toBe('ملخص')
        ->meta_title->toBe('عنوان SEO')
        ->noindex->toBeTrue()
        ->custom_code->toBe(['head' => '<meta name="x" content="1">'])
        ->content->toBe($original->content)
        ->and($copy->categories->pluck('name')->all())->toBe(['أخبار'])
        ->and($copy->tags->pluck('name')->all())->toBe(['تقنية'])
        ->and($seen)->toBe([$copy->id, $original->id])
        ->and($original->fresh()->status)->toBe(Post::PUBLISHED);
});

it('offers Duplicate on pages and only to staff who may create that kind of content', function () {
    $page = Post::factory()->page()->published()->create(['title' => 'من نحن']);
    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])->callAction('duplicate');
    expect(Post::query()->ofType(Post::TYPE_PAGE)->where('title', 'من نحن (نسخة)')->where('status', Post::DRAFT)->exists())->toBeTrue();

    $author = User::factory()->role('author')->create();
    $theirs = Post::factory()->create(['author_id' => $author->id]);
    $others = Post::factory()->create();
    $this->actingAs($author);
    Livewire::test(EditPost::class, ['record' => $theirs->getRouteKey()])->assertActionVisible('duplicate');
    Livewire::test(ListPosts::class)->assertCanNotSeeTableRecords([$others]);

    $author->syncRoles([]);
    $author->givePermissionTo(['access admin', 'posts.view_any', 'posts.edit_own']);
    Livewire::test(EditPost::class, ['record' => $theirs->getRouteKey()])->assertActionHidden('duplicate');
});
