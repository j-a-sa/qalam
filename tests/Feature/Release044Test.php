<?php

use App\Models\Post;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
});

it('accepts an image path that a page section already stores in the post content', function () {
    Storage::disk('uploads')->put('sections/2026/10/hero.jpg', 'x');
    Storage::disk('uploads')->put('blueway/hero.jpg', 'x');
    $post = Post::factory()->create(['content' => ['type' => 'doc', 'content' => [
        ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-hero', 'config' => ['heading' => 'أهلاً', 'image' => 'sections/2026/10/hero.jpg']]],
        ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-split', 'config' => ['heading' => 'من نحن', 'image' => 'blueway/hero.jpg']]],
    ]]]);
    $disk = Storage::disk('uploads');

    expect(AppServiceProvider::storedOnRecord('sections/2026/10/hero.jpg', $post->fresh(), $disk))->toBeTrue()
        ->and(AppServiceProvider::storedOnRecord('blueway/hero.jpg', $post->fresh(), $disk))->toBeTrue();
});

it('still refuses paths the record does not store, missing files and path tricks', function () {
    Storage::disk('uploads')->put('sections/2026/10/hero.jpg', 'x');
    Storage::disk('uploads')->put('other/secret.jpg', 'x');
    $post = Post::factory()->create(['content' => ['type' => 'doc', 'content' => [
        ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-hero', 'config' => ['image' => 'sections/2026/10/hero.jpg']]],
        ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-split', 'config' => ['image' => 'sections/2026/10/gone.jpg']]],
    ]]]);
    $disk = Storage::disk('uploads');

    expect(AppServiceProvider::storedOnRecord('other/secret.jpg', $post->fresh(), $disk))->toBeFalse()
        ->and(AppServiceProvider::storedOnRecord('sections/2026/10/gone.jpg', $post->fresh(), $disk))->toBeFalse()
        ->and(AppServiceProvider::storedOnRecord('sections/2026/10/../../../other/secret.jpg', $post->fresh(), $disk))->toBeFalse()
        ->and(AppServiceProvider::storedOnRecord('', $post->fresh(), $disk))->toBeFalse();
});

it('reads the saved value, not an unsaved change made in the form', function () {
    Storage::disk('uploads')->put('other/secret.jpg', 'x');
    $post = Post::factory()->create(['content' => ['type' => 'doc', 'content' => []]]);
    $post->content = ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-hero', 'config' => ['image' => 'other/secret.jpg']]]]];

    expect(AppServiceProvider::storedOnRecord('other/secret.jpg', $post, Storage::disk('uploads')))->toBeFalse();
});
