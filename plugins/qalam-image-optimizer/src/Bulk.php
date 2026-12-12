<?php

namespace QalamImageOptimizer;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use QalamImageOptimizer\Models\ImageFile;

final class Bulk
{
    public const QUEUE = 'qalam-image-optimizer:queue';

    public static function queue(): array
    {
        return (array) Cache::get(self::QUEUE, []);
    }

    public static function pending(): array
    {
        $known = ImageFile::query()->pluck('path')->flip();

        return collect(Storage::disk('uploads')->allFiles())
            ->filter(fn (string $path) => Optimizer::eligible($path) && ! isset($known[$path]) && ! str_contains($path, '.qio-tmp'))
            ->values()
            ->all();
    }

    public static function enqueuePending(): int
    {
        $paths = array_values(array_unique(array_merge(self::queue(), self::pending())));
        Cache::forever(self::QUEUE, $paths);

        return count($paths);
    }

    public static function enqueue(array $paths): void
    {
        Cache::forever(self::QUEUE, array_values(array_unique(array_merge(self::queue(), $paths))));
    }

    public static function tick(Optimizer $optimizer, int $limit): int
    {
        $queue = self::queue();

        if ($queue === []) {
            return 0;
        }

        $batch = array_splice($queue, 0, max(1, $limit));
        Cache::forever(self::QUEUE, $queue);

        foreach ($batch as $path) {
            $optimizer->optimize($path);
        }

        return count($batch);
    }

    public static function cleanup(): int
    {
        $disk = Storage::disk('uploads');
        $removed = 0;

        ImageFile::query()->orderBy('id')->chunkById(200, function ($files) use ($disk, &$removed) {
            foreach ($files as $file) {
                if (! $disk->exists($file->path)) {
                    $file->removeDerivatives();
                    $file->delete();
                    $removed++;
                }
            }
        });

        return $removed;
    }

    public static function stats(): array
    {
        $row = ImageFile::query()->selectRaw('count(*) as files, sum(original_bytes) as original, sum(case when error is null then 1 else 0 end) as ok, sum(case when webp is not null then 1 else 0 end) as webp, sum(case when avif is not null then 1 else 0 end) as avif')->first();
        $saved = 0;

        ImageFile::query()->whereNull('error')->select(['id', 'original_bytes', 'bytes', 'webp_bytes', 'avif_bytes'])->chunkById(500, function ($files) use (&$saved) {
            foreach ($files as $file) {
                $saved += $file->savedBytes();
            }
        });

        return [
            'files' => (int) $row->files,
            'ok' => (int) $row->ok,
            'webp' => (int) $row->webp,
            'avif' => (int) $row->avif,
            'original' => (int) $row->original,
            'saved' => $saved,
            'queue' => count(self::queue()),
        ];
    }
}
