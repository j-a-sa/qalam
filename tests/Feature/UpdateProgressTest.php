<?php

use App\Core\Maintenance\MaintenanceMode;
use App\Core\Settings\Settings;
use App\Filament\Pages\Updates;
use App\Jobs\RunQalamUpdate;
use App\Models\User;
use App\Releases\ReleaseVerifier;
use App\Support\UpdateProgress;
use App\Updater\UpdateHistory;
use App\Updater\Updater;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\ReleaseKeys;

beforeEach(function () {
    $this->base = sys_get_temp_dir().'/qalam-progress-'.uniqid();
    $this->root = $this->base.'/site';
    $this->work = $this->base.'/work';

    foreach (['app/Foo.php' => 'old', '.env' => 'SECRET=1'] as $path => $contents) {
        File::ensureDirectoryExists(dirname($this->root.'/'.$path));
        File::put($this->root.'/'.$path, $contents);
    }

    File::put($this->root.'/.qalam-manifest.json', json_encode(['version' => '0.1.0', 'files' => ['app/Foo.php' => 'x']]));
    File::ensureDirectoryExists($this->work);
    $this->verifier = new ReleaseVerifier(ReleaseKeys::publicKey());
    UpdateProgress::clear();
});

afterEach(function () {
    File::deleteDirectory($this->base);
    UpdateProgress::clear();
});

function progressRelease(object $test): void
{
    $zipPath = $test->base.'/release.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString('qalam/app/Foo.php', 'new');
    $zip->addFromString('qalam/.qalam-manifest.json', json_encode(['version' => '9.9.9', 'files' => ['app/Foo.php' => 'x']]));
    $zip->close();
    $sha = hash_file('sha256', $zipPath);
    $sig = ReleaseKeys::sign($sha);

    Http::fake([
        '*/core/updates' => Http::response(['version' => '9.9.9', 'download_url' => 'https://downloads.qalamcms.com/qalam.zip', 'sha256' => $sha, 'signature' => $sig]),
        'downloads.qalamcms.com/*' => Http::response(File::get($zipPath)),
    ]);
}

function progressService(object $test, ?Closure $migrate = null): UpdateService
{
    return new class(app(Settings::class), $test->verifier, $test->root, $test->work, $migrate) extends UpdateService
    {
        public function __construct($settings, private readonly ReleaseVerifier $releaseVerifier, private readonly string $siteRoot, string $work, private readonly ?Closure $migrateWith = null)
        {
            parent::__construct($settings, $releaseVerifier, $siteRoot, $work);
        }

        public function updater(string $workDir): Updater
        {
            return new Updater($this->siteRoot, $workDir, $this->releaseVerifier, $this->migrateWith ?? function () {});
        }

        protected function afterUpdate(): void {}
    };
}

it('reports every step of a successful update and keeps the admin open in between', function () {
    progressRelease($this);
    UpdateProgress::start('0.1.0', '9.9.9');
    $maintenance = app(MaintenanceMode::class);

    $history = progressService($this)->run();
    $staged = UpdateProgress::get();

    expect($history->status)->toBe(UpdateHistory::STARTED)
        ->and($staged)->toMatchArray(['status' => UpdateProgress::RUNNING, 'stage' => 'staged', 'step' => 'extract'])
        ->and($staged['percent'])->toBeGreaterThan(0)->toBeLessThan(100)
        ->and($maintenance->mode())->toBe('maintenance')
        ->and(is_file(storage_path('framework/down')))->toBeFalse();

    $finished = progressService($this)->finish();

    expect($finished->status)->toBe(UpdateHistory::SUCCEEDED)
        ->and(UpdateProgress::get())->toMatchArray(['status' => UpdateProgress::SUCCESS, 'percent' => 100, 'step' => 'finish'])
        ->and(File::get($this->root.'/app/Foo.php'))->toBe('new')
        ->and($maintenance->mode())->toBe('off');
});

it('rolls back when the migration fails, leaves maintenance off and shows a friendly error only', function () {
    progressRelease($this);
    UpdateProgress::start('0.1.0', '9.9.9');

    progressService($this)->run();
    $failed = progressService($this, function () {
        throw new RuntimeException('SQLSTATE[42S01]: secret table details');
    })->finish();
    $state = UpdateProgress::get();

    expect($failed->status)->toBe(UpdateHistory::ROLLED_BACK)
        ->and($state)->toMatchArray(['status' => UpdateProgress::FAILED, 'step' => 'migrate'])
        ->and($state['error'])->toBe(__('updates.progress.rolled_back', ['reason' => __('updates.progress.failed')]))
        ->and($state['error'])->not->toContain('SQLSTATE')
        ->and(File::get($this->root.'/app/Foo.php'))->toBe('old')
        ->and(app(MaintenanceMode::class)->mode())->toBe('off');
});

it('serves the progress to administrators only, without caching, and finishes a staged update on request', function () {
    progressRelease($this);
    $this->app->instance(UpdateService::class, progressService($this));
    UpdateProgress::start('0.1.0', '9.9.9');
    app(UpdateService::class)->run();

    $this->actingAs(User::factory()->role('editor')->create())->getJson('/admin/update-progress')->assertForbidden();
    $this->actingAs(User::factory()->role('admin')->create());

    $this->getJson('/admin/update-progress')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('state.stage', 'staged')
        ->assertJsonPath('steps.migrate', __('updates.steps.migrate'));

    $this->postJson('/admin/update-progress/continue')->assertOk()->assertJsonPath('state.status', UpdateProgress::SUCCESS);
    $this->postJson('/admin/update-progress/dismiss')->assertOk()->assertJsonPath('state.status', UpdateProgress::IDLE);
});

it('treats a run older than 30 minutes as stale', function () {
    UpdateProgress::start('0.1.0', '9.9.9');
    $this->travel(31)->minutes();
    $this->actingAs(User::factory()->role('admin')->create());

    expect(UpdateProgress::isRunning())->toBeFalse();
    $this->getJson('/admin/update-progress')->assertJsonPath('state.status', UpdateProgress::FAILED)->assertJsonPath('state.error', __('updates.progress.stale'));
});

it('starts the update in the background from the confirmation and refuses a second one', function () {
    Bus::fake();
    app(Settings::class)->set('updates.available', ['version' => '9.9.9']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(Updates::class)
        ->callAction('updateNow')
        ->assertDispatched('qalam-update-started');

    Bus::assertDispatchedAfterResponse(RunQalamUpdate::class);
    expect(UpdateProgress::get())->toMatchArray(['status' => UpdateProgress::RUNNING, 'from' => config('qalam.version'), 'to' => '9.9.9']);

    Livewire::test(Updates::class)->assertActionDisabled('updateNow');
    Bus::assertDispatchedAfterResponseTimes(RunQalamUpdate::class, 1);

    $this->get('/admin')->assertSee('qalamUpdate(', false);
});
