<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\MaintenanceTools\SystemInfo;
use App\Models\User;
use App\Plugins\HookCatalog;
use App\Plugins\HookDebugToolbar;
use App\Plugins\HookProfiler;
use App\Plugins\HookRegistry;
use App\Plugins\Hooks;
use App\Plugins\HookScanner;
use App\Plugins\PluginError;
use Livewire\Livewire;

afterEach(function () {
    app(HookProfiler::class)->disable();
});

it('documents every hook core fires', function () {
    $missing = collect(app(HookScanner::class)->core())
        ->pluck('hook')
        ->unique()
        ->reject(fn (string $hook) => HookCatalog::find($hook) !== null)
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('has no catalog entries for hooks core no longer fires', function () {
    $fired = collect(app(HookScanner::class)->core())->pluck('hook')->unique();

    $stale = collect(array_keys(HookCatalog::HOOKS))
        ->reject(fn (string $key) => $fired->contains(fn (string $hook) => HookCatalog::find($hook)['key'] === $key))
        ->values()
        ->all();

    expect($stale)->toBe([]);
});

it('describes every catalog entry in both languages with a version and example', function () {
    foreach (HookCatalog::all() as $key => $entry) {
        expect($entry['en'])->not->toBe('', $key)
            ->and($entry['ar'])->not->toBe('', $key)
            ->and($entry['since'])->toMatch('/^\d+\.\d+\.\d+$/')
            ->and($entry['type'])->toBeIn(['action', 'filter']);

        if ($entry['type'] === 'filter') {
            expect($entry['value'])->not->toBeNull($key);
        }

        expect(HookCatalog::example($entry))->toStartWith('Hooks::'.$entry['type']);
    }
});

it('finds hooks fired with a computed name', function () {
    $found = app(HookScanner::class)->scanCode('<?php Hooks::applyFilters("api.response.".$type, $data, $model); Hooks::doAction(\'post.saved\', $post);');

    expect(collect($found)->pluck('hook')->all())->toBe(['api.response.*', 'post.saved']);
    expect(HookCatalog::find('api.response.post')['name'])->toBe('api.response.{resource}');
});

it('parses a plugin error into message, file and line', function () {
    expect(PluginError::parse('Boom in plugins/demo/src/Plugin.php:12'))->toBe(['message' => 'Boom', 'file' => 'plugins/demo/src/Plugin.php', 'line' => 12]);
    expect(PluginError::parse('Just a message'))->toBe(['message' => 'Just a message', 'file' => null, 'line' => null]);
    expect(PluginError::describe(new RuntimeException('Bad'), 'demo'))->toContain('Bad in tests/Feature/HookToolsTest.php:');
});

it('times hooks only while the profiler is on', function () {
    Hooks::filter('profiler.test', fn (string $value) => $value.'!');

    Hooks::applyFilters('profiler.test', 'a');
    expect(app(HookProfiler::class)->report()['hooks'])->toBe([]);

    app(HookProfiler::class)->enable();
    app(HookRegistry::class)->withOwner('demo-plugin', fn () => Hooks::action('profiler.done', fn () => null));
    Hooks::applyFilters('profiler.test', 'a');
    Hooks::applyFilters('profiler.test', 'b');
    Hooks::doAction('profiler.done');

    $hooks = collect(app(HookProfiler::class)->report()['hooks'])->keyBy('hook');

    expect($hooks['profiler.test']['calls'])->toBe(2)
        ->and($hooks['profiler.test']['type'])->toBe('filter')
        ->and($hooks['profiler.test']['owners'])->toHaveKey('core')
        ->and($hooks['profiler.done']['owners'])->toHaveKey('demo-plugin');
});

it('shows the hook toolbar on the site to administrators only', function () {
    app(HookProfiler::class)->enable();

    $this->get('/')->assertOk()->assertDontSee('qalam-hook-debug');

    $this->actingAs(User::factory()->create()->assignRole('editor'))->get('/')->assertDontSee('qalam-hook-debug');

    $this->actingAs(User::factory()->create()->assignRole('admin'))->get('/')->assertOk()->assertSee('qalam-hook-debug')->assertSee('theme.context');
});

it('renders nothing when the profiler is off', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));

    expect(HookDebugToolbar::render())->toBe('');
});

it('lets administrators turn hook debugging on from System info', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));

    Livewire::test(SystemInfo::class)->call('toggleHookDebug');

    expect(app(Settings::class)->get(HookProfiler::SETTING))->toBeTrue();
    expect(HookProfiler::wanted())->toBeTrue();
});

it('keeps hook debugging away from editors', function () {
    $this->actingAs(User::factory()->create()->assignRole('editor'));

    Livewire::test(SystemInfo::class)->assertForbidden();
});
