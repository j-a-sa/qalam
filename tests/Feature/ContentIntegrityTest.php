<?php

use App\Core\Content\ContentRenderer;
use App\Core\Content\ReservedSlugs;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

it('never gives a page a slug that a fixed route answers', function (string $title) {
    $page = Post::factory()->page()->published()->create(['title' => $title, 'slug' => null]);

    expect($page->slug)->toBe($title.'-2');
    $this->get('/'.$page->slug)->assertOk();
})->with(['search', 'feed', 'admin', 'install', 'up', 'themes']);

it('keeps blog, category and tag free for pages, and does not reserve post slugs', function () {
    expect(Post::factory()->page()->create(['title' => 'blog', 'slug' => null])->slug)->toBe('blog')
        ->and(Post::factory()->create(['title' => 'search', 'slug' => null])->slug)->toBe('search')
        ->and(ReservedSlugs::isReserved('Search'))->toBeTrue()
        ->and(ReservedSlugs::isReserved('about'))->toBeFalse();
});

it('rejects a reserved slug typed in the page editor', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => 'بحث', 'slug' => 'search', 'status' => Post::DRAFT, 'locale' => 'ar'])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('does not store an empty rendering when the content cannot be rendered', function () {
    $broken = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => 'x']]];

    expect(app(ContentRenderer::class)->tryRender($broken))->toBeNull()
        ->and(app(ContentRenderer::class)->render($broken))->toBe('')
        ->and(app(ContentRenderer::class)->tryRender(null))->toBe('');

    $post = Post::factory()->published()->create(['content' => $broken]);
    expect($post->fresh()->content_html)->toBeNull();

    // Fixed content is rendered on the next save, because the stored HTML is still null.
    $post->forceFill(['title' => 'عنوان آخر'])->save();
    $post->content = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نص سليم']]]]];
    $post->save();
    expect($post->fresh()->content_html)->toContain('نص سليم');
});
