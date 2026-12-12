<?php

use App\Models\Category;
use App\Models\Post;
use App\Models\PostAutosave;
use App\Models\Tag;
use App\Models\User;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\URL;

function apiToken(User $user, array $abilities): string
{
    app('auth')->forgetGuards();

    return $user->createToken('test', $abilities)->plainTextToken;
}

function apiGuest(): void
{
    app('auth')->forgetGuards();
    test()->withoutToken();
}

it('lists only published posts to the public, newest first, with pagination meta', function () {
    $old = Post::factory()->published()->create(['title' => 'Old', 'published_at' => now()->subDays(3)]);
    $new = Post::factory()->published()->create(['title' => 'New', 'published_at' => now()->subDay()]);
    Post::factory()->create(['title' => 'Draft']);
    Post::factory()->published()->page()->create(['title' => 'A page']);

    $this->getJson('/api/v1/posts')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $new->id)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonMissingPath('data.0.content.document');
});

it('shows a published post by id or slug and hides drafts from the public', function () {
    $post = Post::factory()->published()->create(['slug' => 'hello-api']);
    $draft = Post::factory()->create();

    $this->getJson('/api/v1/posts/hello-api')->assertOk()->assertJsonPath('data.id', $post->id)->assertJsonPath('data.type', 'post');
    $this->getJson('/api/v1/posts/'.$post->id)->assertOk()->assertJsonPath('data.slug', 'hello-api');
    $this->getJson('/api/v1/posts/'.$draft->id)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json')->assertJsonPath('code', 'not_found');
    $this->getJson('/api/v1/pages/'.$post->id)->assertNotFound();
});

it('filters by category, tag, locale, author and search, and supports include and fields', function () {
    $author = User::factory()->create(['name' => 'Huda']);
    $category = Category::query()->create(['name' => 'News', 'locale' => 'ar']);
    $tag = Tag::query()->create(['name' => 'Tech', 'locale' => 'ar']);
    $match = Post::factory()->published()->create(['title' => 'Rocket launch', 'locale' => 'ar', 'author_id' => $author->id]);
    $match->categories()->attach($category);
    $match->tags()->attach($tag);
    Post::factory()->published()->create(['title' => 'Other', 'locale' => 'en']);

    $this->getJson('/api/v1/posts?category='.$category->slug)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $match->id);
    $this->getJson('/api/v1/posts?tag='.$tag->id)->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/posts?locale=en')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Other');
    $this->getJson('/api/v1/posts?author='.$author->slug)->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/posts?search=rocket')->assertJsonPath('meta.total', 1);

    $this->getJson('/api/v1/posts/'.$match->id.'?include=author,categories,tags')
        ->assertJsonPath('data.author.name', 'Huda')
        ->assertJsonMissingPath('data.author.email')
        ->assertJsonPath('data.categories.0.slug', $category->slug)
        ->assertJsonPath('data.tags.0.name', 'Tech');

    $this->getJson('/api/v1/posts/'.$match->id.'?fields=title')->assertExactJson(['data' => ['id' => $match->id, 'title' => 'Rocket launch']]);
});

it('rejects unknown sort and include values as problem details', function () {
    $this->getJson('/api/v1/posts?sort=password')
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'validation')
        ->assertJsonPath('status', 422)
        ->assertJsonStructure(['type', 'title', 'detail', 'instance', 'errors' => ['sort']]);

    $this->getJson('/api/v1/posts?include=secrets')->assertStatus(422)->assertJsonStructure(['errors' => ['include']]);
    $this->getJson('/api/v1/posts?status=draft')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
});

it('lets editors read drafts and authors only their own', function () {
    $editor = User::factory()->role('editor')->create();
    $author = User::factory()->role('author')->create();
    $mine = Post::factory()->create(['author_id' => $author->id, 'title' => 'Mine']);
    $theirs = Post::factory()->create(['author_id' => $editor->id, 'title' => 'Theirs']);

    $this->withToken(apiToken($editor, ['content:read']))->getJson('/api/v1/posts?status=draft')->assertJsonPath('meta.total', 2);
    $this->withToken(apiToken($author, ['content:read']))->getJson('/api/v1/posts?status=any')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine->id);
    $this->withToken(apiToken($author, ['content:read']))->getJson('/api/v1/posts/'.$theirs->id)->assertNotFound();
    $this->withToken(apiToken($author, ['content:read']))->getJson('/api/v1/posts/'.$mine->id)->assertOk()->assertJsonPath('data.content.document.type', 'doc');
});

it('filters public content through post.content but gives editors the raw html', function () {
    Hooks::filter('post.content', fn (string $html) => '<p>members only</p>');
    $post = Post::factory()->published()->create();
    $editor = User::factory()->role('editor')->create();

    $this->getJson('/api/v1/posts/'.$post->id)->assertJsonPath('data.content.html', '<p>members only</p>');
    $this->withToken(apiToken($editor, ['content:read']))->getJson('/api/v1/posts/'.$post->id)->assertJsonPath('data.content.html', $post->content_html);
});

it('requires a token, the ability and the permission to write', function () {
    $author = User::factory()->role('author')->create();
    $subscriberLike = User::factory()->create();

    apiGuest();
    $this->postJson('/api/v1/posts', ['title' => 'x'])->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
    $this->withToken(apiToken($author, ['content:read']))->postJson('/api/v1/posts', ['title' => 'x'])
        ->assertForbidden()->assertJsonPath('code', 'missing_ability')->assertJsonPath('ability', 'content:write');
    $this->withToken(apiToken($subscriberLike, ['content:write']))->postJson('/api/v1/posts', ['title' => 'x'])->assertForbidden()->assertJsonPath('code', 'forbidden');
    $this->withToken(apiToken($author, ['content:write']))->postJson('/api/v1/pages', ['title' => 'x'])->assertForbidden();
    expect(Post::query()->count())->toBe(0);
});

it('creates drafts for authors but only lets them publish their own posts when allowed', function () {
    $author = User::factory()->role('author')->create();
    $token = apiToken($author, ['content:write']);

    $this->withToken($token)->postJson('/api/v1/posts', ['title' => 'Draft by API', 'content_html' => '<p>Hello <strong>world</strong></p>'])
        ->assertCreated()
        ->assertHeader('Location')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.author_id', $author->id)
        ->assertJsonPath('data.content.document.type', 'doc');

    $post = Post::query()->sole();
    expect($post->content_html)->toContain('<strong>world</strong>');

    $this->withToken($token)->patchJson('/api/v1/posts/'.$post->id, ['status' => 'published'])->assertOk()->assertJsonPath('data.status', 'published');

    $other = Post::factory()->create(['author_id' => User::factory()->create()->id]);
    $this->withToken($token)->patchJson('/api/v1/posts/'.$other->id, ['title' => 'Hijack'])->assertForbidden();
    expect($other->fresh()->title)->not->toBe('Hijack');
});

it('stops a contributor from publishing and from changing the author', function () {
    config(['qalam.permissions.author' => array_values(array_diff(config('qalam.permissions.author'), ['posts.publish_own']))]);
    $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    $author = User::factory()->role('author')->create();
    $token = apiToken($author, ['content:write']);

    $this->withToken($token)->postJson('/api/v1/posts', ['title' => 'x', 'status' => 'published'])->assertForbidden();
    $this->withToken($token)->postJson('/api/v1/posts', ['title' => 'x', 'author_id' => User::factory()->create()->id])->assertForbidden();
    expect(Post::query()->count())->toBe(0);
});

it('lets editors create, update and delete posts and pages with terms and translations', function () {
    $editor = User::factory()->role('editor')->create();
    $token = apiToken($editor, ['content:write', 'content:read']);
    $category = Category::query()->create(['name' => 'News', 'locale' => 'ar']);
    $tag = Tag::query()->create(['name' => 'Tech', 'locale' => 'ar']);
    $arabic = Post::factory()->published()->create(['locale' => 'ar']);

    $id = $this->withToken($token)->postJson('/api/v1/posts', [
        'title' => 'English version',
        'locale' => 'en',
        'status' => 'published',
        'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hi']]]]],
        'categories' => [$category->id],
        'tags' => [$tag->id],
        'translation_of' => $arabic->id,
        'meta_title' => 'SEO title',
    ])->assertCreated()->assertJsonPath('data.status', 'published')->assertJsonPath('data.seo.title', 'SEO title')->json('data.id');

    $post = Post::query()->findOrFail($id);
    expect($post->categories->pluck('id')->all())->toBe([$category->id])
        ->and($post->translation_group)->not->toBeNull()
        ->and($arabic->fresh()->translation_group)->toBe($post->translation_group);

    $this->withToken($token)->getJson('/api/v1/posts/'.$id.'?include=translations')->assertJsonPath('data.translations.0.id', $arabic->id);

    $this->withToken($token)->patchJson('/api/v1/posts/'.$id, ['title' => 'Renamed', 'tags' => []])->assertOk()->assertJsonPath('data.title', 'Renamed');
    expect($post->fresh()->tags)->toHaveCount(0);

    $this->withToken($token)->postJson('/api/v1/pages', ['title' => 'About', 'categories' => [$category->id]])->assertStatus(422);
    $page = $this->withToken($token)->postJson('/api/v1/pages', ['title' => 'About', 'menu_order' => 2])->assertCreated()->json('data.id');
    $this->withToken($token)->patchJson('/api/v1/pages/'.$page, ['parent_id' => $page])->assertStatus(422);

    $this->withToken($token)->deleteJson('/api/v1/posts/'.$id)->assertNoContent();
    expect(Post::query()->find($id))->toBeNull()->and(Post::withTrashed()->find($id))->not->toBeNull();
});

it('rejects editor documents it cannot render', function () {
    $editor = User::factory()->role('editor')->create();

    $this->withToken(apiToken($editor, ['content:write']))
        ->postJson('/api/v1/posts', ['title' => 'x', 'content' => ['type' => 'paragraph']])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['content.type']]);
});

it('lists and restores revisions and keeps one autosave per user', function () {
    $editor = User::factory()->role('editor')->create();
    $post = Post::factory()->create(['title' => 'First']);
    $post->update(['title' => 'Second']);
    $read = apiToken($editor, ['content:read']);

    $revision = $this->withToken($read)->getJson('/api/v1/posts/'.$post->id.'/revisions')
        ->assertOk()->assertJsonPath('data.0.title', 'First')->assertJsonMissingPath('data.0.content')->json('data.0.id');
    $this->withToken($read)->getJson('/api/v1/revisions/'.$revision)->assertOk()->assertJsonPath('data.post_id', $post->id);
    $this->withToken($read)->postJson('/api/v1/revisions/'.$revision.'/restore')->assertForbidden();

    $write = apiToken($editor, ['content:write']);
    $this->withToken($write)->postJson('/api/v1/revisions/'.$revision.'/restore')->assertOk()->assertJsonPath('data.title', 'First');

    $this->withToken($write)->putJson('/api/v1/posts/'.$post->id.'/autosave', ['title' => 'Unsaved'])->assertOk()->assertJsonPath('data.title', 'Unsaved');
    $this->withToken($write)->putJson('/api/v1/posts/'.$post->id.'/autosave', ['title' => 'Unsaved 2'])->assertOk();
    expect(PostAutosave::query()->count())->toBe(1);
    $this->withToken($write)->getJson('/api/v1/posts/'.$post->id.'/autosave')->assertJsonPath('data.title', 'Unsaved 2');
    $this->withToken($write)->deleteJson('/api/v1/posts/'.$post->id.'/autosave')->assertNoContent();
    $this->withToken($write)->getJson('/api/v1/posts/'.$post->id.'/autosave')->assertNotFound();
});

it('gives signed preview links for drafts that expire', function () {
    $editor = User::factory()->role('editor')->create();
    $draft = Post::factory()->create(['title' => 'Secret draft']);
    Hooks::filter('post.content', fn () => '<p>gated</p>');

    $url = $this->withToken(apiToken($editor, ['content:read']))->postJson('/api/v1/posts/'.$draft->id.'/preview-link')->assertOk()->json('data.url');

    apiGuest();
    $this->getJson($url)->assertOk()->assertJsonPath('data.title', 'Secret draft')->assertJsonPath('data.content.html', $draft->content_html)->assertJsonMissingPath('data.content.document');
    $this->getJson('/api/v1/preview/'.$draft->id)->assertForbidden()->assertJsonPath('code', 'invalid_signature');

    $expired = URL::temporarySignedRoute('api.preview', now()->subMinute(), ['post' => $draft->id]);
    $this->getJson($expired)->assertForbidden();
});

it('limits authors to their own drafts of custom content types too', function () {
    \App\Content\ContentTypes::forget();
    \App\Content\Models\ContentType::query()->create(['name' => 'Book', 'plural' => 'Books', 'slug' => 'books']);
    \App\Content\ContentTypes::forget();

    $editor = User::factory()->role('editor')->create();
    $author = User::factory()->role('author')->create();
    $mine = Post::factory()->create(['type' => 'books', 'author_id' => $author->id, 'title' => 'Mine']);
    Post::factory()->create(['type' => 'books', 'author_id' => $editor->id, 'title' => 'Theirs']);

    $this->withToken(apiToken($editor, ['content:read']))->getJson('/api/v1/content/books?status=draft')->assertOk()->assertJsonPath('meta.total', 2);
    $this->withToken(apiToken($author, ['content:read']))->getJson('/api/v1/content/books?status=any')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine->id);
});

it('keeps the API closed to anonymous callers while the site is in coming-soon mode', function () {
    Post::factory()->published()->create(['title' => 'Hidden launch']);
    app(\App\Core\Settings\Settings::class)->set('maintenance.mode', 'coming_soon');

    $this->getJson('/api/v1/posts')->assertStatus(503)->assertJsonPath('type', fn ($type) => str_contains((string) $type, 'maintenance'))->assertDontSee('Hidden launch');
    $this->withToken(apiToken(User::factory()->role('editor')->create(), ['content:read']))->getJson('/api/v1/posts')->assertOk()->assertSee('Hidden launch');
});

it('lets the post-update health check read the API while maintenance mode is on', function () {
    Post::factory()->published()->create(['title' => 'Still served']);
    app(\App\Core\Settings\Settings::class)->set('maintenance.mode', 'maintenance');
    \Illuminate\Support\Facades\Cache::put('qalam.update_health_token', 'health-token-123', 60);

    $this->getJson('/api/v1/posts')->assertStatus(503);
    $this->getJson('/api/v1/posts', [\App\Core\Maintenance\MaintenanceMode::HEALTH_HEADER => 'wrong'])->assertStatus(503);
    $this->getJson('/api/v1/posts', [\App\Core\Maintenance\MaintenanceMode::HEALTH_HEADER => 'health-token-123'])->assertOk()->assertSee('Still served');
});

it('expands blocks through content.blocks inside post.content, after the access gates and before later filters', function () {
    $seen = [];
    Hooks::filter('content.blocks', function (string $html, ...$args) use (&$seen) {
        $seen[] = $args;

        return str_replace('<div data-test-block></div>', '<form>signup</form>', $html);
    });
    Hooks::filter('post.content', fn (string $html) => $html.'<div data-test-block></div>', 5);
    Hooks::filter('post.content', fn (string $html) => $html.(str_contains($html, '<form>signup</form>') ? '<i>after</i>' : '<i>before</i>'), 20);
    $post = Post::factory()->published()->create();

    $html = $this->getJson('/api/v1/posts/'.$post->id)->assertOk()->json('data.content.html');

    expect($html)->toContain('<form>signup</form><i>after</i>')->not->toContain('data-test-block')
        ->and($seen)->toBe([[]])
        ->and(Hooks::applyFilters('content.blocks', '<p><div data-test-block></div></p>'))->toBe('<p><form>signup</form></p>');
});
