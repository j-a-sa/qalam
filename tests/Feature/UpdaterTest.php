<?php

use App\Models\User;
use App\Releases\ReleaseVerifier;
use App\Updater\Updater;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReleaseKeys;

beforeEach(function () {
    $this->base = sys_get_temp_dir().'/qalam-update-'.uniqid();
    $this->root = $this->base.'/site';
    $this->work = $this->base.'/work';

    $files = [
        'app/Foo.php' => 'old',
        'old/removed.txt' => 'gone soon',
        '.env' => 'SECRET=1',
        'storage/app/keep.txt' => 'keep',
        'plugins/custom/plugin.txt' => 'custom plugin',
    ];

    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname($this->root.'/'.$path));
        File::put($this->root.'/'.$path, $contents);
    }

    File::put($this->root.'/.qalam-manifest.json', json_encode(['version' => '0.1.0', 'files' => ['app/Foo.php' => 'x', 'old/removed.txt' => 'x']]));

    $this->migrated = false;
    $this->verifier = new ReleaseVerifier(ReleaseKeys::publicKey());
});

afterEach(fn () => File::deleteDirectory($this->base));

function releaseZip(string $base, string $version = '0.2.0', array $files = [], ?array $manifestVersion = null): string
{
    $files = $files ?: ['app/Foo.php' => 'new', 'config/new.txt' => 'added', '.env' => 'HACKED=1'];
    $manifest = ['version' => $manifestVersion[0] ?? $version, 'files' => array_map(fn () => 'x', $files)];

    $zipPath = $base.'/release-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);

    foreach ($files as $path => $contents) {
        $zip->addFromString('qalam/'.$path, $contents);
    }

    $zip->addFromString('qalam/.qalam-manifest.json', json_encode($manifest));
    $zip->close();

    return $zipPath;
}

function signRelease(string $zip): array
{
    $sha = hash_file('sha256', $zip);

    return [$sha, ReleaseKeys::sign($sha)];
}

function makeUpdater(object $test, ?Closure $migrate = null): Updater
{
    return new Updater(
        $test->root,
        $test->work,
        $test->verifier,
        $migrate ?? function () use ($test) {
            $test->migrated = true;
        },
    );
}

it('applies a signed release, keeping protected files', function () {
    $zip = releaseZip($this->base);
    [$sha, $sig] = signRelease($zip);

    $result = makeUpdater($this)->apply($zip, $sha, $sig, '0.2.0');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('new')
        ->and(File::get($this->root.'/config/new.txt'))->toBe('added')
        ->and(file_exists($this->root.'/old/removed.txt'))->toBeFalse()
        ->and(File::get($this->root.'/.env'))->toBe('SECRET=1')
        ->and(File::get($this->root.'/storage/app/keep.txt'))->toBe('keep')
        ->and(File::get($this->root.'/plugins/custom/plugin.txt'))->toBe('custom plugin')
        ->and(json_decode(File::get($this->root.'/.qalam-manifest.json'), true)['version'])->toBe('0.2.0')
        ->and($this->migrated)->toBeTrue()
        ->and(is_file($result['backup']))->toBeTrue();
});

it('refuses a package with a bad signature and changes nothing', function () {
    $zip = releaseZip($this->base);
    [$sha] = signRelease($zip);
    $forged = base64_encode(sodium_crypto_sign_detached($sha, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));

    expect(fn () => makeUpdater($this)->apply($zip, $sha, $forged, '0.2.0'))->toThrow(RuntimeException::class, 'signature_invalid')
        ->and(fn () => makeUpdater($this)->apply($zip, str_repeat('a', 64), $forged, '0.2.0'))->toThrow(RuntimeException::class, 'signature_invalid');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('old');
});

it('rolls back files when the database migration fails', function () {
    $zip = releaseZip($this->base);
    [$sha, $sig] = signRelease($zip);

    $updater = makeUpdater($this, fn () => throw new RuntimeException('migration broke'));

    expect(fn () => $updater->apply($zip, $sha, $sig, '0.2.0'))->toThrow(RuntimeException::class, 'rolled_back');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and(File::get($this->root.'/old/removed.txt'))->toBe('gone soon')
        ->and(file_exists($this->root.'/config/new.txt'))->toBeFalse()
        ->and(json_decode(File::get($this->root.'/.qalam-manifest.json'), true)['version'])->toBe('0.1.0');
});

it('rejects a package whose manifest does not match the offered version', function () {
    $zip = releaseZip($this->base, '0.2.0', [], ['9.9.9']);
    [$sha, $sig] = signRelease($zip);

    expect(fn () => makeUpdater($this)->apply($zip, $sha, $sig, '0.2.0'))->toThrow(RuntimeException::class, 'version_mismatch');
    expect(File::get($this->root.'/app/Foo.php'))->toBe('old');
});

it('rejects packages with unsafe paths', function () {
    $zipPath = $this->base.'/evil.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString('../escape.php', '<?php');
    $zip->addFromString('.qalam-manifest.json', json_encode(['version' => '0.2.0', 'files' => []]));
    $zip->close();
    [$sha, $sig] = signRelease($zipPath);

    expect(fn () => makeUpdater($this)->apply($zipPath, $sha, $sig, '0.2.0'))->toThrow(RuntimeException::class, 'zip_unsafe');
});

it('checks Qalam Market for updates anonymously and remembers what is available', function (string $url) {
    config(['app.url' => $url, 'qalam.market_api' => 'https://api.market.test/api/v1']);
    Http::fake(['api.market.test/api/v1/core/updates' => Http::response(['version' => '9.9.9', 'changelog' => ['ar' => 'تحسينات', 'en' => 'Improvements'], 'min_php' => '8.3', 'security' => false, 'download_url' => 'https://api.market.test/api/v1/core/download/9.9.9', 'sha256' => str_repeat('a', 64), 'signature' => 'x'])]);

    $updates = app(UpdateService::class);

    expect($updates->check())->toHaveKey('version', '9.9.9')
        ->and($updates->available()['version'])->toBe('9.9.9');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://api.market.test/api/v1/core/updates'
        && array_keys($request->data()) === ['site', 'version']
        && $request['site'] === hash('sha256', 'qalam-market|'.app(App\Core\System\InstallId::class)->get())
        && $request['version'] === config('qalam.version')
        && ! $request->hasHeader('Authorization')
        && ! str_contains($request->body(), parse_url($url, PHP_URL_HOST)));
})->with(['public domain' => ['https://example.com'], 'localhost' => ['http://localhost'], 'local test domain' => ['http://qalam.test']]);

it('reports an up to date site and a friendly error when Qalam Market cannot be reached', function () {
    config(['qalam.market_api' => 'https://api.market.test/api/v1']);
    Http::fake(['api.market.test/*' => Http::sequence()
        ->push(['up_to_date' => true])
        ->push([], 503)
        ->pushFailedConnection()]);

    $updates = app(UpdateService::class);

    expect($updates->check())->toBe(['up_to_date' => true])
        ->and($updates->check())->toBe(['error' => 'server_unavailable'])
        ->and($updates->check())->toBe(['error' => 'unreachable'])
        ->and($updates->available())->toBeNull()
        ->and(__('updates.errors.unreachable'))->not->toBe('updates.errors.unreachable')
        ->and(__('updates.errors.server_unavailable'))->not->toBe('updates.errors.server_unavailable');
});

it('shows the updates screen to administrators only', function () {
    $this->actingAs(User::factory()->role('admin')->create())->get('/admin/updates')->assertOk()->assertSee(config('qalam.version'));
});

it('keeps editors away from updates', function () {
    $this->actingAs(User::factory()->role('editor')->create())->get('/admin/updates')->assertForbidden();
});

it('refuses a release whose root also carries a plugin or theme manifest', function () {
    $zipPath = releaseZip($this->base, '0.2.0', ['app/Foo.php' => 'new', 'plugin.json' => '{"slug":"x"}']);
    [$sha, $sig] = signRelease($zipPath);

    expect(fn () => makeUpdater($this)->apply($zipPath, $sha, $sig, '0.2.0'))->toThrow(RuntimeException::class, 'zip_unsafe');
});

it('removes the folders of files a release no longer ships, but never the plugins folder or a plugin with files', function () {
    foreach (['plugins/sample/plugin.json', 'plugins/sample/src/Plugin.php', 'plugins/sample/lang/ar/messages.php'] as $path) {
        File::ensureDirectoryExists(dirname($this->root.'/'.$path));
        File::put($this->root.'/'.$path, 'x');
    }
    File::put($this->root.'/.qalam-manifest.json', json_encode(['version' => '0.1.0', 'files' => [
        'app/Foo.php' => 'x', 'plugins/sample/plugin.json' => 'x', 'plugins/sample/src/Plugin.php' => 'x', 'plugins/sample/lang/ar/messages.php' => 'x',
    ]]));
    $zip = releaseZip($this->base);
    [$sha, $sig] = signRelease($zip);

    makeUpdater($this)->apply($zip, $sha, $sig, '0.2.0');

    expect(is_dir($this->root.'/plugins/sample'))->toBeFalse()
        ->and(is_dir($this->root.'/plugins'))->toBeTrue()
        ->and(File::get($this->root.'/plugins/custom/plugin.txt'))->toBe('custom plugin');
});
