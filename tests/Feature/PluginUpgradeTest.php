<?php

use App\Plugins\HookRegistry;
use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Plugins\SafeMode;
use App\Plugins\VersionConstraint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();
    config(['qalam.plugin_upgrade_wait' => 0]);
    $this->plugins = app(PluginManager::class);
});

afterEach(function () {
    @unlink(app(PluginManager::class)->pendingUpgradesPath());
    @unlink(app(PluginManager::class)->pendingUpgradesPath().'.lock');
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
});

/** What the next request sees: a fresh manager in a fresh process. */
function nextRequestPlugins(): PluginManager
{
    return new PluginManager(app(SafeMode::class), app(HookRegistry::class));
}

/** Replaces a fixture plugin's files with "version 2": a new version number and a new migration. */
function upgradeFixture(string $slug, string $table, array $manifest = []): void
{
    $dir = base_path('plugins/'.$slug);
    $json = json_decode(File::get($dir.'/plugin.json'), true);
    File::put($dir.'/plugin.json', json_encode(array_merge($json, ['version' => '2.0.0'], $manifest)));
    File::ensureDirectoryExists($dir.'/database/migrations');
    File::put($dir.'/database/migrations/2026_01_01_000000_create_'.$table.'.php', <<<PHP
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('{$table}', fn (Blueprint \$t) => \$t->id()); }
    public function down(): void { Schema::dropIfExists('{$table}'); }
};
PHP);
}

it('defers re-activating an upgraded plugin to the next request', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    expect($this->plugins->activate($slug))->toBe([]);

    upgradeFixture($slug, 'upgrade_items');
    $this->plugins->deferUpgrade($slug);

    // Nothing of the new version ran in the request that copied the files.
    expect(Schema::hasTable('upgrade_items'))->toBeFalse()
        ->and($this->plugins->pendingUpgrades())->toHaveKey($slug)
        ->and(PluginRecord::query()->where('slug', $slug)->value('version'))->toBe('1.0.0');

    nextRequestPlugins()->bootActive();

    $record = PluginRecord::query()->where('slug', $slug)->first();

    expect(Schema::hasTable('upgrade_items'))->toBeTrue()
        ->and($record->status)->toBe(PluginRecord::ACTIVE)
        ->and($record->version)->toBe('2.0.0')
        ->and(nextRequestPlugins()->pendingUpgrades())->toBe([]);
});

it('keeps an upgraded plugin active with its error when the new version no longer meets the requirements', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($slug);

    upgradeFixture($slug, 'upgrade_reqs', ['requires' => ['qalam' => '>=99.0.0']]);
    $this->plugins->deferUpgrade($slug);
    $next = nextRequestPlugins();
    $next->bootActive();

    $record = PluginRecord::query()->where('slug', $slug)->first();

    // Not silently dropped (that would remove its hooks, e.g. a content gate): still active and booted,
    // with the error recorded for the admin banner. Its new migrations did not run.
    expect($record->status)->toBe(PluginRecord::ACTIVE)
        ->and($record->last_error)->toContain('99.0.0')
        ->and($next->isBooted($slug))->toBeTrue()
        ->and(collect($next->degraded())->pluck('slug')->all())->toContain($slug)
        ->and(Schema::hasTable('upgrade_reqs'))->toBeFalse();
});

it('keeps booting an upgraded plugin whose re-activation throws, and shows the error to admins', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($slug);

    upgradeFixture($slug, 'upgrade_broken');
    // The new version's migration fails half-way through re-activation.
    File::put(base_path('plugins/'.$slug.'/database/migrations/2026_01_01_000000_create_upgrade_broken.php'), <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
return new class extends Migration {
    public function up(): void { throw new RuntimeException('migration exploded'); }
    public function down(): void {}
};
PHP);
    $this->plugins->deferUpgrade($slug);

    $next = nextRequestPlugins();
    $next->bootActive();

    $record = PluginRecord::query()->where('slug', $slug)->first();

    expect($record->status)->toBe(PluginRecord::ACTIVE)
        ->and($record->last_error)->toContain('migration exploded')
        ->and($next->isBooted($slug))->toBeTrue()
        ->and($next->pendingUpgrades())->toBe([])
        ->and(view('admin.plugin-failures', ['failed' => [], 'degraded' => $next->degraded()])->render())
        ->toContain('migration exploded');
});

it('refuses to replace an installed plugin with a version whose requirements are not met', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($slug);

    $dir = base_path('plugins/'.$slug);
    $json = json_decode(File::get($dir.'/plugin.json'), true);
    $zip = PluginFixture::zip('', $slug, [
        $slug.'/plugin.json' => json_encode(array_merge($json, ['version' => '2.0.0', 'requires' => ['qalam' => '>=99.0.0']])),
        $slug.'/src/Plugin.php' => File::get($dir.'/src/Plugin.php'),
    ]);

    expect(fn () => app(\App\Plugins\PackageInstaller::class)->install($zip, 'plugin'))
        ->toThrow(RuntimeException::class, '99.0.0');

    // The installed files are untouched and nothing was queued.
    expect(json_decode(File::get($dir.'/plugin.json'), true)['version'])->toBe('1.0.0')
        ->and($this->plugins->pendingUpgrades())->toBe([]);

    @unlink($zip);
});

it('updates a switched-off plugin whose required plugin is off too, but not an active one', function () {
    $base = PluginFixture::make();
    $slug = PluginFixture::make('', ['requires' => ['plugins' => [$base]]]);
    $this->plugins->refresh();
    $dir = base_path('plugins/'.$slug);
    $json = json_decode(File::get($dir.'/plugin.json'), true);
    $newVersion = fn (string $version) => PluginFixture::zip('', $slug, [
        $slug.'/plugin.json' => json_encode(array_merge($json, ['version' => $version])),
        $slug.'/src/Plugin.php' => File::get($dir.'/src/Plugin.php'),
    ]);

    $zip = $newVersion('2.0.0');
    app(\App\Plugins\PackageInstaller::class)->install($zip, 'plugin');
    @unlink($zip);
    $this->plugins->refresh();
    expect(json_decode(File::get($dir.'/plugin.json'), true)['version'])->toBe('2.0.0')
        ->and($this->plugins->activate($slug))->not->toBe([]);

    expect($this->plugins->activate($base))->toBe([])
        ->and($this->plugins->activate($slug))->toBe([]);

    PluginRecord::query()->where('slug', $base)->update(['status' => PluginRecord::INACTIVE]);
    $this->plugins->refresh();
    $zip = $newVersion('3.0.0');
    expect(fn () => app(\App\Plugins\PackageInstaller::class)->install($zip, 'plugin'))->toThrow(RuntimeException::class);
    @unlink($zip);
});

it('does not lose a slug when two upgrades are deferred', function () {
    $a = PluginFixture::make();
    $b = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($a);
    $this->plugins->activate($b);

    $this->plugins->deferUpgrade($a);
    nextRequestPlugins()->deferUpgrade($b);

    expect(array_keys(nextRequestPlugins()->pendingUpgrades()))->toEqualCanonicalizing([$a, $b]);
});

it('does not queue anything for an inactive plugin', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();

    $this->plugins->deferUpgrade($slug);

    expect($this->plugins->pendingUpgrades())->toBe([]);
});

it('leaves an upgraded plugin unbooted while another request finishes the upgrade', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($slug);
    upgradeFixture($slug, 'upgrade_locked');
    $this->plugins->deferUpgrade($slug);

    $lock = Cache::lock('qalam.plugin-upgrades', 300);
    $lock->get();

    $loser = nextRequestPlugins();
    $loser->bootActive();

    expect(Schema::hasTable('upgrade_locked'))->toBeFalse()
        ->and($loser->isBooted($slug))->toBeFalse()
        ->and($loser->upgradesInProgress())->toBe([$slug])
        ->and(nextRequestPlugins()->pendingUpgrades())->toHaveKey($slug);

    $lock->release();
});

it('answers 503 instead of rendering without a plugin another request is still upgrading', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($slug);
    upgradeFixture($slug, 'upgrade_guarded');
    $this->plugins->deferUpgrade($slug);

    $lock = Cache::lock('qalam.plugin-upgrades', 300);
    $lock->get();

    $loser = nextRequestPlugins();
    $loser->bootActive();
    app()->instance(PluginManager::class, $loser);

    try {
        $response = $this->get('/');

        $response->assertStatus(503)
            ->assertHeader('Retry-After', (string) \App\Http\Middleware\PluginUpgradeGuard::RETRY_AFTER);
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        $this->get('/up')->assertOk();
    } finally {
        $lock->release();
        app()->instance(PluginManager::class, $this->plugins);
    }
});

it('boots an upgraded plugin normally when the lock winner finished while this request waited', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($slug);
    upgradeFixture($slug, 'upgrade_waited');
    $this->plugins->deferUpgrade($slug);

    $loser = nextRequestPlugins();
    $seenAtBoot = $loser->pendingUpgrades();

    // Meanwhile the winner migrated and re-activated the new version and cleared the queue.
    nextRequestPlugins()->finishPendingUpgrades();
    expect(Schema::hasTable('upgrade_waited'))->toBeTrue();

    $loser->finishPendingUpgrades($seenAtBoot);

    expect($loser->isBooted($slug))->toBeTrue()
        ->and($loser->upgradesInProgress())->toBe([]);
});

it('reads plugin records without checking the schema on every request', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    nextRequestPlugins()->records();

    expect(collect($queries)->filter(fn ($sql) => str_contains($sql, 'sqlite_master') || str_contains(strtolower($sql), 'information_schema')))->toBeEmpty()
        ->and(collect($queries)->filter(fn ($sql) => str_contains($sql, '"plugins"')))->toHaveCount(1);
});

it('implements tilde, caret and alternative version constraints', function (string $version, string $constraint, bool $expected) {
    expect(VersionConstraint::satisfies($version, $constraint))->toBe($expected);
})->with([
    ['1.2.0', '~1.2', true],
    ['1.9.9', '~1.2', true],
    ['2.0.0', '~1.2', false],
    ['1.1.9', '~1.2', false],
    ['1.2.3', '~1.2.3', true],
    ['1.2.9', '~1.2.3', true],
    ['1.3.0', '~1.2.3', false],
    ['1.9.0', '~1', true],
    ['2.0.0', '~1', false],
    ['0.2.5', '~0.2', true],
    ['1.0.0', '~0.2', false],
    ['1.4.0', '^1.2', true],
    ['2.0.0', '^1.2', false],
    ['0.2.10', '>=0.2.0', true],
    ['8.3.1', '8.3', true],
    ['8.2.0', '8.3', false],
    ['1.5.0', '>=1.0 <2.0', true],
    ['2.1.0', '>=1.0, <2.0', false],
    ['3.1.0', '^1.0 || ^3.0', true],
    ['2.1.0', '^1.0 || ^3.0', false],
    ['1.0.0', '*', true],
    ['1.0.0', '', true],
    ['1.0.0', '!=1.0.0', false],
    ['1.0.0', 'banana', false],
    ['1.2.0', '>= 1.2.0', true],
    ['1.1.0', '>= 1.2.0', false],
    ['1.5.0', '>= 1.0, < 2.0', true],
    ['0.4.9', '^0.4', true],
    ['0.5.0', '^0.4', false],
    ['0.0.3', '^0.0.3', true],
    ['0.0.4', '^0.0.3', false],
    ['0.5.0-beta', '>=0.5.0', true],
    ['8.3.1-dev', '>=8.3', true],
]);

it('compares pre-releases exactly when the constraint names one', function (string $version, string $constraint, bool $expected) {
    expect(VersionConstraint::satisfies($version, $constraint))->toBe($expected);
})->with([
    ['1.0.0-rc.4', '>=1.0.0', true],
    ['1.0.0-rc.3', '^1.0', true],
    ['1.0.0-rc.4', '>=1.0.0-rc.4', true],
    ['1.0.0-rc.3', '>=1.0.0-rc.4', false],
    ['1.0.0-rc.10', '>=1.0.0-rc.4', true],
    ['1.0.0', '>=1.0.0-rc.4', true],
    ['1.0.1', '>=1.0.0-rc.4', true],
    ['1.0.0-rc.3', '>=1.0.0-rc.4 <2.0', false],
]);
