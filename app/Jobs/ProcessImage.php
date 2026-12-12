<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Media\ImageProcessor;
use App\Models\Media;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Makes the sizes and the modern copy of one image on the queue (large uploads, qalam:media:optimize). */
class ProcessImage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(public readonly int $mediaId) {}

    public function handle(ImageProcessor $images): void
    {
        if ($media = Media::query()->find($this->mediaId)) {
            $images->process($media);
        }
    }
}
