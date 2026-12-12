<?php

use App\Filament\Pages\Plugins\MarketConnection;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\Posts\RevisionsRelationManager;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

function paragraph(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

// Trash

it('lets an author trash and restore their own post from the list', function () {
    $author = User::factory()->role('author')->create();
    $post = Post::factory()->create(['author_id' => $author->id, 'status' => Post::PUBLISHED, 'title' => 'مقالتي']);
    $this->get('/blog/'.$post->slug)->assertOk();

    $this->actingAs($author);

    Livewire::test(ListPosts::class)->callAction(TestAction::make(DeleteAction::class)->table($post));
    expect($post->fresh()->trashed())->toBeTrue();

    auth()->logout();
    $this->get('/blog/'.$post->slug)->assertNotFound();

    $this->actingAs($author);
    Livewire::test(ListPosts::class)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$post])
        ->callAction(TestAction::make(RestoreAction::class)->table($post));

    expect($post->fresh()->trashed())->toBeFalse();

    auth()->logout();
    $this->get('/blog/'.$post->slug)->assertOk();
});

it('hides other people\'s trashed posts from an author', function () {
    $author = User::factory()->role('author')->create();
    $other = Post::factory()->create(['title' => 'مقالة غيري']);
    $other->delete();

    $this->actingAs($author);

    Livewire::test(ListPosts::class)
        ->filterTable('trashed', false)
        ->assertCanNotSeeTableRecords([$other]);
});

it('does not let an author trash a post they do not own', function () {
    $author = User::factory()->role('author')->create();
    $other = Post::factory()->create();

    expect($author->can('delete', $other))->toBeFalse()
        ->and($author->can('restore', $other))->toBeFalse();
});

it('lets an editor trash anyone\'s post and any page', function () {
    $editor = User::factory()->role('editor')->create();
    $post = Post::factory()->create();
    $page = Post::factory()->create(['type' => Post::TYPE_PAGE]);

    $this->actingAs($editor);

    Livewire::test(ListPosts::class)->callAction(TestAction::make(DeleteAction::class)->table($post));
    Livewire::test(ListPages::class)->callAction(TestAction::make(DeleteAction::class)->table($page));

    expect($post->fresh()->trashed())->toBeTrue()
        ->and($page->fresh()->trashed())->toBeTrue();
});

it('drops a trashed post from the feed, sitemap and search', function () {
    $post = Post::factory()->create(['status' => Post::PUBLISHED, 'title' => 'مقالة محذوفة فريدة']);
    $post->delete();

    $this->get('/feed')->assertOk()->assertDontSee('مقالة محذوفة فريدة');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee(rawurlencode($post->slug), false);
    $this->get('/search?q='.urlencode('فريدة'))->assertOk()->assertDontSee('مقالة محذوفة فريدة');
});

it('offers restore on the edit screen of a trashed post', function () {
    $admin = User::factory()->role('admin')->create();
    $post = Post::factory()->create(['author_id' => $admin->id]);
    $post->delete();

    $this->actingAs($admin);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertActionHidden(DeleteAction::class)
        ->callAction(RestoreAction::class);

    expect($post->fresh()->trashed())->toBeFalse();
});

// Roles

it('keeps editors and authors out of site administration', function (string $role, string $url) {
    $this->actingAs(User::factory()->role($role)->create())->get($url)->assertForbidden();
})->with(['editor', 'author'])->with([
    '/admin/users', '/admin/settings', '/admin/plugins', '/admin/marketplace',
    '/admin/appearance/themes', '/admin/appearance/theme', '/admin/updates',
]);

it('keeps editors and authors out of an active plugin\'s settings', function (string $role) {
    app(\App\Plugins\PluginManager::class)->activate('hello-qalam');

    $this->actingAs(User::factory()->role($role)->create())
        ->get('/admin/plugins/settings?plugin=hello-qalam')
        ->assertForbidden();
})->with(['editor', 'author']);

it('keeps the market connection page from editors and authors', function (string $role) {
    $this->actingAs(User::factory()->role($role)->create());

    $this->get('/admin/plugins/market-connection')->assertForbidden();
    Livewire::test(MarketConnection::class)->assertForbidden();
})->with(['editor', 'author']);

it('lets editors and authors use their own screens', function (string $role, string $url) {
    $this->actingAs(User::factory()->role($role)->create())->get($url)->assertOk();
})->with([
    ['editor', '/admin'], ['editor', '/admin/posts'], ['editor', '/admin/pages'], ['editor', '/admin/media'], ['editor', '/admin/menus'], ['editor', '/admin/tags'], ['editor', '/admin/profile'],
    ['author', '/admin'], ['author', '/admin/posts'], ['author', '/admin/posts/create'], ['author', '/admin/media'], ['author', '/admin/profile'],
]);

it('ignores an author change sent from the editor', function () {
    $author = User::factory()->role('author')->create();
    $someoneElse = User::factory()->role('admin')->create();
    $post = Post::factory()->create(['author_id' => $author->id]);

    $this->actingAs($author);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->set('data.author_id', $someoneElse->id)
        ->fillForm(['title' => 'تعديل'])
        ->call('save');

    expect($post->fresh()->author_id)->toBe($author->id);
});

it('lets an author delete only their own media', function () {
    $author = User::factory()->role('author')->create();
    $media = fn (int $by) => Media::query()->createQuietly([
        'disk' => 'public', 'path' => "x/{$by}.jpg", 'filename' => "{$by}.jpg", 'original_name' => "{$by}.jpg",
        'mime' => 'image/jpeg', 'size' => 1, 'uploaded_by' => $by,
    ]);
    $mine = $media($author->id);
    $theirs = $media(User::factory()->create()->id);

    expect($author->can('delete', $mine))->toBeTrue()
        ->and($author->can('delete', $theirs))->toBeFalse()
        ->and($author->can('update', $theirs))->toBeFalse();
});

it('does not let an author publish a post as a page or edit pages', function () {
    $author = User::factory()->role('author')->create();
    $page = Post::factory()->create(['type' => Post::TYPE_PAGE, 'author_id' => $author->id]);

    expect($author->can('update', $page))->toBeFalse()
        ->and($author->can('delete', $page))->toBeFalse();
    $this->actingAs($author)->get("/admin/pages/{$page->id}/edit")->assertForbidden();
});

// Revisions

it('restores a revision from the editor', function () {
    $author = User::factory()->role('author')->create();
    $post = Post::factory()->create(['author_id' => $author->id, 'title' => 'الأصل', 'content' => paragraph('النص الأول'), 'status' => Post::PUBLISHED]);

    $this->actingAs($author);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['title' => 'معدل', 'content' => paragraph('النص الثاني')])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($post->fresh()->title)->toBe('معدل');
    $revision = $post->revisions()->firstOrFail();

    Livewire::test(RevisionsRelationManager::class, ['ownerRecord' => $post->fresh(), 'pageClass' => EditPost::class])
        ->assertCanSeeTableRecords([$revision])
        ->callAction(TestAction::make('restore')->table($revision));

    $fresh = $post->fresh();
    expect($fresh->title)->toBe('الأصل')
        ->and($fresh->content_html)->toContain('النص الأول')
        // The restore itself is a change, so the edited version stays recoverable.
        ->and($fresh->revisions()->latest('id')->first()->title)->toBe('معدل');

    auth()->logout();
    $this->get('/blog/'.$fresh->slug)->assertOk()->assertSee('النص الأول')->assertDontSee('النص الثاني');
});

it('lets an editor restore a revision of someone else\'s post', function () {
    $post = Post::factory()->create(['title' => 'الأصل']);
    $post->update(['title' => 'معدل']);

    $this->actingAs(User::factory()->role('editor')->create());

    Livewire::test(RevisionsRelationManager::class, ['ownerRecord' => $post->fresh(), 'pageClass' => EditPost::class])
        ->callAction(TestAction::make('restore')->table($post->revisions()->first()));

    expect($post->fresh()->title)->toBe('الأصل');
});

// Summaries

it('keeps words apart when turning content into plain text', function () {
    expect(qalam_plain_text('<table><tr><td>الأول</td><td>الثاني</td></tr></table><p>فقرة</p><h2>عنوان</h2><ul><li>أ</li><li>ب</li></ul>سطر<br>جديد&nbsp;هنا'))
        ->toBe('الأول الثاني فقرة عنوان أ ب سطر جديد هنا');
});

it('does not glue table cells together in automatic summaries', function () {
    $table = ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
        ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'الخلية١']]]]],
        ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'الخلية٢']]]]],
    ]]]];
    $post = Post::factory()->create(['status' => Post::PUBLISHED, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => [$table]]]);

    expect(\App\Themes\ViewData::post($post)['excerpt'])->toContain('الخلية١ الخلية٢');
    $this->get('/feed')->assertSee('الخلية١ الخلية٢');
    $this->get('/blog/'.$post->slug)->assertSee('content="الخلية١ الخلية٢', false);
});

// Scheduling

it('schedules a post from the editor and publishes it on time', function () {
    $author = User::factory()->role('author')->create();
    $this->actingAs($author);

    Livewire::test(CreatePost::class)
        ->fillForm([
            'title' => 'مقالة مجدولة',
            'status' => Post::SCHEDULED,
            // The picker works in the site's timezone (Asia/Riyadh, UTC+3).
            'published_at' => now('Asia/Riyadh')->addHours(3)->format('Y-m-d H:i:00'),
            'locale' => 'ar',
            'content' => paragraph('نص مجدول'),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('title', 'مقالة مجدولة')->firstOrFail();
    expect($post->status)->toBe(Post::SCHEDULED)
        ->and($post->published_at->diffInMinutes(now()->addHours(3), true))->toBeLessThan(2);

    auth()->logout();
    $this->get('/blog/'.$post->slug)->assertNotFound();
    $this->get('/')->assertOk()->assertDontSee('مقالة مجدولة');
    $this->get('/feed')->assertDontSee('مقالة مجدولة');

    $this->travel(4)->hours();
    $this->artisan('qalam:publish-scheduled')->assertSuccessful();

    $this->get('/blog/'.$post->slug)->assertOk()->assertSee('نص مجدول');
    $this->get('/')->assertSee('مقالة مجدولة');
});

it('keeps a scheduled post off the site while its author can still edit it', function () {
    $author = User::factory()->role('author')->create();
    $post = Post::factory()->create(['author_id' => $author->id, 'status' => Post::SCHEDULED, 'published_at' => now()->addDay()]);

    $this->get('/blog/'.$post->slug)->assertNotFound();
    $this->actingAs($author)->get("/admin/posts/{$post->id}/edit")->assertOk();
});
