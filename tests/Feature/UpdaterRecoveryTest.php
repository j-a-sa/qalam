<?php

use App\Core\Maintenance\MaintenanceMode;
use App\Core\Settings\Settings;
use App\Models\User;
use App\Releases\ReleaseVerifier;
use App\Updater\DatabaseBackup;
use App\Updater\UpdateHistory;
use App\Updater\UpdateLock;
use App\Updater\Updater;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReleaseKeys;

/*
 * Two-step core updates (stage in one request, finish in the next), crash recovery and the update lock.
 */

class RecordingDatabaseBackup extends DatabaseBackup
{
    public array $restored = [];

    public function __construct(private readonly bool $works = true) {}

    public function supported(): bool
    {
        return true;
    }

    public function backup(string $file): bool
    {
        if ($this->works) {
            file_put_contents($file, 'dump');
        }

        return $this->works;
    }

    public function restore(string $file): void
    {
        $this->restored[] = $file;
    }
}

beforeEach(function () {
    $this->base = sys_get_temp_dir().'/qalam-recovery-'.uniqid();
    $this->root = $this->base.'/site';
    $this->work = $this->base.'/work';

    foreach (['app/Foo.php' => 'old', 'old/removed.txt' => 'gone soon', '.env' => 'SECRET=1'] as $path => $contents) {
        File::ensureDirectoryExists(dirname($this->root.'/'.$path));
        File::put($this->root.'/'.$path, $contents);
    }

    File::put($this->root.'/.qalam-manifest.json', json_encode(['version' => '0.1.0', 'files' => ['app/Foo.php' => 'x', 'old/removed.txt' => 'x']]));
    File::ensureDirectoryExists($this->work);

    $this->migrated = false;
    $this->verifier = new ReleaseVerifier(ReleaseKeys::publicKey());
});

afterEach(fn () => File::deleteDirectory($this->base));

function recoveryRelease(object $test, string $version = '0.2.0'): array
{
    $files = ['app/Foo.php' => 'new', 'config/new.txt' => 'added'];
    $zipPath = $test->base.'/release-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);

    foreach ($files as $path => $contents) {
        $zip->addFromString('qalam/'.$path, $contents);
    }

    $zip->addFromString('qalam/.qalam-manifest.json', json_encode(['version' => $version, 'files' => array_map(fn () => 'x', $files)]));
    $zip->close();

    $sha = hash_file('sha256', $zipPath);

    return [$zipPath, $sha, ReleaseKeys::sign($sha)];
}

function recoveryUpdater(object $test, ?Closure $migrate = null, ?DatabaseBackup $database = null): Updater
{
    return new Updater(
        $test->root,
        $test->work,
        $test->verifier,
        $migrate ?? function () use ($test) {
            $test->migrated = true;
        },
        $database,
    );
}

function recoveryService(object $test): UpdateService
{
    return new class(app(Settings::class), $test->verifier, $test->root, $test->work) extends UpdateService
    {
        protected function afterUpdate(): void
        {
            // optimize:clear / filament:assets would touch the real application.
        }
    };
}

function fakeReleaseServer(array $release): void
{
    [$zip, $sha, $sig] = $release;

    Http::fake([
        '*/core/updates' => Http::response(['version' => '9.9.9', 'download_url' => 'https://downloads.qalamcms.com/qalam.zip', 'sha256' => $sha, 'signature' => $sig]),
        'downloads.qalamcms.com/*' => Http::response(File::get($zip)),
    ]);
}

function setPhase(string $statePath, string $phase, array $extra = []): array
{
    $state = json_decode(File::get($statePath), true);
    File::put($statePath, json_encode(['phase' => $phase] + $extra + $state));

    return $state;
}

it('stages the files without migrating, and finishes in a later step', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    File::ensureDirectoryExists($this->root.'/bootstrap/cache');
    File::put($this->root.'/bootstrap/cache/config.php', '<?php return [];');

    $updater = recoveryUpdater($this);
    $updater->stage($zip, $sha, $sig, '0.2.0', ['history_id' => 7]);

    expect(File::get($this->root.'/app/Foo.php'))->toBe('new')
        ->and($this->migrated)->toBeFalse()
        ->and($updater->pending()['phase'])->toBe(Updater::PHASE_SWAPPED)
        ->and(is_file($this->root.'/bootstrap/cache/config.php'))->toBeFalse();

    $result = recoveryUpdater($this)->finish();

    expect($this->migrated)->toBeTrue()
        ->and($result['context'])->toBe(['history_id' => 7])
        ->and($updater->pending())->toBeNull();
});

it('refuses to stage a second update while one is waiting to be finished', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    recoveryUpdater($this)->stage($zip, $sha, $sig, '0.2.0');

    expect(fn () => recoveryUpdater($this)->stage($zip, $sha, $sig, '0.2.0'))->toThrow(RuntimeException::class, 'update_pending');
});

it('rolls back files left half-swapped by a crashed request, leaving the database alone', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    $database = new RecordingDatabaseBackup;
    $updater = recoveryUpdater($this, database: $database);
    $updater->stage($zip, $sha, $sig, '0.2.0');
    setPhase($updater->statePath(), Updater::PHASE_SWAPPING);

    expect(fn () => recoveryUpdater($this, database: $database)->finish())->toThrow(RuntimeException::class, 'rolled_back: interrupted');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and(File::get($this->root.'/old/removed.txt'))->toBe('gone soon')
        ->and(file_exists($this->root.'/config/new.txt'))->toBeFalse()
        ->and(json_decode(File::get($this->root.'/.qalam-manifest.json'), true)['version'])->toBe('0.1.0')
        ->and($database->restored)->toBe([])
        ->and($this->migrated)->toBeFalse()
        ->and($updater->pending())->toBeNull();
});

it('restores files and database when a crashed request was migrating', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    $database = new RecordingDatabaseBackup;
    $updater = recoveryUpdater($this, database: $database);
    $updater->stage($zip, $sha, $sig, '0.2.0');
    $state = setPhase($updater->statePath(), Updater::PHASE_MIGRATING, ['migrating_at' => time() - 60]);

    expect(fn () => recoveryUpdater($this, database: $database)->finish())->toThrow(RuntimeException::class, 'rolled_back: interrupted');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and($database->restored)->toBe([$state['database']])
        ->and(is_file($state['database']))->toBeFalse();
});

it('keeps the database and its snapshot when the interrupted migration is too old to restore', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    $database = new RecordingDatabaseBackup;
    $updater = recoveryUpdater($this, database: $database);
    $updater->stage($zip, $sha, $sig, '0.2.0');
    $state = setPhase($updater->statePath(), Updater::PHASE_MIGRATING, ['migrating_at' => time() - Updater::RESTORE_WINDOW - 60]);
    $finisher = recoveryUpdater($this, database: $database);

    expect(fn () => $finisher->finish())->toThrow(RuntimeException::class, 'rolled_back: interrupted');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and($database->restored)->toBe([])
        ->and(is_file($state['database']))->toBeTrue()
        ->and(implode("\n", $finisher->log()))->toContain('database not restored')
        ->and($finisher->pending())->toBeNull();
});

it('restores the database when the migration fails in the finishing step', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    $database = new RecordingDatabaseBackup;
    recoveryUpdater($this, database: $database)->stage($zip, $sha, $sig, '0.2.0');

    $finisher = recoveryUpdater($this, fn () => throw new RuntimeException('migration broke'), $database);

    expect(fn () => $finisher->finish())->toThrow(RuntimeException::class, 'rolled_back: migration broke');
    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and($database->restored)->toHaveCount(1)
        ->and($finisher->pending())->toBeNull();
});

it('rolls back to a database backup taken right before migrating, not the one from staging', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    $database = new class extends RecordingDatabaseBackup
    {
        public int $taken = 0;

        public array $restoredContents = [];

        public function backup(string $file): bool
        {
            file_put_contents($file, 'dump-'.(++$this->taken));

            return true;
        }

        public function restore(string $file): void
        {
            parent::restore($file);
            $this->restoredContents[] = file_get_contents($file);
        }
    };

    recoveryUpdater($this, database: $database)->stage($zip, $sha, $sig, '0.2.0');
    // Changes made on the site between staging and finishing (a revoked role, an order) are in the second backup.
    $finisher = recoveryUpdater($this, fn () => throw new RuntimeException('migration broke'), $database);

    expect(fn () => $finisher->finish())->toThrow(RuntimeException::class, 'rolled_back: migration broke');
    expect($database->taken)->toBe(2)
        ->and($database->restoredContents)->toBe(['dump-2'])
        ->and(implode("\n", $finisher->log()))->toContain('database backup refreshed');
});

it('puts the old files back without touching the database when the second backup fails', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);
    $database = new class extends RecordingDatabaseBackup
    {
        public int $calls = 0;

        public function backup(string $file): bool
        {
            return ++$this->calls === 1 ? (bool) file_put_contents($file, 'dump') : false;
        }
    };

    recoveryUpdater($this, database: $database)->stage($zip, $sha, $sig, '0.2.0');
    $finisher = recoveryUpdater($this, database: $database);

    expect(fn () => $finisher->finish())->toThrow(RuntimeException::class, 'rolled_back: backup_failed');
    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and($this->migrated)->toBeFalse()
        ->and($database->restored)->toBe([])
        ->and($finisher->pending())->toBeNull();
});

it('stops before changing anything when the database backup fails', function () {
    [$zip, $sha, $sig] = recoveryRelease($this);

    expect(fn () => recoveryUpdater($this, database: new RecordingDatabaseBackup(false))->stage($zip, $sha, $sig, '0.2.0'))
        ->toThrow(RuntimeException::class, 'backup_failed');

    expect(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and(File::glob($this->work.'/backup-*'))->toBe([])
        ->and(is_file($this->work.'/'.Updater::STATE))->toBeFalse();
});

it('holds an update lock that nobody else can take until it is released', function () {
    $first = new UpdateLock($this->work.'/update.lock');
    $second = new UpdateLock($this->work.'/update.lock');

    expect($first->acquire())->toBeTrue()
        ->and($second->acquire())->toBeFalse()
        ->and($second->isHeld())->toBeTrue();

    $first->release();

    expect($second->isHeld())->toBeFalse()
        ->and($second->acquire())->toBeTrue();

    $second->release();
});

/** An UpdateLock on a filesystem without flock support (some network mounts). */
function noFlockLock(string $path): UpdateLock
{
    return new class($path) extends UpdateLock
    {
        protected function lockFile($handle, ?int &$wouldBlock): bool
        {
            $wouldBlock = 0;

            return false;
        }
    };
}

it('falls back to an atomic lock directory when flock is unsupported, so two updates cannot overlap', function () {
    $path = $this->work.'/update.lock';
    $first = noFlockLock($path);
    $second = noFlockLock($path);

    expect($first->acquire())->toBeTrue()
        ->and($second->acquire())->toBeFalse()
        ->and($second->isHeld())->toBeTrue()
        ->and(is_dir($path.'.d'))->toBeTrue();

    $first->release();

    expect(is_dir($path.'.d'))->toBeFalse()
        ->and($second->isHeld())->toBeFalse()
        ->and($second->acquire())->toBeTrue();

    $second->release();
});

it('takes over a fallback lock directory left behind by a crashed update after the stale timeout', function () {
    $path = $this->work.'/update.lock';
    File::ensureDirectoryExists($path.'.d');

    // Fresh: a live run may own it.
    expect(noFlockLock($path)->acquire())->toBeFalse();

    touch($path.'.d', time() - UpdateLock::STALE_SECONDS - 60);
    $lock = noFlockLock($path);

    expect($lock->acquire())->toBeTrue()
        ->and(noFlockLock($path)->acquire())->toBeFalse();

    $lock->release();
});

it('refuses to start or finish an update while another request holds the lock', function () {
    $lock = new UpdateLock($this->work.'/update.lock');
    $lock->acquire();

    expect(fn () => recoveryService($this)->run())->toThrow(RuntimeException::class, 'update_in_progress')
        ->and(fn () => recoveryService($this)->finish())->toThrow(RuntimeException::class, 'update_in_progress');

    $lock->release();
});

it('runs an update in two requests, keeping core maintenance on in between instead of artisan down', function () {
    fakeReleaseServer(recoveryRelease($this, '9.9.9'));
    $maintenance = app(MaintenanceMode::class);

    $history = recoveryService($this)->run();

    expect($history->status)->toBe(UpdateHistory::STARTED)
        ->and(File::get($this->root.'/app/Foo.php'))->toBe('new')
        ->and($maintenance->mode())->toBe('maintenance')
        ->and($maintenance->get('auto_reason'))->toBe('core-update')
        ->and(is_file(storage_path('framework/down')))->toBeFalse()
        ->and(recoveryService($this)->pendingUpdate())->toMatchArray(['version' => '9.9.9', 'phase' => Updater::PHASE_SWAPPED, 'running' => false]);

    $finished = recoveryService($this)->finish();

    expect($finished->id)->toBe($history->id)
        ->and($finished->status)->toBe(UpdateHistory::SUCCEEDED)
        ->and($maintenance->mode())->toBe('off')
        ->and(recoveryService($this)->pendingUpdate())->toBeNull()
        ->and(recoveryService($this)->finish())->toBeNull();
});

it('recovers an update whose request died, switching maintenance off and recording the rollback', function () {
    fakeReleaseServer(recoveryRelease($this, '9.9.9'));

    $history = recoveryService($this)->run();
    setPhase($this->work.'/'.Updater::STATE, Updater::PHASE_SWAPPING);

    $recovered = recoveryService($this)->finish();

    expect($recovered->id)->toBe($history->id)
        ->and($recovered->status)->toBe(UpdateHistory::ROLLED_BACK)
        ->and($recovered->log)->toContain('rolled_back: interrupted')
        ->and(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and(app(MaintenanceMode::class)->mode())->toBe('off');
});

it('shows a pending update on the updates screen and a banner elsewhere in the admin', function () {
    $service = recoveryService($this);
    app()->instance(UpdateService::class, $service);

    [$zip, $sha, $sig] = recoveryRelease($this);
    $service->updater($this->work)->stage($zip, $sha, $sig, '0.2.0');

    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/updates')->assertOk()->assertSee('wire:init="finishUpdate"', false);
    $this->actingAs($admin)->get('/admin')->assertOk()->assertSee(__('updates.pending_banner'));
});

it('never downloads a core release from a host outside the Qalam Market domain', function () {
    [$zip, $sha, $sig] = recoveryRelease($this, '9.9.9');
    Http::fake([
        '*/core/updates' => Http::response(['version' => '9.9.9', 'download_url' => 'https://evil.example/qalam.zip', 'sha256' => $sha, 'signature' => $sig]),
        'evil.example/*' => Http::response(File::get($zip)),
    ]);

    try {
        recoveryService($this)->run();
    } catch (Throwable) {
    }

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.example'));
    expect(is_file($this->root.'/app/Foo.php') ? File::get($this->root.'/app/Foo.php') : null)->not->toBe('new');
});
