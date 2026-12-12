<?php

use App\Plugins\HookRegistry;
use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Plugins\SafeMode;
use App\Updater\Updater;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();
    config(['qalam.plugin_upgrade_wait' => 0]);
    $this->plugins = app(PluginManager::class);
    $this->state = app(UpdateService::class)->workDir().'/'.Updater::STATE;
    $this->hadState = is_file($this->state);
});

afterEach(function () {
    if (! $this->hadState) {
        @unlink($this->state);
    }

    @unlink(app(PluginManager::class)->pendingUpgradesPath());
    @unlink(app(PluginManager::class)->pendingUpgradesPath().'.lock');
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
});

function freshPlugins(): PluginManager
{
    return new PluginManager(app(SafeMode::class), app(HookRegistry::class));
}

function newModuleVersion(string $slug, string $table, string $needs): void
{
    $dir = base_path('plugins/'.$slug);
    $json = json_decode(File::get($dir.'/plugin.json'), true);
    File::put($dir.'/plugin.json', json_encode(array_merge($json, ['version' => '2.0.0', 'requires' => ['qalam' => $needs]])));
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
    app(PluginManager::class)->refresh();
}

it('waits for a Qalam update to finish before re-activating a built-in module that needs the new version', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    expect($this->plugins->activate($slug))->toBe([]);
    config(['qalam.core_modules' => [$slug], 'qalam.version' => '0.6.11']);

    newModuleVersion($slug, 'module_waits', '>=0.7.0');
    File::ensureDirectoryExists(dirname($this->state));
    File::put($this->state, '{}');

    freshPlugins()->bootActive();

    $record = PluginRecord::query()->where('slug', $slug)->first();

    expect($record->version)->toBe('1.0.0')
        ->and($record->last_error)->toBeNull()
        ->and(Schema::hasTable('module_waits'))->toBeFalse();

    unlink($this->state);
    config(['qalam.version' => '0.7.0']);

    $next = freshPlugins();
    $next->bootActive();

    $record = PluginRecord::query()->where('slug', $slug)->first();

    expect($record->version)->toBe('2.0.0')
        ->and($record->status)->toBe(PluginRecord::ACTIVE)
        ->and($record->last_error)->toBeNull()
        ->and($next->degraded())->toBe([])
        ->and(Schema::hasTable('module_waits'))->toBeTrue();
});

it('tries a plugin again after a Qalam update when its last re-activation was refused', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    expect($this->plugins->activate($slug))->toBe([]);
    config(['qalam.core_modules' => [$slug], 'qalam.version' => '0.6.11']);

    newModuleVersion($slug, 'module_retried', '>=0.7.0');
    freshPlugins()->bootActive();

    $record = PluginRecord::query()->where('slug', $slug)->first();

    expect($record->status)->toBe(PluginRecord::ACTIVE)
        ->and($record->last_error)->toContain('0.7.0')
        ->and(Schema::hasTable('module_retried'))->toBeFalse();

    config(['qalam.version' => '0.7.0']);
    freshPlugins()->bootActive();

    expect(PluginRecord::query()->where('slug', $slug)->value('last_error'))->toContain('0.7.0');

    freshPlugins()->retryDegraded();
    $next = freshPlugins();
    $next->bootActive();

    $record = PluginRecord::query()->where('slug', $slug)->first();

    expect($record->status)->toBe(PluginRecord::ACTIVE)
        ->and($record->last_error)->toBeNull()
        ->and($record->version)->toBe('2.0.0')
        ->and($next->degraded())->toBe([])
        ->and($next->pendingUpgrades())->toBe([])
        ->and(Schema::hasTable('module_retried'))->toBeTrue();
});

it('queues nothing when no plugin is waiting for another try', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    expect($this->plugins->activate($slug))->toBe([]);

    freshPlugins()->retryDegraded();

    expect(freshPlugins()->pendingUpgrades())->toBe([]);
});
