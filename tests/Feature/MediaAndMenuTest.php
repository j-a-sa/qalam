<?php

use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use Illuminate\Support\Facades\Storage;

it('generates image sizes when an image is added', function () {
    Storage::fake('uploads');
    $disk = Storage::disk('uploads');

    $image = imagecreatetruecolor(2000, 1000);
    ob_start();
    imagejpeg($image);
    $disk->put('2026/11/photo.jpg', ob_get_clean());

    $media = Media::query()->create([
        'disk' => 'uploads',
        'path' => '2026/11/photo.jpg',
        'filename' => 'photo.jpg',
        'original_name' => 'صورة.jpg',
        'mime' => 'image/jpeg',
        'size' => $disk->size('2026/11/photo.jpg'),
        'alt' => ['ar' => 'وصف', 'en' => 'Description'],
    ])->fresh();

    expect($media->width)->toBe(2000)
        ->and($media->height)->toBe(1000)
        ->and($media->variants['thumbnail'])->toMatchArray(['width' => 150, 'height' => 150])
        ->and($media->variants['medium'])->toMatchArray(['width' => 768, 'height' => 384])
        ->and($media->variants['large'])->toMatchArray(['width' => 1536, 'height' => 768])
        ->and($disk->exists('2026/11/photo-thumbnail.jpg'))->toBeTrue()
        ->and($media->altText('en'))->toBe('Description')
        ->and($media->url('medium'))->toContain('photo-medium.jpg');

    $media->delete();

    expect($disk->exists('2026/11/photo.jpg'))->toBeFalse()
        ->and($disk->exists('2026/11/photo-thumbnail.jpg'))->toBeFalse();
});

it('does not upscale small images', function () {
    Storage::fake('uploads');
    $image = imagecreatetruecolor(300, 200);
    ob_start();
    imagepng($image);
    Storage::disk('uploads')->put('small.png', ob_get_clean());

    $media = Media::query()->create([
        'path' => 'small.png', 'filename' => 'small.png', 'original_name' => 'small.png', 'mime' => 'image/png', 'size' => 1,
    ])->fresh();

    expect(array_keys($media->variants))->toBe(['thumbnail']);
});

it('builds nested menus and resolves item links', function () {
    $page = Post::factory()->page()->create(['title' => 'من نحن', 'slug' => null]);
    $menu = Menu::query()->create(['name' => 'رئيسية', 'location' => 'primary', 'locale' => 'ar']);

    $about = $menu->rootItems()->create(['type' => 'page', 'target_id' => $page->id, 'sort' => 1]);
    $about->children()->create(['type' => 'custom', 'label' => 'تواصل', 'url' => '/contact', 'sort' => 1]);

    $loaded = Menu::forLocation('primary', 'ar');

    expect($loaded->rootItems)->toHaveCount(1)
        ->and($loaded->rootItems->first()->displayLabel())->toBe('من نحن')
        ->and($loaded->rootItems->first()->href())->toEndWith('/'.rawurlencode($page->slug))
        ->and($loaded->rootItems->first()->children->first()->menu_id)->toBe($menu->id)
        ->and(MenuItem::query()->count())->toBe(2);
});
