<?php

declare(strict_types=1);

namespace App\Filament\Pages\MaintenanceTools;

use App\Core\System\SystemInfo as SystemInfoCollector;
use App\Filament\Clusters\MaintenanceTools;
use App\Plugins\HookProfiler;
use BackedEnum;
use Filament\Pages\Page;

/** System → Maintenance & Tools → System info. Read-only. */
class SystemInfo extends Page
{
    protected static ?string $cluster = MaintenanceTools::class;

    protected static ?string $slug = 'system-info';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-information-circle';

    protected static ?int $navigationSort = 30;

    protected string $view = 'admin.maintenance-tools.system-info';

    public static function canAccess(): bool
    {
        return MaintenanceTools::isSuperAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('tools.system.title');
    }

    public function getTitle(): string
    {
        return __('tools.system.title');
    }

    public function toggleHookDebug(): void
    {
        abort_unless(static::canAccess(), 403);

        $settings = app(\App\Core\Settings\Settings::class);
        $settings->set(HookProfiler::SETTING, ! $settings->get(HookProfiler::SETTING, false));

        $this->redirect(static::getUrl());
    }

    public function getViewData(): array
    {
        $collector = app(SystemInfoCollector::class);
        $info = $collector->collect();

        return [
            'hookDebug' => (bool) app(\App\Core\Settings\Settings::class)->get(HookProfiler::SETTING, false),
            'hookDebugForced' => (bool) config('qalam.hook_debug'),
            'info' => $info,
            'report' => $collector->report($info),
            'bytes' => fn ($value) => $collector->bytes($value),
            'cron' => '* * * * * php '.base_path('artisan').' schedule:run >> /dev/null 2>&1',
        ];
    }
}
