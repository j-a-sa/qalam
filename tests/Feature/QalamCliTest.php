<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

function qalamCli(string $command, array $arguments = []): array
{
    $code = Artisan::call($command, $arguments + ['--json' => true, '--lang' => 'en', '--no-interaction' => true]);

    return [$code, json_decode(Artisan::output(), true)];
}

afterEach(function () {
    foreach (['cli-scaffold', 'cli-bad'] as $slug) {
        File::deleteDirectory(base_path('plugins/'.$slug));
    }

    foreach (['cli-child', 'cli-copy'] as $slug) {
        File::deleteDirectory(base_path('themes/'.$slug));
        File::deleteDirectory(public_path('themes/'.$slug));
    }
});

it('adds --json and --lang to every qalam command', function () {
    $commands = array_filter(Artisan::all(), fn ($command, string $name) => str_starts_with($name, 'qalam:'), ARRAY_FILTER_USE_BOTH);

    foreach (['qalam:plugin:list', 'qalam:doctor', 'qalam:hooks:list', 'qalam:make:plugin', 'qalam:user:create', 'qalam:update:check'] as $name) {
        expect($commands)->toHaveKey($name);
        expect($commands[$name]->getDefinition()->hasOption('json'))->toBeTrue();
        expect($commands[$name]->getDefinition()->hasOption('lang'))->toBeTrue();
    }
});

it('lists, activates and deactivates plugins', function () {
    [$code, $result] = qalamCli('qalam:plugin:list');

    expect($code)->toBe(0)->and($result['ok'])->toBeTrue();
    expect(collect($result['data'])->pluck('slug'))->toContain('hello-qalam');

    [$code, $result] = qalamCli('qalam:plugin:activate', ['slug' => 'hello-qalam']);
    expect($code)->toBe(0)->and($result['message'])->toContain('hello-qalam');
    expect(app(PluginManager::class)->status('hello-qalam'))->toBe(PluginRecord::ACTIVE);

    [$code] = qalamCli('qalam:plugin:deactivate', ['slug' => 'hello-qalam']);
    expect($code)->toBe(0);
    expect(app(PluginManager::class)->status('hello-qalam'))->not->toBe(PluginRecord::ACTIVE);
});

it('fails with a message for an unknown plugin', function () {
    [$code, $result] = qalamCli('qalam:plugin:activate', ['slug' => 'no-such-plugin']);

    expect($code)->toBe(1)->and($result['ok'])->toBeFalse()->and($result['message'])->toContain('no-such-plugin');
});

it('answers in Arabic', function () {
    Artisan::call('qalam:plugin:activate', ['slug' => 'no-such-plugin', '--json' => true, '--lang' => 'ar']);

    expect(json_decode(Artisan::output(), true)['message'])->toContain('لا توجد إضافة');
});

it('lists and activates themes', function () {
    [$code, $result] = qalamCli('qalam:theme:list');

    expect($code)->toBe(0);
    expect(collect($result['data'])->pluck('slug'))->toContain('qalam-default');

    [$code] = qalamCli('qalam:theme:activate', ['slug' => 'qalam-default']);
    expect($code)->toBe(0);
    expect(app(ThemeManager::class)->active()->slug)->toBe('qalam-default');
});

it('creates users, changes roles and protects the last admin', function () {
    [$code, $result] = qalamCli('qalam:user:create', ['email' => 'writer@example.test', '--role' => 'author']);

    expect($code)->toBe(0)->and($result['data'])->toHaveKey('password');
    $user = User::query()->where('email', 'writer@example.test')->firstOrFail();
    expect($user->hasRole('author'))->toBeTrue();

    [$code] = qalamCli('qalam:user:role', ['email' => 'writer@example.test', 'role' => 'admin']);
    expect($code)->toBe(0)->and($user->fresh()->hasRole('admin'))->toBeTrue();

    [$code, $result] = qalamCli('qalam:user:role', ['email' => 'writer@example.test', 'role' => 'editor']);
    expect($code)->toBe(1)->and($result['message'])->toContain('last administrator');

    [$code] = qalamCli('qalam:user:create', ['email' => 'writer@example.test']);
    expect($code)->toBe(1);
});

it('turns off two-factor sign-in', function () {
    $user = User::factory()->create(['app_authentication_secret' => 'SECRETSECRETSECR']);

    [$code] = qalamCli('qalam:user:reset-2fa', ['email' => $user->email, '--force' => true]);

    expect($code)->toBe(0)->and($user->fresh()->app_authentication_secret)->toBeNull();
});

it('lists core hooks with their catalog data', function () {
    [$code, $result] = qalamCli('qalam:hooks:list', ['--source' => 'core']);

    $content = collect($result['data'])->firstWhere('name', 'post.content');

    expect($code)->toBe(0)
        ->and($content['since'])->toBe('1.0.0')
        ->and($content['args'])->toBe(['Post $post'])
        ->and($content['sources'])->toBe(['core']);
    expect(collect($result['data'])->pluck('name'))->toContain('api.response.{resource}');
});

it('scaffolds a plugin that activates and works', function () {
    [$code, $result] = qalamCli('qalam:make:plugin', ['slug' => 'cli-scaffold', '--name' => 'CLI Scaffold']);

    expect($code)->toBe(0)->and($result['data']['files'])->toContain('plugin.json', 'settings.json', 'routes.php', 'src/Plugin.php', 'tests/CliScaffoldTest.php');
    expect(File::glob(base_path('plugins/cli-scaffold/database/migrations/*_create_cli_scaffold_visits_table.php')))->toHaveCount(1);

    $plugins = app(PluginManager::class);
    $plugins->refresh();
    expect($plugins->activate('cli-scaffold'))->toBe([]);

    app(\App\Core\Settings\Settings::class)->set('plugin.cli-scaffold', ['notice' => 'Hello']);
    expect(Hooks::applyFilters('post.content', '<p>Body</p>', Post::factory()->create()))->toContain('cli-scaffold-notice');

    $plugins->uninstall('cli-scaffold');
});

it('refuses bad plugin slugs and existing folders', function () {
    expect(qalamCli('qalam:make:plugin', ['slug' => 'Bad Slug'])[0])->toBe(1);
    expect(qalamCli('qalam:make:plugin', ['slug' => 'hello-qalam'])[0])->toBe(1);
});

it('scaffolds child and standalone themes', function () {
    [$code] = qalamCli('qalam:make:theme', ['slug' => 'cli-child', '--child-of' => 'qalam-default']);

    expect($code)->toBe(0);
    $child = app(ThemeManager::class)->find('cli-child');
    expect($child)->not->toBeNull()->and($child->parent?->slug)->toBe('qalam-default');
    expect(File::get(base_path('themes/cli-child/templates/single.twig')))->toContain('@parent/single.twig');

    [$code] = qalamCli('qalam:make:theme', ['slug' => 'cli-copy']);
    expect($code)->toBe(0)->and(app(ThemeManager::class)->find('cli-copy')?->hasIndexTemplate())->toBeTrue();
});

it('reports a failed plugin with its file and line', function () {
    expect(app(PluginManager::class)->activate('hello-qalam'))->toBe([]);
    PluginRecord::query()->where('slug', 'hello-qalam')->update([
        'status' => PluginRecord::FAILED,
        'last_error' => 'Call to undefined function nope() in plugins/hello-qalam/src/Plugin.php:42',
        'failed_at' => now(),
    ]);
    app(PluginManager::class)->forgetRecords();

    [$code, $result] = qalamCli('qalam:doctor');

    $check = collect($result['data']['checks'])->firstWhere('key', 'plugin:hello-qalam');

    expect($code)->toBe(1)
        ->and($check['status'])->toBe('danger')
        ->and($check['detail'])->toContain('plugins/hello-qalam/src/Plugin.php', 'line 42')
        ->and(collect($result['data']['checks'])->firstWhere('key', 'database')['status'])->toBe('ok');
});

it('keeps the generated references up to date', function () {
    [$code, $result] = qalamCli('qalam:docs:build', ['--check' => true]);

    expect($result['data']['stale'] ?? null)->toBe([])->and($code)->toBe(0);
});
