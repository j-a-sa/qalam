<?php

namespace QalamImageOptimizer;

use App\Models\Media;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamImageOptimizer\Filament\OptimizerPage;
use QalamImageOptimizer\Models\ImageFile;
use Symfony\Component\HttpFoundation\Response;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('frontend.response', fn (Response $response) => $this->serve($response), 40);
    }

    public function boot(): void
    {
        Media::created(function (Media $media) {
            app()->terminating(fn () => $this->processMedia($media->fresh()));
        });

        Media::deleted(fn (Media $media) => $this->forget($media));
    }

    public function adminPages(): array
    {
        return [OptimizerPage::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Bulk::tick(new Optimizer($this), max(1, min(100, (int) $this->setting('per_minute', 15)))))
            ->everyMinute()->name('qalam-image-optimizer:bulk')->withoutOverlapping(10);

        $schedule->call(function () {
            Bulk::cleanup();
            Bulk::enqueuePending();
        })->dailyAt('03:15')->name('qalam-image-optimizer:scan');
    }

    public function processMedia(?Media $media): void
    {
        if (! $media || $media->disk !== 'uploads' || ! $media->isImage()) {
            return;
        }

        $optimizer = new Optimizer($this);

        foreach ($this->paths($media) as $path) {
            $optimizer->optimize($path);
        }
    }

    public function forget(Media $media): void
    {
        ImageFile::query()->whereIn('path', $this->paths($media))->get()->each(function (ImageFile $file) {
            $file->removeDerivatives();
            $file->delete();
        });
    }

    public function serve(Response $response): Response
    {
        if (! $this->setting('serve', true) || $response->getStatusCode() !== 200 || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $content = $response->getContent();

        if (is_string($content) && $content !== '') {
            $response->setContent(Picture::rewrite($content));
        }

        return $response;
    }

    private function paths(Media $media): array
    {
        return array_values(array_filter([$media->path, ...array_column($media->variants ?? [], 'path')]));
    }
}
