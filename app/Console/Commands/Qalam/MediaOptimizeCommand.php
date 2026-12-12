<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\Media\ImageProcessor;
use App\Jobs\ProcessImage;
use App\Models\Media;

class MediaOptimizeCommand extends QalamCommand
{
    protected $signature = 'qalam:media:optimize {--all : Remake every image, not only those without a modern copy} {--batch=50 : Images per batch}';

    protected $description = 'Make the sizes and AVIF or WebP copies of uploaded images, in batches on the queue';

    protected function perform(): int
    {
        $type = ImageProcessor::modernType();
        $batch = max(1, min(500, (int) $this->option('batch')));
        $queued = 0;

        Media::query()
            ->whereIn('mime', ImageProcessor::PROCESSABLE)
            ->when(! $this->option('all'), fn ($query) => $query->whereNull('formats'))
            ->select('id')
            ->chunkById($batch, function ($items) use (&$queued) {
                foreach ($items as $item) {
                    ProcessImage::dispatch($item->id);
                    $queued++;
                }
            });

        return $this->success($this->t('media.optimize_queued', ['count' => $queued, 'format' => $type ?? '-']), [
            'queued' => $queued,
            'format' => $type,
        ]);
    }
}
