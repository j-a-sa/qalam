<?php

use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Core\Content\ScheduledPublisher;
use App\Core\Settings\Settings;
use App\Jobs\RunQalamUpdate;
use App\Models\Post;
use App\Support\UpdateProgress;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

afterEach(function () {
    UpdateProgress::clear();
});

it('does not reset the progress of an update that is already running', function () {
    UpdateProgress::start('0.1.0', '9.9.9');

    expect(UpdateProgress::start('0.1.0', '8.8.8')['to'])->toBe('9.9.9')
        ->and(UpdateProgress::get()['to'])->toBe('9.9.9');
});

it('leaves the running update alone when a second start finds the update lock taken', function () {
    UpdateProgress::start('0.1.0', '9.9.9');
    $this->mock(UpdateService::class, fn ($mock) => $mock->shouldReceive('run')->andThrow(new RuntimeException('update_in_progress')));

    (new RunQalamUpdate(1))->handle(app(UpdateService::class));

    expect(UpdateProgress::get()['status'])->toBe(UpdateProgress::RUNNING);
});

it('never serves settings a slow reader cached from before a save', function () {
    $settings = app(Settings::class);
    $settings->set('general.site_name', 'Old');
    $settings->all();
    $generation = Cache::get('qalam.settings.gen', '0');

    $settings->set('general.site_name', 'New');
    Cache::put('qalam.settings.'.$generation, ['general' => ['site_name' => 'Old']], 60);

    expect($settings->get('general.site_name'))->toBe('New');
});

it('publishes every due scheduled post in one run', function () {
    Post::factory()->count(120)->create(['status' => Post::SCHEDULED, 'published_at' => now()->addMinutes(5)]);
    $this->travel(10)->minutes();

    expect(app(ScheduledPublisher::class)->publishDue())->toBe(120)
        ->and(Post::query()->where('status', Post::SCHEDULED)->count())->toBe(0);
});

it('writes page cache files whole, leaving no temporary files', function () {
    $cache = app(PageCache::class);
    $cache->flush();
    $dir = PageCacheServer::directory(base_path());
    Post::factory()->page()->published()->create(['title' => 'من نحن', 'slug' => 'about']);

    $this->get('/about')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');

    $files = collect(File::allFiles($dir))->map->getFilename();
    expect($files->filter(fn ($name) => str_ends_with($name, '.tmp'))->all())->toBe([])
        ->and($files->filter(fn ($name) => str_ends_with($name, '.html'))->count())->toBe(1);

    $cache->flush();
    @unlink($dir.'.generation');
    @unlink(PageCacheServer::headersPath(base_path()));
});
