<?php

use App\Core\System\SchedulerHeartbeat;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Schedule;

// Lets System info show whether the cron job runs (see SchedulerHeartbeat).
Schedule::call(fn () => SchedulerHeartbeat::beat())
    ->everyMinute()
    ->name('qalam:scheduler-heartbeat');

// An update staged after this process started (the 04:23 check below) is finished by the next minute's
// process: this one still has the old classes and class map loaded.
Schedule::call(function () {
    $staged = @filemtime(app(UpdateService::class)->workDir().'/'.\App\Updater\Updater::STATE);

    if (UpdateService::hasPendingUpdate() && (! defined('LARAVEL_START') || ($staged !== false && $staged < floor(LARAVEL_START)))) {
        try {
            app(UpdateService::class)->finish();
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'update_in_progress') {
                throw $e;
            }
        }
    }
})
    ->everyMinute()
    ->name('qalam:finish-update')
    ->withoutOverlapping();

if (app(UpdateService::class)->updating()) {
    return;
}

Schedule::command('qalam:update:check')
    ->dailyAt('04:23')
    ->withoutOverlapping();

try {
    $backups = \App\Core\Backup\BackupConfig::get();
    $backupTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $backups['time']) ? $backups['time'] : '02:30';
    $backupEvent = match ($backups['frequency']) {
        'daily' => Schedule::call(fn () => \App\Core\Backup\Backups::scheduled())->dailyAt($backupTime),
        'weekly' => Schedule::call(fn () => \App\Core\Backup\Backups::scheduled())->weeklyOn(5, $backupTime),
        'monthly' => Schedule::call(fn () => \App\Core\Backup\Backups::scheduled())->monthlyOn(1, $backupTime),
        default => null,
    };
    $backupEvent?->timezone(\App\Core\Backup\BackupConfig::timezone())->name('qalam:backup')->withoutOverlapping(120);
} catch (\Throwable $e) {
    report($e);
}

Schedule::call(fn () => app(\App\Updater\AutoSecurityUpdate::class)->run())
    ->hourlyAt(37)
    ->when(fn () => app(\App\Updater\UpdateWindow::class)->get()['enabled'])
    ->name('qalam:auto-update-window')
    ->withoutOverlapping();

Schedule::call(function () {
    app(\App\Marketplace\MarketCatalog::class)->updates();
    app(\App\Marketplace\AdvisoryAlerts::class)->send();
})
    ->dailyAt('04:41')
    ->name('qalam:market-check')
    ->withoutOverlapping();

Schedule::call(function () {
    $cutoff = time() - \App\Core\Cache\PageCacheServer::TTL - \App\Core\Cache\PageCacheServer::STALE;
    $directory = \App\Core\Cache\PageCacheServer::directory(base_path());

    foreach (glob($directory.'/*/*.html') ?: [] as $file) {
        if (@filemtime($file) < $cutoff) {
            foreach (\App\Core\Cache\PageCacheServer::copies($file) as $copy) {
                @unlink($copy);
            }
        }
    }

    foreach (glob($directory.'/*/*.tmp*') ?: [] as $file) {
        if (@filemtime($file) < time() - 3600) {
            @unlink($file);
        }
    }
})
    ->hourly()
    ->name('qalam:prune-page-cache');

Schedule::call(fn () => app(\App\Core\Content\ScheduledPublisher::class)->publishDue())
    ->everyMinute()
    ->name('qalam:publish-scheduled')
    ->withoutOverlapping();

Schedule::call(fn () => \App\Core\Cache\PageWarmer::tick())
    ->everyMinute()
    ->name('qalam:page-warm')
    ->withoutOverlapping(10);

Schedule::call(fn () => \App\Search\Reindexer::tick())
    ->everyMinute()
    ->name('qalam:search-reindex')
    ->withoutOverlapping();

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->when(function (): bool {
        if (config('queue.default') !== 'database') {
            return config('queue.default') !== 'sync';
        }

        try {
            return \Illuminate\Support\Facades\DB::table((string) config('queue.connections.database.table', 'jobs'))->exists();
        } catch (\Throwable) {
            return false;
        }
    })
    ->withoutOverlapping(5);

Schedule::call(fn () => \App\Core\Security\NightlyChecks::run())
    ->dailyAt('03:47')
    ->name('qalam:security-nightly')
    ->withoutOverlapping();

if (config('qalam.demo.enabled')) {
    Schedule::command('qalam:demo --reset --force')
        ->dailyAt((string) config('qalam.demo.reset_at'))
        ->withoutOverlapping();

    Schedule::command('qalam:demo --switch-kit --force')
        ->everyMinute()
        ->when(fn () => app(\App\Kits\DemoKitSwitch::class)->state()['request'] !== null)
        ->withoutOverlapping(15);
}
