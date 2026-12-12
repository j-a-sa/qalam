<?php

use App\Models\Post;
use App\Models\PostRevision;
use App\Models\User;

it('generates a unique Arabic slug from the title', function () {
    $first = Post::factory()->create(['title' => 'مرحباً بكم في قلم', 'slug' => null]);
    $second = Post::factory()->create(['title' => 'مرحباً بكم في قلم', 'slug' => null]);
    $page = Post::factory()->page()->create(['title' => 'مرحباً بكم في قلم', 'slug' => null]);

    expect($first->slug)->toBe('مرحبا-بكم-في-قلم')
        ->and($second->slug)->toBe('مرحبا-بكم-في-قلم-2')
        ->and($page->slug)->toBe('مرحبا-بكم-في-قلم');
});

it('keeps trashed slugs reserved', function () {
    Post::factory()->create(['title' => 'قلم', 'slug' => null])->delete();

    expect(Post::factory()->create(['title' => 'قلم', 'slug' => null])->slug)->toBe('قلم-2');
});

it('renders JSON content to HTML and builds normalized search text', function () {
    $post = Post::factory()->create([
        'title' => 'المدرسة الأولى',
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'إسلامٌ ومستشفى']]],
        ]],
    ]);

    expect($post->content_html)->toContain('<p>')->toContain('إسلامٌ ومستشفى')
        ->and($post->search_text)->toContain('المدرسه الاولي')->toContain('اسلام ومستشفي');
});

it('derives text direction from the post language', function () {
    expect(Post::factory()->create(['locale' => 'ar'])->direction)->toBe('rtl')
        ->and(Post::factory()->create(['locale' => 'en'])->direction)->toBe('ltr')
        ->and(Post::factory()->create(['locale' => 'en', 'direction' => 'rtl'])->direction)->toBe('rtl');
});

it('stores a revision when content changes and keeps only the latest twenty', function () {
    $post = Post::factory()->create(['title' => 'v0']);

    foreach (range(1, 25) as $i) {
        $post->update(['title' => 'v'.$i]);
    }

    expect($post->revisions()->count())->toBe(Post::MAX_REVISIONS)
        ->and($post->revisions()->latest('id')->first()->title)->toBe('v24');
});

it('does not create a revision for status-only changes', function () {
    $post = Post::factory()->create();
    $post->update(['status' => Post::PRIVATE]);

    expect(PostRevision::query()->count())->toBe(0);
});

it('restores a revision', function () {
    $post = Post::factory()->create(['title' => 'الأصل']);
    $post->update(['title' => 'معدل']);

    $post->restoreRevision($post->revisions()->first());

    expect($post->fresh()->title)->toBe('الأصل');
});

it('sets the publish date when publishing', function () {
    $post = Post::factory()->create(['status' => Post::PUBLISHED, 'published_at' => null]);

    expect($post->published_at)->not->toBeNull()
        ->and(Post::query()->published()->count())->toBe(1);
});

it('keeps future scheduled posts hidden until the scheduler publishes them', function () {
    $post = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addHour()]);

    expect($post->status)->toBe(Post::SCHEDULED)
        ->and(Post::query()->published()->count())->toBe(0);

    $this->travel(2)->hours();
    $this->artisan('qalam:publish-scheduled')->expectsOutput('1')->assertSuccessful();

    expect($post->fresh()->status)->toBe(Post::PUBLISHED)
        ->and(Post::query()->published()->count())->toBe(1);
});

it('publishes immediately when a scheduled date is already in the past', function () {
    $post = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->subMinute()]);

    expect($post->status)->toBe(Post::PUBLISHED);
});

it('links posts to their author', function () {
    $user = User::factory()->create();
    Post::factory()->count(2)->create(['author_id' => $user->id]);

    expect($user->posts()->count())->toBe(2);
});

it('renders imported content whose text repeats the same mark', function () {
    $post = Post::factory()->create(['content' => ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Bold', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => ' twice', 'marks' => [['type' => 'bold'], ['type' => 'bold']]],
            ['type' => 'text', 'text' => ' plain'],
        ]],
    ]]]);

    expect($post->content_html)->toContain('<strong>Bold twice</strong>')->toContain('plain');
});

it('allows deeply nested lists in the editor payload', function () {
    expect(config('livewire.payload.max_nesting_depth'))->toBeGreaterThanOrEqual(64);
});
