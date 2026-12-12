<?php

use App\Core\Settings\Settings;
use App\Models\Media;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use QalamImageOptimizer\Bulk;
use QalamImageOptimizer\Models\ImageFile;
use QalamImageOptimizer\Optimizer;
use QalamImageOptimizer\Picture;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qioImage(string $path, int $width, int $height): void
{
    $image = imagecreatetruecolor($width, $height);

    for ($x = 0; $x < $width; $x += 8) {
        imagefilledrectangle($image, $x, 0, $x + 7, $height, imagecolorallocate($image, (int) ($x / $width * 255), 120, 200 - (int) ($x / $width * 150)));
    }

    Storage::disk('uploads')->makeDirectory(dirname($path));
    imagejpeg($image, Storage::disk('uploads')->path($path), 100);
    imagedestroy($image);
}

beforeEach(function () {
    Storage::fake('uploads');
    Cache::forget('qalam-image-optimizer:queue');
    expect(app(PluginManager::class)->activate('qalam-image-optimizer'))->toBe([]);
    $this->plugin = app(PluginManager::class)->instance('qalam-image-optimizer');
});

it('resizes oversized originals, recompresses them and creates WebP copies', function () {
    qioImage('2026/11/photo.jpg', 3200, 1600);
    $before = Storage::disk('uploads')->size('2026/11/photo.jpg');
    $media = Media::query()->create(['path' => '2026/11/photo.jpg', 'filename' => 'photo.jpg', 'original_name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $before, 'width' => 3200, 'height' => 1600]);

    $file = (new Optimizer($this->plugin))->optimize('2026/11/photo.jpg');

    expect($file->error)->toBeNull()
        ->and($file->width)->toBe(2560)
        ->and($file->height)->toBe(1280)
        ->and($file->bytes)->toBeLessThan($before)
        ->and($file->original_bytes)->toBe($before)
        ->and($media->fresh()->width)->toBe(2560);

    if (Optimizer::supports('webp') && $file->webp) {
        expect($file->webp)->toBe('2026/11/photo.jpg.webp')
            ->and(Storage::disk('uploads')->exists($file->webp))->toBeTrue()
            ->and($file->webp_bytes)->toBeLessThan($file->bytes);
    }
});

it('wraps optimized images in picture elements and leaves others alone', function () {
    ImageFile::query()->create(['path' => 'a/one.jpg', 'webp' => 'a/one.jpg.webp', 'avif' => 'a/one.jpg.avif', 'bytes' => 10]);
    $disk = Storage::disk('uploads');

    $html = '<p><img src="'.$disk->url('a/one.jpg').'" alt="x"></p>'
        .'<img src="'.$disk->url('a/two.jpg').'">'
        .'<picture><source srcset="z.webp"><img src="'.$disk->url('a/one.jpg').'"></picture>'
        .'<img src="https://cdn.example.com/a/one.jpg">';

    $out = Picture::rewrite($html);

    expect($out)->toContain('<picture><source type="image/avif" srcset="'.$disk->url('a/one.jpg.avif').'"><source type="image/webp" srcset="'.$disk->url('a/one.jpg.webp').'"><img src="'.$disk->url('a/one.jpg').'" alt="x"></picture>')
        ->toContain('<img src="'.$disk->url('a/two.jpg').'">')
        ->toContain('<picture><source srcset="z.webp">')
        ->toContain('<img src="https://cdn.example.com/a/one.jpg">')
        ->and(substr_count($out, '<picture>'))->toBe(2);

    $response = $this->plugin->serve(new Response('<html><body><img src="'.$disk->url('a/one.jpg').'"></body></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']));
    expect($response->getContent())->toContain('type="image/webp"');

    app(Settings::class)->set('plugin.qalam-image-optimizer', ['serve' => false]);
    $response = $this->plugin->serve(new Response('<img src="'.$disk->url('a/one.jpg').'">', 200, ['Content-Type' => 'text/html']));
    expect($response->getContent())->not->toContain('<picture>');
});

it('queues existing uploads in bulk and cleans up after deletions', function () {
    qioImage('old/a.jpg', 400, 300);
    qioImage('old/b.jpg', 400, 300);
    Storage::disk('uploads')->put('old/readme.txt', 'x');

    expect(Bulk::enqueuePending())->toBe(2);
    expect(Bulk::tick(new Optimizer($this->plugin), 1))->toBe(1)->and(Bulk::queue())->toHaveCount(1);
    Bulk::tick(new Optimizer($this->plugin), 10);
    expect(ImageFile::query()->count())->toBe(2)->and(Bulk::pending())->toBe([]);

    $media = Media::query()->create(['path' => 'old/a.jpg', 'filename' => 'a.jpg', 'original_name' => 'a.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
    $webp = ImageFile::query()->where('path', 'old/a.jpg')->value('webp');
    $media->delete();

    expect(ImageFile::query()->where('path', 'old/a.jpg')->exists())->toBeFalse();
    if ($webp) {
        expect(Storage::disk('uploads')->exists($webp))->toBeFalse();
    }

    Storage::disk('uploads')->delete('old/b.jpg');
    expect(Bulk::cleanup())->toBe(1)->and(ImageFile::query()->count())->toBe(0);
});

it('keeps the original intact when the resized copy cannot be written', function () {
    qioImage('2026/11/big.jpg', 3000, 1500);
    $full = Storage::disk('uploads')->path('2026/11/big.jpg');
    $hash = md5_file($full);
    mkdir($full.'.qio-tmp'); // the temp path is unwritable, like a full disk

    $file = (new Optimizer($this->plugin))->optimize('2026/11/big.jpg');

    expect($file->error)->not->toBeNull()
        ->and(md5_file($full))->toBe($hash)
        ->and(getimagesize($full)[0])->toBe(3000);

    rmdir($full.'.qio-tmp');
    $file = (new Optimizer($this->plugin))->optimize('2026/11/big.jpg');

    expect($file->error)->toBeNull()->and($file->width)->toBe(2560)
        ->and(file_exists($full.'.qio-tmp'))->toBeFalse();
});

it('never raises memory_limit above the ceiling', function () {
    $before = ini_get('memory_limit');

    expect(Optimizer::memoryAllows(20000, 20000))->toBeFalse()
        ->and(ini_get('memory_limit'))->toBe($before)
        ->and(Optimizer::memoryAllows(800, 600))->toBeTrue();
});
