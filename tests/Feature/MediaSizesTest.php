<?php

use App\Core\Settings\Settings;
use App\Core\Tools\ToolRunner;
use App\Filament\Pages\SiteSettings;
use App\Models\Media;
use App\Models\ToolRun;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function sizedJpeg(int $width, int $height, string $path): Media
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 200, 60, 60));
    ob_start();
    imagejpeg($image, null, 90);
    Storage::disk('uploads')->put($path, ob_get_clean());

    return Media::query()->create([
        'disk' => 'uploads', 'path' => $path, 'filename' => basename($path), 'original_name' => basename($path),
        'mime' => 'image/jpeg', 'size' => Storage::disk('uploads')->size($path),
    ])->fresh();
}

beforeEach(fn () => Storage::fake('uploads'));

it('makes the sizes chosen in Settings for new uploads', function () {
    expect(Media::sizes())->toBe(Media::SIZES);

    $default = sizedJpeg(1600, 1000, '2026/12/default.jpg');
    expect($default->variants['thumbnail'])->toMatchArray(['width' => 150, 'height' => 150])
        ->and($default->variants['medium'])->toMatchArray(['width' => 768, 'height' => 480]);

    app(Settings::class)->setMany(['media.thumbnail_width' => 300, 'media.thumbnail_height' => 200, 'media.thumbnail_crop' => false, 'media.medium_width' => 400, 'media.medium_height' => '9', 'media.large_width' => 'x']);

    expect(Media::sizes())->toBe(['thumbnail' => [300, 200, false], 'medium' => [400, 16, false], 'large' => [1536, 1536, false]]);

    app(Settings::class)->set('media.medium_height', 400);
    $custom = sizedJpeg(1600, 1000, '2026/12/custom.jpg');

    expect($custom->variants['thumbnail'])->toMatchArray(['width' => 300, 'height' => 188])
        ->and($custom->variants['medium'])->toMatchArray(['width' => 400, 'height' => 250])
        ->and($custom->variants['large'])->toMatchArray(['width' => 1536, 'height' => 960]);
});

it('regenerates existing images with the new sizes and deletes copies they no longer need', function () {
    $media = sizedJpeg(1600, 1000, '2026/12/photo.jpg');
    $oldLarge = $media->variants['large']['path'];
    $oldPaths = $media->storedPaths();

    app(Settings::class)->setMany(['media.medium_width' => 500, 'media.medium_height' => 500, 'media.large_width' => 2000, 'media.large_height' => 2000]);

    $runner = app(ToolRunner::class);
    $run = $runner->runToCompletion($runner->start('regenerate_images', [], User::factory()->role('admin')->create()));
    $media->refresh();

    expect($run->status)->toBe(ToolRun::COMPLETED)
        ->and($run->affected)->toBe(1)
        ->and($media->variants)->not->toHaveKey('large')
        ->and($media->variants['medium'])->toMatchArray(['width' => 500, 'height' => 313])
        ->and(Storage::disk('uploads')->exists($oldLarge))->toBeFalse()
        ->and(Storage::disk('uploads')->exists('2026/12/photo.jpg'))->toBeTrue();

    foreach ($media->storedPaths() as $path) {
        expect(Storage::disk('uploads')->exists($path))->toBeTrue();
    }

    foreach (array_diff($oldPaths, $media->storedPaths()) as $path) {
        expect(Storage::disk('uploads')->exists($path))->toBeFalse();
    }
});

it('saves the image sizes from the Media tab and offers the tool', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(SiteSettings::class)
        ->assertSet('data.media.thumbnail_width', 150)
        ->set('data.media.thumbnail_width', 200)
        ->set('data.media.thumbnail_crop', false)
        ->set('data.media.large_width', 2400)
        ->call('save')->assertHasNoErrors();

    expect(Media::sizes()['thumbnail'])->toBe([200, 150, false])
        ->and(Media::sizes()['large'])->toBe([2400, 1536, false]);

    Livewire::test(SiteSettings::class)->set('data.media.medium_width', 5)->call('save')->assertHasErrors(['data.media.medium_width']);

    $this->get(\App\Filament\Pages\MaintenanceTools\Tools::getUrl())->assertOk()->assertSee(__('tools.regenerate_images.button'));
});
