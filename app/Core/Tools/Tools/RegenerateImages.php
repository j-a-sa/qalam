<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Media\ImageProcessor;
use App\Core\Tools\Tool;
use App\Models\Media;
use App\Models\ToolRun;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Makes the sizes of every image in the library again from its original, after the sizes changed in
 * Settings, Media. Copies of sizes an image no longer gets are deleted; the original is never touched.
 */
class RegenerateImages extends Tool
{
    public const CHUNK = 10;

    public function __construct(private readonly ImageProcessor $images) {}

    public function key(): string
    {
        return 'regenerate_images';
    }

    public function prepare(ToolRun $run): void
    {
        $run->total = Media::query()->whereIn('mime', ImageProcessor::PROCESSABLE)->count();
        $run->state = ['last_id' => 0];
    }

    public function step(ToolRun $run): bool
    {
        $lastId = (int) ((array) $run->state)['last_id'];
        $items = Media::query()->whereIn('mime', ImageProcessor::PROCESSABLE)->where('id', '>', $lastId)->orderBy('id')->limit(self::CHUNK)->get();

        foreach ($items as $media) {
            $lastId = (int) $media->id;
            $before = $media->storedPaths();

            try {
                $this->images->process($media);
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            $kept = $media->refresh()->storedPaths();
            $disk = Storage::disk($media->disk);

            foreach (array_diff($before, $kept, [$media->path]) as $path) {
                $disk->delete($path);
            }

            $run->affected++;
        }

        $run->progress += $items->count();
        $run->state = ['last_id' => $lastId];

        return $items->count() < self::CHUNK;
    }

    public function finish(ToolRun $run): void
    {
        $run->result = ['images' => $run->affected];

        if ($run->affected > 0) {
            app(\App\Core\Cache\PageCache::class)->flush();
        }
    }
}
