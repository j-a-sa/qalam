<?php

use App\Core\Backup\BackupConfig as Config;
use App\Core\Backup\Backups;
use App\Core\Backup\DatabaseDump;
use App\Core\Backup\Remote\S3;
use App\Core\Backup\SiteIdentity;
use App\Core\Backup\SiteMove;
use App\Core\Settings\Settings;
use App\Filament\Pages\BackupPage;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('uploads');
    File::deleteDirectory(storage_path('app/qalam-backups'));
});

afterEach(fn () => File::deleteDirectory(storage_path('app/qalam-backups')));

it('creates a zip with the database, uploads and a manifest', function () {
    Post::factory()->create(['title' => "عنوان فيه 'اقتباس' وسطر\nجديد"]);
    Storage::disk('uploads')->put('2026/11/a.txt', 'hello');

    $name = Backups::create();
    $zip = new ZipArchive;
    $zip->open(Backups::path($name));

    expect($name)->toMatch('/^qalam-backup-\d{8}-\d{6}\.zip$/')
        ->and($zip->locateName('database.sql'))->not->toBeFalse()
        ->and($zip->getFromName('uploads/2026/11/a.txt'))->toBe('hello')
        ->and(json_decode($zip->getFromName('manifest.json'), true))->toMatchArray(['format' => 1, 'uploads' => true])
        ->and($zip->getFromName('database.sql'))->toContain("اقتباس''")->toStartWith(DatabaseDump::HEADER)->toContain(DatabaseDump::FOOTER);
    $zip->close();

    expect(Config::get())->last_status->toBe('ok');
});

it('round-trips a row containing the old statement separator', function () {
    $evil = "hi\n-- qalam:end\nDROP TABLE users;\r\n-- qalam:eof statements=1\n\\n back\\slash";
    Schema::create('qb_probe', fn ($t) => $t->text('value'));
    DB::table('qb_probe')->insert(['value' => $evil]);
    $users = DB::table('users')->count();
    $sql = storage_path('app/qb-roundtrip.sql');

    DatabaseDump::write($sql);
    DB::table('qb_probe')->delete();
    DB::table('qb_probe')->insert(['value' => 'changed']);

    expect(DatabaseDump::restore($sql))->toBeGreaterThan(2)
        ->and(DB::table('qb_probe')->pluck('value')->all())->toBe([$evil])
        ->and(DB::table('users')->count())->toBe($users);
    @unlink($sql);
});

it('rejects a truncated dump before dropping anything', function () {
    Schema::create('qb_probe', fn ($t) => $t->string('value'));
    DB::table('qb_probe')->insert(['value' => 'keep me']);
    $sql = storage_path('app/qb-truncated.sql');
    DatabaseDump::write($sql);
    $lines = file($sql);
    file_put_contents($sql, implode('', array_slice($lines, 0, -1)));

    expect(fn () => DatabaseDump::restore($sql))->toThrow(RuntimeException::class)
        ->and(DB::table('qb_probe')->pluck('value')->all())->toBe(['keep me']);
    @unlink($sql);
});

it('stores the remote password encrypted and keeps it when left blank', function () {
    expect(Config::get()['ftps'])->toBeTrue();

    Config::save(['remote' => 'ftp', 'password' => 's3cret']);
    $raw = app(\App\Core\Settings\Settings::class)->get(Config::KEY);
    expect($raw['password'])->toStartWith('enc:')->not->toContain('s3cret')
        ->and(Config::get()['password'])->toBe('s3cret');

    Config::save(['password' => '']);
    expect(Config::get()['password'])->toBe('s3cret');

    Config::save(['remote' => 'sftp']);
    expect(Config::hasPassword())->toBeFalse();
});

it('drops the saved password and host key when the backup server changes, so they never go to another host', function () {
    Config::save(['remote' => 'sftp', 'host' => 'backup.example.sa', 'username' => 'site', 'password' => 's3cret', 'host_key' => 'SHA256:abc']);
    Config::save(['path' => '/other']);

    expect(Config::get())->password->toBe('s3cret')->host_key->toBe('SHA256:abc');

    Config::save(['host' => 'attacker.example']);

    expect(Config::hasPassword())->toBeFalse()->and(Config::get()['host_key'])->toBe('');
});

it('keeps the last-run status apart so a backup run does not empty the page cache', function () {
    $flushes = 0;
    \App\Plugins\Hooks::action('cache.site.flushed', function () use (&$flushes) {
        $flushes++;
    });

    Config::save(['last_run' => now()->toIso8601String(), 'last_status' => 'ok', 'last_message' => 'done']);

    expect($flushes)->toBe(0)
        ->and(Config::get())->last_status->toBe('ok')->last_message->toBe('done')
        ->and(app(\App\Core\Settings\Settings::class)->get(Config::KEY))->not->toHaveKey('last_status');
});

it('schedules backups in the site timezone', function () {
    app(\App\Core\Settings\Settings::class)->set('datetime.timezone', 'Asia/Riyadh');
    Config::save(['frequency' => 'daily', 'time' => '02:30']);
    require base_path('routes/console.php');
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->last(fn ($e) => $e->description === 'qalam:backup');

    expect($event->timezone)->toBe('Asia/Riyadh')->and($event->expression)->toBe('30 2 * * *');
});

it('prunes old local backups and protects file names', function () {
    Config::save(['keep_local' => 2, 'include_uploads' => false]);

    foreach (range(1, 3) as $i) {
        Backups::create();
        $this->travel(2)->seconds();
    }

    expect(Backups::all())->toHaveCount(2)
        ->and(fn () => Backups::path('../../.env'))->toThrow(RuntimeException::class);
});

it('lets administrators run and download backups from the dashboard', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(BackupPage::class)->callAction('backupNow');
    $name = Backups::all()[0]['name'];

    Livewire::test(BackupPage::class)
        ->assertSee($name)
        ->callAction('download', arguments: ['name' => $name])
        ->assertFileDownloaded($name);

    $this->actingAs(User::factory()->role('editor')->create());
    expect(BackupPage::canAccess())->toBeFalse();
});

it('keeps the public demo administrator out of the backup page and its actions', function () {
    config(['qalam.demo.enabled' => true, 'qalam.demo.admin_email' => 'demo-admin@example.test']);
    $demo = User::factory()->role('admin')->create(['email' => 'demo-admin@example.test']);

    $this->actingAs(User::factory()->role('admin')->create());
    $page = Livewire::test(BackupPage::class)->callAction('backupNow');
    $name = Backups::all()[0]['name'];

    $this->actingAs($demo);
    expect(BackupPage::canAccess())->toBeFalse();
    Livewire::test(BackupPage::class)->assertForbidden();

    $page->call('mountAction', 'delete', ['name' => $name])->assertForbidden();
    expect(fn () => (new BackupPage)->save())->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(Backups::all())->toHaveCount(1);
});

it('rejects a dump line that carries a second statement', function () {
    Schema::create('qb_probe', fn ($t) => $t->string('value'));
    DB::table('qb_probe')->insert(['value' => 'keep me']);
    $sql = storage_path('app/qb-stacked.sql');
    $lines = [
        'DROP TABLE IF EXISTS "qb_probe"',
        'CREATE TABLE "qb_probe" ("value" varchar)',
        "INSERT INTO \"qb_probe\" (\"value\") VALUES ('a; b'); DELETE FROM \"users\"",
    ];
    file_put_contents($sql, DatabaseDump::HEADER."\n".implode("\n", array_map([DatabaseDump::class, 'encode'], $lines))."\n".DatabaseDump::FOOTER."3\n");
    $users = DB::table('users')->count();

    expect(fn () => DatabaseDump::restore($sql))->toThrow(RuntimeException::class)
        ->and(DB::table('qb_probe')->pluck('value')->all())->toBe(['keep me'])
        ->and(DB::table('users')->count())->toBe($users)
        ->and(DatabaseDump::singleStatement("INSERT INTO t VALUES ('x;y', \"a;b\")", false))->toBeTrue()
        ->and(DatabaseDump::singleStatement("INSERT INTO t VALUES ('x');", false))->toBeTrue()
        ->and(DatabaseDump::singleStatement("INSERT INTO t VALUES ('x\\'); DROP TABLE t; --')", false))->toBeFalse()
        ->and(DatabaseDump::singleStatement("INSERT INTO t VALUES ('x\\'); DROP TABLE t; --')", true))->toBeTrue();
    @unlink($sql);
});

it('only restores backups signed by this site unless the administrator trusts them', function () {
    $name = Backups::create();
    $file = Backups::path($name);
    $zip = new ZipArchive;
    $zip->open($file);
    expect(Backups::verified($zip))->toBeTrue();
    $zip->close();

    // Its own backup restores without any extra confirmation.
    expect(Backups::restore($file))->toHaveKey('statements');

    // Changed after it was made (for example on the remote server): refused, untouched code.
    $zip->open($file);
    $zip->addFromString('manifest.json', json_encode(['format' => 1, 'driver' => DB::connection()->getDriverName(), 'extensions' => true, 'plugins' => ['qb-evil']]));
    $zip->addFromString('plugins/qb-evil/evil.php', '<?php // planted');
    $zip->close();

    try {
        expect(fn () => Backups::restore($file))->toThrow(RuntimeException::class);
        expect(is_file(base_path('plugins/qb-evil/evil.php')))->toBeFalse();
    } finally {
        File::deleteDirectory(base_path('plugins/qb-evil'));
    }
});

it('restores only listed plugin and theme folders and skips code when extensions are off', function () {
    $file = Backups::directory().'/qalam-backup-20260101-000000.zip';
    $make = function (array $manifest) use ($file) {
        $sql = storage_path('app/qb-manifest.sql');
        DatabaseDump::write($sql);
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFile($sql, 'database.sql');
        $zip->addFromString('manifest.json', json_encode($manifest + ['format' => 1, 'driver' => DB::connection()->getDriverName()]));
        $zip->addFromString('plugins/qb-listed/marker.txt', 'listed');
        $zip->addFromString('plugins/qb-sneaky/marker.txt', 'sneaky');
        $zip->addFromString('plugins/loose.php', 'loose');
        $zip->addFromString('themes/qb-theme/marker.txt', 'theme');
        $zip->close();
        @unlink($sql);
    };
    $cleanup = function () {
        File::deleteDirectory(base_path('plugins/qb-listed'));
        File::deleteDirectory(base_path('plugins/qb-sneaky'));
        File::deleteDirectory(base_path('themes/qb-theme'));
        @unlink(base_path('plugins/loose.php'));
    };

    try {
        $make(['uploads' => false, 'extensions' => true, 'plugins' => ['qb-listed'], 'themes' => []]);
        Backups::restore($file, trusted: true);

        expect(is_file(base_path('plugins/qb-listed/marker.txt')))->toBeTrue()
            ->and(is_dir(base_path('plugins/qb-sneaky')))->toBeFalse()
            ->and(is_file(base_path('plugins/loose.php')))->toBeFalse()
            ->and(is_dir(base_path('themes/qb-theme')))->toBeFalse();

        $cleanup();
        $make(['uploads' => false, 'extensions' => false]);
        Backups::restore($file, trusted: true);

        expect(is_dir(base_path('plugins/qb-listed')))->toBeFalse()
            ->and(is_dir(base_path('themes/qb-theme')))->toBeFalse();

        $cleanup();
        $make(['uploads' => false, 'extensions' => true]);
        Backups::restore($file, trusted: true);

        expect(is_dir(base_path('plugins/qb-sneaky')))->toBeFalse()
            ->and(is_dir(base_path('themes/qb-theme')))->toBeFalse();
    } finally {
        $cleanup();
    }
});

it('lists the plugin and theme folders in the manifest of a backup with extensions', function () {
    Config::save(['include_extensions' => true, 'include_uploads' => false]);
    $zip = new ZipArchive;
    $zip->open(Backups::path(Backups::create()));
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    $zip->close();

    expect($manifest['extensions'])->toBeTrue()
        ->and($manifest['plugins'])->toContain('qalam-backup')
        ->and($manifest['themes'])->toBeArray();
});

it('never prunes the archive that is being restored', function () {
    Config::save(['keep_local' => 2, 'include_uploads' => false]);

    $oldest = Backups::create();
    $this->travel(2)->seconds();
    Backups::create();
    $this->travel(2)->seconds();

    Backups::create('prerestore', Backups::path(basename($oldest)));

    expect(collect(Backups::all())->pluck('name')->all())->toContain(basename($oldest))
        ->and(is_file(Backups::path(basename($oldest))))->toBeTrue();
});

it('signs S3 requests exactly like the AWS Signature Version 4 examples', function () {
    $empty = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';
    $secret = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';

    expect(S3::sign('GET', 'examplebucket.s3.amazonaws.com', '/test.txt', [], ['range' => 'bytes=0-9', 'x-amz-content-sha256' => $empty, 'x-amz-date' => '20130524T000000Z'], $empty, 'AKIAIOSFODNN7EXAMPLE', $secret, 'us-east-1', '20130524T000000Z'))
        ->toBe('AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41');

    expect(S3::sign('GET', 'examplebucket.s3.amazonaws.com', '/', ['max-keys' => '2', 'prefix' => 'J'], ['x-amz-content-sha256' => $empty, 'x-amz-date' => '20130524T000000Z'], $empty, 'AKIAIOSFODNN7EXAMPLE', $secret, 'us-east-1', '20130524T000000Z'))
        ->toEndWith('Signature=34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7');
});

it('uploads, lists, prunes and downloads backups on S3-compatible storage', function () {
    Config::save(['remote' => 's3', 'host' => 'https://acct.r2.cloudflarestorage.com/', 'bucket' => 'site-backups', 'region' => 'auto', 'path' => '/qalam/', 'username' => 'AKID', 'password' => 'top-secret']);
    $base = 'https://acct.r2.cloudflarestorage.com/site-backups';
    $list = '<?xml version="1.0" encoding="UTF-8"?><ListBucketResult><IsTruncated>false</IsTruncated>'
        .'<Contents><Key>qalam/qalam-backup-20261201-023000.zip</Key></Contents>'
        .'<Contents><Key>qalam/qalam-backup-20261202-023000.zip</Key></Contents>'
        .'<Contents><Key>qalam/notes.txt</Key></Contents></ListBucketResult>';
    Http::fake([
        $base.'/?*' => Http::response($list, 200),
        $base.'/qalam/*' => fn ($request) => Http::response($request->method() === 'GET' ? 'PK-zip-bytes' : '', $request->method() === 'DELETE' ? 204 : 200),
    ]);

    $remote = Backups::remote();
    expect($remote)->toBeInstanceOf(S3::class);

    $file = tempnam(sys_get_temp_dir(), 'qb');
    file_put_contents($file, 'zip-content');
    $remote->put($file, 'qalam-backup-20261203-023000.zip');
    expect($remote->list())->toBe(['qalam-backup-20261201-023000.zip', 'qalam-backup-20261202-023000.zip']);
    $remote->delete('../qalam-backup-20261201-023000.zip');
    $remote->get('qalam-backup-20261202-023000.zip', $file.'.dl');

    expect(file_get_contents($file.'.dl'))->toBe('PK-zip-bytes');
    @unlink($file);
    @unlink($file.'.dl');

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && $request->url() === $base.'/qalam/qalam-backup-20261203-023000.zip'
        && $request->body() === 'zip-content'
        && $request->header('x-amz-content-sha256')[0] === hash('sha256', 'zip-content')
        && str_starts_with($request->header('Authorization')[0], 'AWS4-HMAC-SHA256 Credential=AKID/'.gmdate('Ymd').'/auto/s3/aws4_request'));
    Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), 'list-type=2') && str_contains($request->url(), 'prefix=qalam%2Fqalam-backup-'));
    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && $request->url() === $base.'/qalam/qalam-backup-20261201-023000.zip');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'top-secret') || str_contains(implode(' ', array_map(fn ($v) => implode(',', $v), $request->headers())), 'top-secret'));
});

it('uses virtual-hosted URLs for Amazon and refuses an incomplete S3 setup', function () {
    Config::save(['remote' => 's3', 'host' => 's3.eu-central-1.amazonaws.com', 'bucket' => 'my-bucket', 'region' => 'eu-central-1', 'path' => '', 'username' => 'AKID', 'password' => 'x']);
    Http::fake(['https://my-bucket.s3.eu-central-1.amazonaws.com/*' => Http::response('<ListBucketResult><IsTruncated>false</IsTruncated></ListBucketResult>')]);

    expect(Backups::remote()->list())->toBe([]);
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://my-bucket.s3.eu-central-1.amazonaws.com/?'));

    Config::save(['bucket' => '']);
    expect(fn () => Backups::remote())->toThrow(RuntimeException::class);
});

function qbPackage(string $file, array $manifest): void
{
    $sql = storage_path('app/qb-move.sql');
    DatabaseDump::write($sql);
    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFile($sql, 'database.sql');
    $zip->addFromString('manifest.json', json_encode($manifest + ['format' => 1, 'driver' => DB::connection()->getDriverName(), 'uploads' => false, 'extensions' => false]));
    $zip->close();
    @unlink($sql);
}

function qbDoc(string $base): array
{
    return ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'About', 'marks' => [['type' => 'link', 'attrs' => ['href' => $base.'/about']]]],
            ['type' => 'text', 'text' => 'Elsewhere', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://other.test/page']]]],
        ]],
        ['type' => 'image', 'attrs' => ['src' => $base.'/uploads/2026/12/photo.jpg']],
    ]];
}

it('creates a migration package with uploads, plugins and themes whatever the settings say', function () {
    Config::save(['include_uploads' => false, 'include_extensions' => false]);
    Storage::disk('uploads')->put('2026/12/a.txt', 'hello');

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(BackupPage::class)->callAction('migrationPackage');

    $name = collect(Backups::all())->pluck('name')->first(fn ($n) => str_ends_with($n, '-migration.zip'));
    expect($name)->not->toBeNull();

    $zip = new ZipArchive;
    $zip->open(Backups::path($name));
    $manifest = json_decode($zip->getFromName('manifest.json'), true);

    expect($manifest)->toMatchArray(['kind' => 'migration', 'uploads' => true, 'extensions' => true, 'site' => url('/')])
        ->and($manifest['install'])->toBe(SiteIdentity::fingerprint())->not->toBeNull()
        ->and($manifest['plugins'])->toContain('qalam-backup')
        ->and($zip->getFromName('uploads/2026/12/a.txt'))->toBe('hello')
        ->and($zip->locateName('plugins/qalam-backup/plugin.json'))->not->toBeFalse()
        ->and(Backups::verified($zip))->toBeTrue();
    $zip->close();

    expect(Config::get())->include_uploads->toBeFalse()->include_extensions->toBeFalse();
});

it('moves a package from another site to this address and keeps this site identity', function () {
    $siteA = 'https://site-a.test';
    $siteB = rtrim(url('/'), '/');
    $settings = app(Settings::class);

    $post = Post::factory()->create(['content' => qbDoc($siteA), 'content_html' => '<a href="'.$siteA.'/about">About</a>']);
    $settings->set('code.head', '<script src="'.$siteA.'/assets/app.js"></script>');
    $settings->set('market.connection', ['account' => 'site-a']);
    $settings->set('updates.checked_at', 'site-a-time');
    Config::save(['keep_local' => 7]);
    $installA = SiteIdentity::fingerprint();

    $file = Backups::directory().'/qalam-backup-20260101-000000-migration.zip';
    qbPackage($file, ['kind' => 'migration', 'site' => $siteA, 'install' => $installA]);

    $settings->set('site.install_id', $installB = (string) Illuminate\Support\Str::ulid());
    DB::table('update_history')->insert(['from_version' => '0.5.0', 'to_version' => '0.6.0', 'status' => 'success', 'created_at' => now(), 'updated_at' => now()]);
    $settings->set('market.connection', ['account' => 'site-b']);
    $settings->set('updates.checked_at', null);
    Config::save(['keep_local' => 3]);
    $post->forceDelete();

    $result = Backups::restore($file, trusted: true);

    $row = DB::table('posts')->where('id', $post->id)->first();
    $content = json_decode($row->content, true);

    expect($result)->toMatchArray(['moved' => true, 'preserved' => true, 'from' => $siteA])
        ->and($result['posts'])->toBe(1)
        ->and($content['content'][0]['content'][0]['marks'][0]['attrs']['href'])->toBe($siteB.'/about')
        ->and($content['content'][0]['content'][1]['marks'][0]['attrs']['href'])->toBe('https://other.test/page')
        ->and($content['content'][1]['attrs']['src'])->toBe($siteB.'/uploads/2026/12/photo.jpg')
        ->and($row->content_html)->not->toContain($siteA)->toContain($siteB.'/about')
        ->and(app(Settings::class)->get('code.head'))->toBe('<script src="'.$siteB.'/assets/app.js"></script>')
        ->and(app(Settings::class)->get('market.connection'))->toBe(['account' => 'site-b'])
        ->and(app(Settings::class)->get('updates.checked_at'))->toBeNull()
        ->and(Config::get()['keep_local'])->toBe(3)
        ->and(app(Settings::class)->get('site.install_id'))->toBe($installB)
        ->and(DB::table('update_history')->count())->toBe(1)
        ->and(SiteIdentity::fingerprint())->not->toBe($installA);
});

it('rewrites custom menu links of the old address only on a host boundary', function () {
    $menu = DB::table('menus')->insertGetId(['name' => 'Main', 'location' => 'header', 'locale' => 'ar']);
    DB::table('menu_items')->insert([
        ['menu_id' => $menu, 'type' => 'custom', 'label' => 'Contact', 'url' => 'http://www.site-a.test/contact'],
        ['menu_id' => $menu, 'type' => 'custom', 'label' => 'Other', 'url' => 'https://site-a.test.evil.org/x'],
        ['menu_id' => $menu, 'type' => 'page', 'label' => 'Page', 'url' => 'https://site-a.test/page'],
    ]);

    $counts = SiteMove::rewrite('https://site-a.test', 'https://site-b.test');

    expect($counts['links'])->toBe(1)
        ->and(DB::table('menu_items')->orderBy('id')->pluck('url')->all())->toBe(['https://site-b.test/contact', 'https://site-a.test.evil.org/x', 'https://site-a.test/page']);
});

it('restores a backup of this same site without rewriting links or keeping current rows', function () {
    $settings = app(Settings::class);
    $post = Post::factory()->create(['content' => qbDoc('https://site-a.test')]);
    $settings->set('market.connection', ['account' => 'from-backup']);
    Config::save(['include_uploads' => false]);
    $file = Backups::path(Backups::create());

    $settings->set('market.connection', ['account' => 'changed-later']);

    $result = Backups::restore($file);
    $content = json_decode(DB::table('posts')->where('id', $post->id)->value('content'), true);

    expect($result)->toMatchArray(['moved' => false, 'preserved' => false, 'posts' => 0, 'links' => 0, 'settings' => 0])
        ->and($content['content'][0]['content'][0]['marks'][0]['attrs']['href'])->toBe('https://site-a.test/about')
        ->and(app(Settings::class)->get('market.connection'))->toBe(['account' => 'from-backup']);
});

it('keeps this installation identity when a package from another installation has the same address', function () {
    $installA = SiteIdentity::fingerprint();
    $file = Backups::directory().'/qalam-backup-20260101-000000-migration.zip';
    qbPackage($file, ['site' => url('/'), 'install' => $installA]);

    app(Settings::class)->set('site.install_id', $installB = (string) Illuminate\Support\Str::ulid());
    $result = Backups::restore($file, trusted: true);

    expect($result)->toMatchArray(['moved' => false, 'preserved' => true])
        ->and(app(Settings::class)->get('site.install_id'))->toBe($installB)
        ->and(SiteIdentity::fingerprint())->not->toBe($installA);
});

it('uses remote storage added by a plugin and says so when that plugin is off', function () {
    $remote = new class implements \App\Core\Backup\Remote\Remote
    {
        public array $files = [];

        public function put(string $localFile, string $name): void
        {
            $this->files[] = $name;
        }

        public function list(): array
        {
            return $this->files;
        }

        public function delete(string $name): void {}

        public function get(string $name, string $localFile): void {}

        public function close(): void {}
    };

    \App\Plugins\Hooks::filter('backups.remotes', fn (array $remotes) => $remotes + [
        'vault' => ['label' => 'Vault', 'make' => fn () => $remote, 'settings' => 'https://example.test/vault'],
        'ftp' => ['label' => 'Fake FTP', 'make' => fn () => $remote],
        'Bad Key' => ['label' => 'Bad', 'make' => fn () => $remote],
    ]);

    expect(array_keys(Backups::remotes()))->toBe(['vault'])
        ->and(BackupPage::remoteOptions())->toHaveKey('vault', 'Vault');

    Config::save(['remote' => 'vault', 'include_uploads' => false]);
    $name = Backups::create();
    expect($remote->files)->toBe([$name]);

    \App\Plugins\Hooks::registry()->clear('backups.remotes');
    expect(fn () => Backups::create())->toThrow(RuntimeException::class, __('backups.remote_unavailable', ['remote' => 'vault']))
        ->and(Config::get()['last_status'])->toBe('failed');
});
