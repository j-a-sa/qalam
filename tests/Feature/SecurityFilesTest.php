<?php

use App\Core\Media\SvgSanitizer;
use App\Core\Media\UploadGuard;
use App\Core\Media\UploadsFolder;
use App\Core\Security\FileIntegrity;
use App\Core\Security\NightlyChecks;
use App\Core\Settings\Settings;
use App\Filament\Pages\Security\CoreFiles;
use App\Models\ActivityLog;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Plugins\PluginPermissions;
use App\Releases\ReleaseVerifier;
use App\Support\UpdateProgress;
use App\Updater\AutoSecurityUpdate;
use App\Updater\CompatibilityCheck;
use App\Updater\Updater;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

afterEach(function () {
    foreach ($this->cleanup ?? [] as $path) {
        is_dir($path) ? File::deleteDirectory($path) : File::delete($path);
    }

    File::delete(FileIntegrity::path());
    UpdateProgress::clear();
    PluginPermissions::reset();
});

function integrityRoot(object $test): string
{
    $root = storage_path('framework/testing/core-'.uniqid());
    $test->cleanup[] = $root;

    foreach (['app/Core', 'public/uploads/2026', 'routes', 'storage/app/qalam/previous/plugins/x', 'storage/app/forms'] as $dir) {
        File::ensureDirectoryExists($root.'/'.$dir);
    }

    File::put($root.'/app/Core/Kernel.php', '<?php class Kernel {}');
    File::put($root.'/app/Core/Old.php', '<?php class Old {}');
    File::put($root.'/routes/web.php', '<?php');
    File::put($root.'/index.php', '<?php');
    File::put($root.'/public/uploads/2026/photo.jpg', 'jpg');
    File::put($root.'/public/uploads/.htaccess', UploadsFolder::RULES);
    File::put($root.'/storage/app/qalam/previous/plugins/x/Plugin.php', '<?php');

    $files = [];

    foreach (['app/Core/Kernel.php', 'app/Core/Old.php', 'routes/web.php', 'index.php'] as $path) {
        $files[$path] = hash_file('sha256', $root.'/'.$path);
    }

    File::put($root.'/'.Updater::MANIFEST, json_encode(['version' => '0.8.5', 'files' => $files]));

    return $root;
}

it('compares core files with the release checksums and finds scripts in upload folders', function () {
    $root = integrityRoot($this);

    expect(FileIntegrity::check($root, false))->toMatchArray(['status' => 'ok', 'version' => '0.8.5', 'signature' => 'unsigned', 'changed' => [], 'missing' => [], 'unknown' => [], 'suspicious' => []]);

    File::put($root.'/app/Core/Kernel.php', '<?php class Kernel { public $changed = true; }');
    File::delete($root.'/app/Core/Old.php');
    File::put($root.'/app/Core/Extra.php', '<?php');
    File::put($root.'/public/uploads/2026/photo.php', '<?php echo 1;');
    File::put($root.'/storage/app/forms/note.phtml', 'x');
    File::put($root.'/public/uploads/2026/.htaccess', "Options -Indexes\nDirectoryIndex index.html\n");

    $result = FileIntegrity::check($root, false);
    expect($result['changed'])->toBe(['app/Core/Kernel.php'])
        ->and($result['missing'])->toBe(['app/Core/Old.php'])
        ->and($result['unknown'])->toBe(['app/Core/Extra.php'])
        ->and($result['suspicious'])->toEqualCanonicalizing(['public/uploads/2026/photo.php', 'public/uploads/2026/.htaccess', 'storage/app/forms/note.phtml'])
        ->and(FileIntegrity::problems($result))->toBe(6);

    File::delete($root.'/'.Updater::MANIFEST);
    expect(FileIntegrity::check($root, false)['status'])->toBe('no_manifest');
});

it('checks the release signature of the checksum list', function () {
    $root = integrityRoot($this);
    File::put($root.'/'.Updater::MANIFEST_SIGNATURE, 'c2lnbmF0dXJl');

    $verifier = Mockery::mock(ReleaseVerifier::class);
    $verifier->shouldReceive('verify')->andReturn(true, false);
    app()->instance(ReleaseVerifier::class, $verifier);

    expect(FileIntegrity::check($root, false)['signature'])->toBe('valid')
        ->and(FileIntegrity::check($root, false)['signature'])->toBe('invalid');
});

it('emails administrators once per new set of problems from the nightly check', function () {
    config(['mail.default' => 'array']);
    User::factory()->role('admin')->create(['email' => 'owner@example.com']);
    $root = integrityRoot($this);
    $this->app->setBasePath($root);
    $mails = fn () => app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();

    NightlyChecks::integrity();
    expect($mails())->toHaveCount(0);

    File::put($root.'/app/Core/Kernel.php', '<?php class Kernel { public $changed = true; }');
    NightlyChecks::integrity();
    NightlyChecks::integrity();
    expect($mails())->toHaveCount(1)
        ->and(FileIntegrity::last()['changed'] ?? null)->toBe(['app/Core/Kernel.php']);

    File::put($root.'/app/Core/Extra.php', '<?php');
    NightlyChecks::integrity();
    expect($mails())->toHaveCount(2);
});

it('shows the core file check to administrators with a Check now action', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CoreFiles::class)->assertOk()->callAction('check')->assertNotified();
    expect(FileIntegrity::last())->toHaveKey('checked_at');

    $this->flushSession();
    $this->actingAs(User::factory()->role('editor')->create())->get('/admin/security/core-files')->assertForbidden();
});

it('cleans SVG files of scripts, event handlers, entities and outside links', function () {
    expect(SvgSanitizer::sanitize('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x "boom">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'))->toBeNull();

    $dirty = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10" onload="alert(1)">'
        .'<script>alert(2)</script><foreignObject><div>x</div></foreignObject>'
        .'<a xlink:href="javascript:alert(3)"><circle r="1"/></a><path d="M0 0h10v10z" fill="red" onclick="alert(4)"/>'
        .'<use href="https://evil.example/s.svg#a"/><use href="#local"/><style>@import url(https://evil.example/x.css);</style>'
        .'<rect width="5" height="5" style="fill:url(https://evil.example/p)"/></svg>';

    $clean = SvgSanitizer::sanitize($dirty);

    expect($clean)->toBeString()
        ->toContain('<path', 'viewBox="0 0 10 10"', 'href="#local"')
        ->not->toContain('script', 'onload', 'onclick', 'javascript:', 'foreignObject', 'ENTITY', 'evil.example', '@import');

    expect(SvgSanitizer::sanitize('not an svg'))->toBeNull()
        ->and(SvgSanitizer::sanitize('<html><body>x</body></html>'))->toBeNull();
});

it('checks uploads by their content and only lets the filter narrow the accepted types', function () {
    $dir = storage_path('framework/testing/uploads-'.uniqid());
    $this->cleanup[] = $dir;
    File::ensureDirectoryExists($dir);

    $png = $dir.'/a.png';
    imagepng(imagecreatetruecolor(4, 4), $png);
    File::put($dir.'/fake.jpg', "<?php echo 'x';");
    File::put($dir.'/page.jpg', '<!DOCTYPE html><html><body><p>x</p></body></html>');
    File::put($dir.'/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle r="2"/></svg>');

    expect(UploadGuard::inspect($png))->toBe('image/png')
        ->and(UploadGuard::extension('image/png'))->toBe('png')
        ->and(UploadGuard::inspect($dir.'/fake.jpg'))->toBeNull()
        ->and(UploadGuard::inspect($dir.'/page.jpg'))->toBeNull()
        ->and(UploadGuard::inspect($dir.'/icon.svg'))->toBe('image/svg+xml')
        ->and(File::get($dir.'/icon.svg'))->not->toContain('onload')->toContain('<circle');

    Hooks::filter('media.upload.types', fn (array $types) => [...array_diff($types, ['image/svg+xml']), 'text/html', 'application/x-php']);

    expect(UploadGuard::accepted())->not->toContain('image/svg+xml', 'text/html', 'application/x-php')
        ->and(UploadGuard::inspect($dir.'/icon.svg'))->toBeNull()
        ->and(UploadGuard::inspect($png))->toBe('image/png');
});

it('keeps the uploads folder rules in place, and the doctor restores them', function () {
    $path = UploadsFolder::path();
    $original = File::exists($path) ? File::get($path) : null;

    try {
        expect(UploadsFolder::status())->toBe('ok');

        File::put($path, "Options +ExecCGI\n");
        expect(UploadsFolder::status())->toBe('changed');

        File::delete($path);
        expect(UploadsFolder::status())->toBe('missing');

        Artisan::call('qalam:doctor', ['--json' => true, '--lang' => 'en', '--no-interaction' => true]);
        $checks = collect(json_decode(Artisan::output(), true)['data']['checks']);

        expect($checks->firstWhere('key', 'uploads'))->toMatchArray(['status' => 'ok'])
            ->and($checks->firstWhere('key', 'uploads')['detail'])->toContain('put back')
            ->and(UploadsFolder::status())->toBe('ok')
            ->and($checks->firstWhere('key', 'integrity'))->not->toBeNull();
    } finally {
        $original === null ? File::delete($path) : File::put($path, $original);
    }
});

it('records the permissions an owner accepted and reports the new ones on an update', function () {
    expect(PluginPermissions::declared(['permissions' => ['db', 'mail', 'root-access', 'db']]))->toBe(['db', 'mail'])
        ->and(PluginPermissions::grant('demo-shop', ['db', 'admin-pages']))->toBe([])
        ->and(PluginPermissions::granted('demo-shop'))->toBe(['db', 'admin-pages'])
        ->and(PluginPermissions::grant('demo-shop', ['db', 'admin-pages', 'http-outbound', 'bogus']))->toBe(['http-outbound'])
        ->and(PluginPermissions::grant('demo-shop', ['db', 'admin-pages', 'http-outbound']))->toBe([])
        ->and(ActivityLog::query()->where('action', 'plugin.permissions_granted')->count())->toBe(2)
        ->and(PluginPermissions::summary(['permissions' => ['db', 'mail'], 'new_permissions' => ['mail']]))->toBeString();

    PluginPermissions::forget('demo-shop');
    expect(PluginPermissions::granted('demo-shop'))->toBe([]);
});

it('notes a plugin using something it did not declare, once a day, and never for core modules', function () {
    $this->cleanup[] = base_path('plugins/perm-probe');
    expect(Artisan::call('qalam:make:plugin', ['slug' => 'perm-probe', '--no-interaction' => true]))->toBe(0);
    $manifest = json_decode(File::get(base_path('plugins/perm-probe/plugin.json')), true);
    expect($manifest['permissions'])->toBe(['db', 'admin-pages', 'cron']);
    $manifest['permissions'] = ['admin-pages', 'cron'];
    File::put(base_path('plugins/perm-probe/plugin.json'), json_encode($manifest));
    app(PluginManager::class)->forgetRecords();

    $fired = [];
    Hooks::action('plugin.permission_exceeded', function (string $slug, string $permission) use (&$fired) {
        $fired[] = $slug.':'.$permission;
    });

    PluginPermissions::check('perm-probe', 'db', 'database/migrations');
    PluginPermissions::reset();
    PluginPermissions::check('perm-probe', 'db', 'database/migrations');
    PluginPermissions::check('perm-probe', 'cron');
    PluginPermissions::check('qalam-seo', 'http-outbound', 'example.com');

    expect(PluginPermissions::exceeded())->toBe(['perm-probe' => ['db']])
        ->and($fired)->toBe(['perm-probe:db'])
        ->and(ActivityLog::query()->where('action', 'plugin.permission_exceeded')->count())->toBe(1);

    PluginPermissions::grant('perm-probe', ['db', 'admin-pages', 'cron']);
    expect(PluginPermissions::exceeded())->toBe([]);
});

it('does not flag a use the plugin declares now, even if an older version was flagged for it', function () {
    $this->cleanup[] = base_path('plugins/perm-stale');
    expect(Artisan::call('qalam:make:plugin', ['slug' => 'perm-stale', '--no-interaction' => true]))->toBe(0);
    app(PluginManager::class)->forgetRecords();

    app(\App\Core\Settings\Settings::class)->set(PluginPermissions::EXCEEDED, ['perm-stale' => ['db', 'cron', 'mail'], 'perm-gone' => ['db']]);

    expect(PluginPermissions::exceeded())->toBe(['perm-stale' => ['mail']]);
});

it('ships every bundled plugin with a known list of permissions', function () {
    foreach (File::directories(base_path('plugins')) as $dir) {
        if (! is_file($dir.'/plugin.json') || basename($dir) === 'perm-probe') {
            continue;
        }

        $manifest = json_decode(File::get($dir.'/plugin.json'), true);

        expect($manifest)->toHaveKey('permissions')
            ->and(array_diff($manifest['permissions'], PluginPermissions::KNOWN))->toBe([]);
    }
});

it('waits while another update runs and reports nothing to do without a release', function () {
    $updates = Mockery::mock(UpdateService::class);
    $updates->shouldReceive('available')->andReturn(null, ['version' => '9.9.9', 'security' => true], ['version' => '9.9.9', 'security' => true]);
    $updates->shouldReceive('run')->once()->andThrow(new RuntimeException('update_in_progress'));
    $compat = Mockery::mock(CompatibilityCheck::class);
    $compat->shouldReceive('against')->andReturn([]);
    $auto = new AutoSecurityUpdate($updates, app(Settings::class), $compat);

    expect($auto->run())->toBe('none');

    UpdateProgress::start('0.8.5', '9.9.9');
    expect($auto->run())->toBe('busy');

    UpdateProgress::clear();
    expect($auto->run())->toBe('busy');
});

it('marks the progress as failed when staging a security release throws', function () {
    $updates = Mockery::mock(UpdateService::class);
    $updates->shouldReceive('available')->andReturn(['version' => '9.9.9', 'security' => true]);
    $updates->shouldReceive('run')->once()->andThrow(new RuntimeException('disk full'));
    $compat = Mockery::mock(CompatibilityCheck::class);
    $compat->shouldReceive('against')->andReturn([]);

    expect((new AutoSecurityUpdate($updates, app(Settings::class), $compat))->run())->toBe('failed')
        ->and(UpdateProgress::get()['status'])->toBe(UpdateProgress::FAILED);
});
