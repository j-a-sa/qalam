<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\Plugins\PluginSettings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PackageInstaller;
use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Plugins\SafeMode;
use App\Themes\ThemeManager;
use HelloQalam\Blocks\CalloutBlock;
use HelloQalam\Greeting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();
    $this->plugins = app(PluginManager::class);
});

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
    File::deleteDirectory(base_path('themes/zip-theme'));
});

it('discovers the Hello Qalam example plugin', function () {
    $manifest = $this->plugins->manifest('hello-qalam');

    expect($manifest)->not->toBeNull()
        ->and($manifest->name('ar'))->toBe('مرحباً قلم')
        ->and($manifest->name('en'))->toBe('Hello Qalam')
        ->and($this->plugins->status('hello-qalam'))->toBe(PluginRecord::INSTALLED);
});

it('activates Hello Qalam with its migration, route, hooks, block, partial and schedule', function () {
    expect($this->plugins->activate('hello-qalam'))->toBe([])
        ->and($this->plugins->isActive('hello-qalam'))->toBeTrue()
        ->and(Schema::hasTable('hello_qalam_greetings'))->toBeTrue()
        ->and(Greeting::query()->count())->toBe(1);

    $this->getJson('/hello-qalam')->assertOk()->assertJson(['greeting' => 'أهلاً بك في موقعنا 👋']);

    Post::factory()->published()->create(['title' => 'مقالة جديدة']);
    expect(Greeting::query()->where('title', 'مقالة جديدة')->exists())->toBeTrue();

    $this->get('/')
        ->assertOk()
        ->assertSee('<meta name="generator" content="Qalam + Hello Qalam">', false)
        ->assertSee('hello-qalam-banner', false)
        ->assertSee('أهلاً بك في موقعنا 👋');

    $this->get('/sitemap.xml')->assertSee(url('/hello-qalam'));

    expect($this->plugins->editorBlocks())->toContain(CalloutBlock::class)
        ->and(collect(app(Schedule::class)->events())->pluck('description')->filter()->all())->toContain('hello-qalam:prune');
});

it('reads plugin settings with defaults and applies them through hooks', function () {
    $this->plugins->activate('hello-qalam');
    app(Settings::class)->set('plugin.hello-qalam', ['signature' => 'فريق التحرير', 'show_banner' => true]);

    $post = Post::factory()->published()->create();

    $this->get('/blog/'.rawurlencode($post->slug))->assertSee('<p class="hello-qalam-signature">فريق التحرير</p>', false);
    expect($this->plugins->instance('hello-qalam')->setting('keep_days'))->toBe('30');
});

it('deactivates a plugin and removes its hooks', function () {
    $this->plugins->activate('hello-qalam');
    $this->plugins->deactivate('hello-qalam');

    expect($this->plugins->status('hello-qalam'))->toBe(PluginRecord::INACTIVE);

    $this->get('/')->assertOk()->assertDontSee('Hello Qalam">', false)->assertDontSee('hello-qalam-banner', false);
});

it('clears Filament\'s cached admin pages when a plugin is turned on or off', function () {
    $panel = Filament\Facades\Filament::getPanel('admin');
    $cache = $panel->getComponentCachePath();
    $root = app()->bootstrapPath('cache/filament');
    $existed = is_dir($root);
    File::ensureDirectoryExists(dirname($cache));

    try {
        File::put($cache, '<?php return [];');
        $this->plugins->activate('hello-qalam');
        expect(File::exists($cache))->toBeFalse();

        File::put($cache, '<?php return [];');
        $this->plugins->deactivate('hello-qalam');
        expect(File::exists($cache))->toBeFalse();
    } finally {
        File::delete($cache);

        if (! $existed) {
            File::deleteDirectory($root);
        }
    }
});

it('uninstalls a plugin, rolling back its tables and settings', function () {
    $slug = PluginFixture::make('', [], [
        'database/migrations/2026_01_01_000000_create_fixture_items.php' => <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('fixture_items', fn (Blueprint $t) => $t->id()); }
    public function down(): void { Schema::dropIfExists('fixture_items'); }
};
PHP,
    ]);

    $this->plugins->refresh();
    $this->plugins->activate($slug);
    app(Settings::class)->set('plugin.'.$slug, ['x' => 1]);

    expect(Schema::hasTable('fixture_items'))->toBeTrue();

    $this->plugins->uninstall($slug);

    expect(Schema::hasTable('fixture_items'))->toBeFalse()
        ->and(is_dir(base_path('plugins/'.$slug)))->toBeFalse()
        ->and(PluginRecord::query()->where('slug', $slug)->exists())->toBeFalse()
        ->and(app(Settings::class)->get('plugin.'.$slug))->toBeNull();
});

it('refuses activation when requirements are not met', function () {
    $slug = PluginFixture::make('', ['requires' => ['qalam' => '>=99.0.0', 'plugins' => ['missing-plugin']]]);
    $this->plugins->refresh();

    $errors = $this->plugins->activate($slug);

    expect($errors)->toHaveCount(2)
        ->and($this->plugins->isActive($slug))->toBeFalse();
});

it('disables a plugin that crashes during boot and keeps the site running', function () {
    $slug = PluginFixture::make('public function boot(): void { throw new \RuntimeException("boot exploded"); }');
    $this->plugins->refresh();

    $this->plugins->activate($slug);
    $this->plugins->forgetRecords();

    expect($this->plugins->status($slug))->toBe(PluginRecord::FAILED)
        ->and($this->plugins->records()[$slug]->last_error)->toContain('boot exploded');

    $this->get('/')->assertOk();

    $this->actingAs(User::factory()->role('admin')->create())
        ->get('/admin')
        ->assertOk()
        ->assertSee(__('plugins.failed_notice'));
});

it('keeps a plugin whose hook keeps throwing active, and shows the error to admins', function () {
    config(['qalam.hook_failure_threshold' => 3]);
    $slug = PluginFixture::make('public function register(): void { Hooks::filter("post.content", fn () => throw new \RuntimeException("filter exploded")); }');
    $this->plugins->refresh();
    $this->plugins->activate($slug);

    $post = Post::factory()->published()->create();
    $safe = app(SafeMode::class);

    $safe->strike($slug, new RuntimeException('once'));
    $safe->strike($slug, new RuntimeException('twice'));
    expect($safe->pending())->toBe([]);

    $this->get('/blog/'.rawurlencode($post->slug))->assertOk()->assertSee('مرحباً بالعالم');

    $this->plugins->absorbFailures();
    $this->plugins->forgetRecords();

    expect($this->plugins->status($slug))->toBe(PluginRecord::ACTIVE)
        ->and(collect($this->plugins->degraded())->pluck('slug')->all())->toContain($slug)
        ->and(collect($this->plugins->degraded())->firstWhere('slug', $slug)->last_error)->toContain('filter exploded');
    $safe->clearHookErrors();
});

it('marks plugins that caused a fatal error on the previous request', function () {
    $slug = PluginFixture::make();
    $this->plugins->refresh();
    $this->plugins->activate($slug);

    File::put(app(SafeMode::class)->failuresPath(), json_encode([$slug => ['message' => 'Allowed memory size exhausted', 'at' => now()->toIso8601String()]]));

    $this->plugins->bootActive();
    $this->plugins->forgetRecords();

    expect($this->plugins->status($slug))->toBe(PluginRecord::FAILED)
        ->and(app(SafeMode::class)->pending())->toBe([]);
});

it('pauses every plugin in safe mode', function () {
    $this->plugins->activate('hello-qalam');
    config(['qalam.safe_mode' => true]);

    expect($this->plugins->activeSlugs())->toBe([]);
});

it('installs plugins from a ZIP and rejects unsafe archives', function () {
    $installer = app(PackageInstaller::class);
    $source = PluginFixture::make();
    $sourceDir = base_path('plugins/'.$source);
    $copySlug = $source.'-zip';
    $json = json_decode(File::get($sourceDir.'/plugin.json'), true);
    $json['slug'] = $copySlug;
    File::put($sourceDir.'/plugin.json', json_encode($json));

    $zip = PluginFixture::zip($sourceDir, $copySlug);
    $result = $installer->install($zip, 'plugin');
    PluginFixture::$created[] = base_path('plugins/'.$copySlug);

    expect($result)->toMatchArray(['slug' => $copySlug, 'upgrade' => false])
        ->and(is_file(base_path('plugins/'.$copySlug.'/plugin.json')))->toBeTrue();

    $evil = PluginFixture::zip('', 'x', ['../../evil.php' => '<?php echo 1;', 'plugin.json' => '{}']);
    expect(fn () => $installer->install($evil, 'plugin'))->toThrow(RuntimeException::class);

    $noManifest = PluginFixture::zip('', 'x', ['readme.txt' => 'hello']);
    expect(fn () => $installer->install($noManifest, 'plugin'))->toThrow(RuntimeException::class);

    expect(file_exists(base_path('evil.php')))->toBeFalse();
});

it('refuses a package whose manifest names a different slug than the one requested', function () {
    $installer = app(PackageInstaller::class);
    $source = PluginFixture::make();
    $zip = PluginFixture::zip(base_path('plugins/'.$source), $source);

    expect(fn () => $installer->install($zip, 'plugin', 'another-plugin'))->toThrow(RuntimeException::class, __('plugins.errors.slug_invalid'));
});

it('refuses archives with duplicate or aliased entry names', function () {
    $installer = app(PackageInstaller::class);
    $manifest = json_encode(['slug' => 'dup-check', 'name' => 'x', 'version' => '1.0.0', 'class' => 'Plugin', 'namespace' => 'DupCheck']);

    $caseVariant = PluginFixture::zip('', 'dup-check', ['dup-check/plugin.json' => $manifest, 'dup-check/PLUGIN.JSON' => $manifest]);
    $dotAlias = PluginFixture::zip('', 'dup-check', ['dup-check/plugin.json' => $manifest, 'dup-check/./plugin.json' => $manifest]);

    expect(fn () => $installer->install($caseVariant, 'plugin'))->toThrow(RuntimeException::class, __('plugins.errors.zip_unsafe'))
        ->and(fn () => $installer->install($dotAlias, 'plugin'))->toThrow(RuntimeException::class, __('plugins.errors.zip_unsafe'));
});

it('installs themes from a ZIP but never accepts PHP inside a theme', function () {
    $installer = app(PackageInstaller::class);

    $theme = PluginFixture::zip('', 'zip-theme', [
        'zip-theme/theme.json' => json_encode(['name' => 'Zip Theme', 'version' => '1.0.0', 'parent' => 'qalam-default']),
        'zip-theme/templates/index.twig' => 'zip theme index',
    ]);

    expect($installer->install($theme, 'theme')['slug'])->toBe('zip-theme');
    app(ThemeManager::class)->refresh();
    expect(app(ThemeManager::class)->find('zip-theme'))->not->toBeNull();

    $bad = PluginFixture::zip('', 'bad-theme', [
        'bad-theme/theme.json' => json_encode(['name' => 'Bad']),
        'bad-theme/templates/index.twig' => 'x',
        'bad-theme/shell.php' => '<?php system($_GET["c"]);',
    ]);

    expect(fn () => $installer->install($bad, 'theme'))->toThrow(RuntimeException::class)
        ->and(is_dir(base_path('themes/bad-theme')))->toBeFalse();
});

it('protects the default and active themes from deletion', function () {
    $themes = app(ThemeManager::class);

    expect($themes->canDelete('qalam-default'))->toBeFalse();
});

it('renders the plugin and theme admin screens', function () {
    $this->plugins->activate('hello-qalam');
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/plugins')->assertOk()->assertSee('مرحباً قلم');
    $this->actingAs($admin)->get('/admin/appearance/themes')->assertOk()->assertSee('قلم الافتراضي')->assertDontSee('Qalam Default');
    $admin->forceFill(['locale' => 'en'])->save();
    $this->actingAs($admin)->get('/admin/appearance/themes')->assertOk()->assertSee('Qalam Default');
    $this->actingAs($admin)->get('/admin/plugins/settings?plugin=hello-qalam')->assertOk();
});

it('activates and deactivates selected plugins in bulk', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\App\Filament\Pages\Plugins\ManagePlugins::class)
        ->call('toggleAll')
        ->assertSet('selected', array_keys($this->plugins->manifests()))
        ->set('selected', ['hello-qalam', 'not-a-plugin'])
        ->call('activateSelected')
        ->assertSet('selected', []);

    expect(app(PluginManager::class)->isActive('hello-qalam'))->toBeTrue();

    Livewire::test(\App\Filament\Pages\Plugins\ManagePlugins::class)
        ->set('selected', ['hello-qalam'])
        ->call('deactivateSelected');

    $this->plugins->refresh();
    expect(PluginRecord::query()->where('slug', 'hello-qalam')->value('status'))->toBe(PluginRecord::INACTIVE);
});

it('keeps editors out of plugin management', function () {
    $this->actingAs(User::factory()->role('editor')->create())->get('/admin/plugins')->assertForbidden();
});

it('saves plugin settings from the generated form', function () {
    $this->plugins->activate('hello-qalam');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::withQueryParams(['plugin' => 'hello-qalam'])
        ->test(PluginSettings::class)
        ->fillForm(['greeting' => 'مرحبا', 'show_banner' => false, 'banner_color' => '#000000', 'signature' => '', 'keep_days' => '7'])
        ->call('save')
        ->assertHasNoErrors();

    app(Settings::class)->flush();

    expect(app(Settings::class)->get('plugin.hello-qalam.greeting'))->toBe('مرحبا')
        ->and(app(Settings::class)->get('plugin.hello-qalam.keep_days'))->toEqual('7');
});
