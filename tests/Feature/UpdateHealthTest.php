<?php

use App\Core\Maintenance\MaintenanceMode;
use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Plugins\PreviousVersions;
use App\Plugins\UpgradeHealth;
use App\Releases\ReleaseVerifier;
use App\Updater\SmokeTest;
use App\Updater\Updater;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReleaseKeys;

beforeEach(function () {
    $this->base = sys_get_temp_dir().'/qalam-health-'.uniqid();
    $this->root = $this->base.'/site';
    File::ensureDirectoryExists($this->root.'/app');
    File::put($this->root.'/app/Foo.php', 'old');
    File::put($this->root.'/.qalam-manifest.json', json_encode(['version' => '0.1.0', 'files' => ['app/Foo.php' => 'x']]));
});

afterEach(fn () => File::deleteDirectory($this->base));

function healthRelease(string $base): array
{
    $zipPath = $base.'/release.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString('qalam/app/Foo.php', 'new');
    $zip->addFromString('qalam/.qalam-manifest.json', json_encode(['version' => '0.2.0', 'files' => ['app/Foo.php' => 'x']]));
    $zip->close();
    $sha = hash_file('sha256', $zipPath);

    return [$zipPath, $sha, ReleaseKeys::sign($sha)];
}

it('rolls a core update back when the site fails the health check after migrating', function () {
    [$zip, $sha, $sig] = healthRelease($this->base);
    $updater = new Updater($this->root, $this->base.'/work', new ReleaseVerifier(ReleaseKeys::publicKey()), function () {}, null, fn () => ['home: HTTP 500']);

    expect(fn () => $updater->apply($zip, $sha, $sig, '0.2.0'))->toThrow(RuntimeException::class, 'rolled_back: health_check');
    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and(implode("\n", $updater->log()))->toContain('failed: health check (home: HTTP 500)');

    $passing = new Updater($this->root, $this->base.'/work', new ReleaseVerifier(ReleaseKeys::publicKey()), function () {}, null, fn () => []);
    $result = $passing->apply($zip, $sha, $sig, '0.2.0');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('new')
        ->and(implode(' ', $result['log']))->toContain('health check passed');
});

it('checks the home page, a post, the dashboard and the API, and skips when the site cannot reach itself', function () {
    config(['qalam.updates.health_check' => true]);
    \App\Models\Post::factory()->create(['type' => 'post', 'status' => 'published', 'published_at' => now()->subDay(), 'slug' => 'health-post']);
    $status = 200;
    $headers = [];

    Http::fake(function (Request $request) use (&$status, &$headers) {
        $headers[] = $request->header(MaintenanceMode::HEALTH_HEADER)[0] ?? null;

        return Http::response('ok', str_contains($request->url(), 'health-post') ? $status : 200);
    });

    $smoke = app(SmokeTest::class);
    expect(array_keys($smoke->targets()))->toBe(['home', 'post', 'admin', 'api'])
        ->and($smoke->run())->toBe(['skipped' => false, 'failures' => [], 'checked' => ['home', 'post', 'admin', 'api']])
        ->and(array_filter($headers))->toHaveCount(4)
        ->and(\Illuminate\Support\Facades\Cache::has('qalam.update_health_token'))->toBeFalse();

    $status = 500;
    expect($smoke->run()['failures'])->toBe(['post: HTTP 500']);

    Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
    Http::fake(fn () => throw new ConnectionException('blocked'));
    expect($smoke->run())->toMatchArray(['skipped' => true, 'failures' => []]);

    config(['qalam.updates.health_check' => false]);
    expect($smoke->run()['skipped'])->toBeTrue();
});

it('lets only the health check through maintenance mode', function () {
    app(MaintenanceMode::class)->autoEnable('core-update');

    $this->get('/')->assertStatus(503);
    $this->withHeader(MaintenanceMode::HEALTH_HEADER, 'guess')->get('/')->assertStatus(503);

    $token = MaintenanceMode::issueHealthToken();
    $this->withHeader(MaintenanceMode::HEALTH_HEADER, $token)->get('/')->assertOk();

    MaintenanceMode::forgetHealthToken();
    $this->withHeader(MaintenanceMode::HEALTH_HEADER, $token)->get('/')->assertStatus(503);

    app(MaintenanceMode::class)->autoDisable();
});

it('puts back the previous version of an upgraded plugin that breaks the site, once', function () {
    $slug = 'hello-qalam';
    $current = app(PluginManager::class)->manifest($slug)->version();
    $restored = [];

    $previous = Mockery::mock(PreviousVersions::class);
    $previous->shouldReceive('version')->andReturnUsing(fn () => $restored === [] ? '0.0.1' : '9.9.9');
    $previous->shouldReceive('restore')->andReturnUsing(function (string $type, string $s) use (&$restored) {
        $restored[] = $s;

        return '0.0.1';
    });

    $smoke = Mockery::mock(SmokeTest::class);
    $smoke->shouldReceive('run')->andReturn(['skipped' => false, 'failures' => ['home: HTTP 500'], 'checked' => ['home']]);
    PluginRecord::query()->updateOrCreate(['slug' => $slug], ['version' => $current, 'status' => PluginRecord::ACTIVE]);

    $health = new UpgradeHealth($previous, $smoke);

    expect($health->check([$slug]))->toBe([$slug => '0.0.1'])
        ->and($restored)->toBe([$slug])
        ->and(PluginRecord::query()->where('slug', $slug)->value('last_error'))->toContain('0.0.1');

    $restored = [];
    expect($health->check([$slug]))->toBe([]);

    \Illuminate\Support\Facades\Cache::flush();
    $passing = Mockery::mock(SmokeTest::class);
    $passing->shouldReceive('run')->andReturn(['skipped' => false, 'failures' => [], 'checked' => ['home']]);
    expect((new UpgradeHealth($previous, $passing))->check([$slug]))->toBe([]);
});
