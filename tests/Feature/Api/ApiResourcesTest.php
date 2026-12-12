<?php

use App\Models\Category;
use App\Models\Media;
use App\Models\Menu;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function resourceToken(User $user, array $abilities): string
{
    app('auth')->forgetGuards();

    return $user->createToken('test', $abilities)->plainTextToken;
}

function pngUpload(string $name = 'photo.png'): UploadedFile
{
    $image = imagecreatetruecolor(40, 20);
    ob_start();
    imagepng($image);

    return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
}

it('lists categories and tags with counts of published posts only', function () {
    $news = Category::query()->create(['name' => 'News', 'locale' => 'ar']);
    $empty = Category::query()->create(['name' => 'Empty', 'locale' => 'ar']);
    Post::factory()->published()->create()->categories()->attach($news);
    Post::factory()->create()->categories()->attach($news);
    Tag::query()->create(['name' => 'Tech', 'locale' => 'en']);

    $this->getJson('/api/v1/categories?sort=-posts_count')
        ->assertOk()
        ->assertJsonPath('data.0.id', $news->id)
        ->assertJsonPath('data.0.posts_count', 1)
        ->assertJsonPath('data.0.taxonomy', 'category');
    $this->getJson('/api/v1/categories?hide_empty=1')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/categories/'.$empty->slug)->assertJsonPath('data.id', $empty->id);
    $this->getJson('/api/v1/tags?locale=en')->assertJsonPath('data.0.name', 'Tech')->assertJsonMissingPath('data.0.description');
});

it('lets only taxonomy managers write terms', function () {
    $editor = User::factory()->role('editor')->create();
    $author = User::factory()->role('author')->create();

    $this->withToken(resourceToken($author, ['content:write']))->postJson('/api/v1/categories', ['name' => 'X'])->assertForbidden();

    $token = resourceToken($editor, ['content:write']);
    $parent = $this->withToken($token)->postJson('/api/v1/categories', ['name' => 'Parent'])->assertCreated()->json('data.id');
    $child = $this->withToken($token)->postJson('/api/v1/categories', ['name' => 'Child', 'parent_id' => $parent, 'description' => 'D'])
        ->assertCreated()->assertJsonPath('data.parent_id', $parent)->json('data.id');
    $this->withToken($token)->patchJson('/api/v1/categories/'.$child, ['parent_id' => $child])->assertStatus(422);
    $this->withToken($token)->patchJson('/api/v1/tags/999', ['name' => 'x'])->assertNotFound();
    $tag = $this->withToken($token)->postJson('/api/v1/tags', ['name' => 'Laravel', 'locale' => 'en'])->assertCreated()->json('data.id');
    $this->withToken($token)->deleteJson('/api/v1/tags/'.$tag)->assertNoContent();
    expect(Tag::query()->count())->toBe(0)->and(Category::query()->count())->toBe(2);
});

it('uploads media, rejects disguised files and keeps authors to their own library', function () {
    Storage::fake('uploads');
    $author = User::factory()->role('author')->create();
    $other = User::factory()->role('author')->create();
    $token = resourceToken($author, ['media:write', 'content:read']);

    $id = $this->withToken($token)->post('/api/v1/media', [
        'file' => pngUpload('my photo.png'),
        'alt' => ['ar' => 'وصف', 'en' => 'Description'],
        'folder' => 'Events/2026',
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.mime', 'image/png')
        ->assertJsonPath('data.alt.en', 'Description')
        ->assertJsonPath('data.folder', 'Events/2026')
        ->json('data.id');

    $media = Media::query()->findOrFail($id);
    expect($media->uploaded_by)->toBe($author->id)
        ->and($media->original_name)->toBe('my photo.png')
        ->and(str_ends_with($media->path, '.png'))->toBeTrue()
        ->and($media->width)->toBe(40);

    $this->withToken($token)->post('/api/v1/media', ['file' => UploadedFile::fake()->createWithContent('shell.png', '<?php echo 1;')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['file']]);

    $this->withToken($token)->patchJson('/api/v1/media/'.$id, ['alt' => 'جديد', 'caption' => ['en' => 'Cap']])
        ->assertOk()->assertJsonPath('data.alt.ar', 'جديد')->assertJsonPath('data.alt.en', 'Description')->assertJsonPath('data.caption.en', 'Cap');
    $this->withToken($token)->patchJson('/api/v1/media/'.$id, ['alt' => ['fr' => 'x']])->assertStatus(422);

    $this->withToken($token)->postJson('/api/v1/media/move', ['ids' => [$id], 'folder' => 'Archive'])->assertOk()->assertJsonPath('data.moved', 1);
    $this->withToken($token)->getJson('/api/v1/media?folder=Archive')->assertJsonPath('meta.total', 1);
    $this->withToken($token)->getJson('/api/v1/media?type=document')->assertJsonPath('meta.total', 0);

    $otherToken = resourceToken($other, ['media:write', 'content:read']);
    $this->withToken($otherToken)->getJson('/api/v1/media')->assertJsonPath('meta.total', 0);
    $this->withToken($otherToken)->getJson('/api/v1/media/'.$id)->assertNotFound();
    $this->withToken($otherToken)->deleteJson('/api/v1/media/'.$id)->assertForbidden();
    $this->withToken($otherToken)->postJson('/api/v1/media/move', ['ids' => [$id], 'folder' => null])->assertForbidden();

    app('auth')->forgetGuards();
    $this->withoutToken()->getJson('/api/v1/media')->assertUnauthorized();

    $this->withToken(resourceToken($author, ['media:write']))->deleteJson('/api/v1/media/'.$id)->assertNoContent();
    expect(Media::query()->count())->toBe(0);
});

it('serves menus as trees and hides links to unpublished content from the public', function () {
    $published = Post::factory()->published()->page()->create(['title' => 'About']);
    $draft = Post::factory()->page()->create(['title' => 'Hidden']);
    $editor = User::factory()->role('editor')->create();
    $token = resourceToken($editor, ['content:write']);

    $id = $this->withToken($token)->postJson('/api/v1/menus', [
        'name' => 'Main',
        'location' => 'header',
        'items' => [
            ['type' => 'page', 'target_id' => $published->id, 'children' => [
                ['type' => 'custom', 'label' => 'Docs', 'url' => 'https://example.org/docs', 'open_new_tab' => true],
            ]],
            ['type' => 'page', 'target_id' => $draft->id],
        ],
    ])->assertCreated()->json('data.id');

    app('auth')->forgetGuards();
    $this->withoutToken()->getJson('/api/v1/menus/'.$id)
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.label', 'About')
        ->assertJsonPath('data.items.0.children.0.url', 'https://example.org/docs')
        ->assertJsonPath('data.items.0.children.0.open_new_tab', true);
    $this->getJson('/api/v1/menus?location=header')->assertJsonPath('meta.total', 1);

    $this->withToken($token)->patchJson('/api/v1/menus/'.$id, ['items' => [['type' => 'custom', 'label' => 'x', 'url' => 'javascript:alert(1)']]])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['items.0.url']]);
    $this->withToken($token)->patchJson('/api/v1/menus/'.$id, ['items' => [['type' => 'post', 'target_id' => 99999]]])->assertStatus(422);
    $this->withToken($token)->patchJson('/api/v1/menus/'.$id, ['name' => 'Renamed', 'items' => []])->assertOk()->assertJsonPath('data.items', []);
    $this->withToken($token)->deleteJson('/api/v1/menus/'.$id)->assertNoContent();
    expect(Menu::query()->count())->toBe(0);

    $this->withToken(resourceToken(User::factory()->role('author')->create(), ['content:write']))->postJson('/api/v1/menus', ['name' => 'x'])->assertForbidden();
});
