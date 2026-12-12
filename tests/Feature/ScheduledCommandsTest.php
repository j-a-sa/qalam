<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

it('defines every artisan command the scheduler runs', function () {
    $defined = array_keys(Artisan::all());
    $scheduled = collect(app(Schedule::class)->events())
        ->map(fn ($event) => (string) $event->command)
        ->filter(fn (string $command) => str_contains($command, 'artisan'))
        ->map(fn (string $command) => preg_split('/\s+/', trim(preg_replace('/^.*\bartisan[\'"]?\s+/', '', $command)))[0])
        ->unique()
        ->values();

    expect($scheduled->all())->toContain('qalam:update:check');

    foreach ($scheduled as $name) {
        expect($defined)->toContain($name);
    }
});

it('runs the daily update check command', function () {
    expect(Artisan::all())->toHaveKey('qalam:update:check');
});

it('runs only the heartbeat and the update finisher while an update waits to be finished', function () {
    $names = fn () => collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->description)->filter()->values()->all();

    expect($names())->toContain('qalam:search-reindex');

    $state = app(\App\Updater\UpdateService::class)->workDir().'/'.\App\Updater\Updater::STATE;
    @mkdir(dirname($state), 0755, true);
    file_put_contents($state, '{}');

    try {
        $this->app->forgetInstance(Schedule::class);
        \Illuminate\Support\Facades\Schedule::clearResolvedInstance(Schedule::class);
        require base_path('routes/console.php');

        expect($names())->toBe(['qalam:scheduler-heartbeat', 'qalam:finish-update']);
    } finally {
        @unlink($state);
    }
});

it('prunes cached pages only after the stale window, with their compressed copies and leftover temp files', function () {
    $dir = \App\Core\Cache\PageCacheServer::directory(base_path()).'/prune-test';
    @mkdir($dir, 0755, true);
    $old = time() - \App\Core\Cache\PageCacheServer::TTL - \App\Core\Cache\PageCacheServer::STALE - 60;
    $files = ['expired.html' => time() - 7200, 'gone.html' => $old, 'gone.html.br' => $old, 'gone.html.gz' => $old, 'left.html.ab12.tmp' => time() - 7200];

    foreach ($files as $name => $time) {
        file_put_contents($dir.'/'.$name, 'x');
        touch($dir.'/'.$name, $time);
    }

    try {
        collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'qalam:prune-page-cache')->run(app());

        expect(is_file($dir.'/expired.html'))->toBeTrue()
            ->and(is_file($dir.'/gone.html'))->toBeFalse()
            ->and(is_file($dir.'/gone.html.br'))->toBeFalse()
            ->and(is_file($dir.'/gone.html.gz'))->toBeFalse()
            ->and(is_file($dir.'/left.html.ab12.tmp'))->toBeFalse();
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
});
