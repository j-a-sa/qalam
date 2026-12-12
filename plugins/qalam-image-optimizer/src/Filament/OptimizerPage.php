<?php

namespace QalamImageOptimizer\Filament;

use App\Filament\Pages\Plugins\PluginSettings;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;
use QalamImageOptimizer\Bulk;
use QalamImageOptimizer\Models\ImageFile;
use QalamImageOptimizer\Optimizer;
use UnitEnum;

class OptimizerPage extends Page
{
    protected static ?string $slug = 'qalam-image-optimizer';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 31;

    protected string $view = 'qalam-image-optimizer::page';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-image-optimizer::messages.title');
    }

    public function getTitle(): string
    {
        return __('qalam-image-optimizer::messages.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function summary(): array
    {
        $stats = Bulk::stats();

        return [
            'cards' => [
                'optimized' => Number::format($stats['ok']),
                'webp' => Number::format($stats['webp']),
                'avif' => Number::format($stats['avif']),
                'saved' => Number::fileSize($stats['saved'], 1),
                'percent' => $stats['original'] > 0 ? Number::percentage($stats['saved'] / $stats['original'] * 100, 0) : '—',
                'queue' => Number::format($stats['queue']),
            ],
            'support' => [
                'GD' => extension_loaded('gd'),
                'WebP' => Optimizer::supports('webp'),
                'AVIF' => Optimizer::supports('avif'),
            ],
            'errors' => ImageFile::query()->whereNotNull('error')->latest('processed_at')->limit(8)->get(['path', 'error'])->toArray(),
        ];
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $r = []) => __('qalam-image-optimizer::messages.'.$key, $r);
        $plugin = fn () => app(PluginManager::class)->instance('qalam-image-optimizer');

        return [
            Action::make('bulk')->label($t('bulk'))->icon('heroicon-o-sparkles')->color('primary')
                ->requiresConfirmation()
                ->modalDescription($t('bulk_help'))
                ->action(function () use ($t, $plugin) {
                    $count = Bulk::enqueuePending();
                    Bulk::tick(new Optimizer($plugin()), 5);
                    Notification::make()->title($t('bulk_started', ['count' => $count]))->success()->send();
                }),
            Action::make('retry')->label($t('retry'))->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => ImageFile::query()->whereNotNull('error')->exists())
                ->action(function () use ($t) {
                    Bulk::enqueue(ImageFile::query()->whereNotNull('error')->pluck('path')->all());
                    Notification::make()->title($t('retry_queued'))->success()->send();
                }),
            Action::make('stop')->label($t('stop'))->icon('heroicon-o-stop')->color('danger')
                ->visible(fn () => Bulk::queue() !== [])
                ->action(fn () => Cache::forget(Bulk::QUEUE)),
            Action::make('settings')->label($t('settings'))->icon('heroicon-o-cog-6-tooth')->color('gray')
                ->url(fn () => $this->settingsUrl()),
        ];
    }

    private function settingsUrl(): string
    {
        return PluginSettings::getUrl(['plugin' => 'qalam-image-optimizer']);
    }
}
