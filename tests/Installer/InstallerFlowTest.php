<?php

use App\Installer\Installer;
use App\Models\User;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/qalam-install-'.uniqid();
    mkdir($this->dir);

    $this->env = $this->dir.'/.env';
    copy(base_path('.env.example'), $this->env);

    config([
        'qalam.force_installed' => null,
        'qalam.installed_marker' => $this->dir.'/installed.json',
        'qalam.env_path' => $this->env,
    ]);

    $this->sqlite = database_path('qalam_installer_test.sqlite');
    @unlink($this->sqlite);
});

afterEach(function () {
    Illuminate\Support\Facades\DB::purge('sqlite');
    @unlink($this->sqlite);
    Illuminate\Support\Facades\File::deleteDirectory($this->dir);
});

it('redirects every route to the installer before installation', function () {
    $this->get('/')->assertRedirect('/install');
    $this->get('/admin')->assertRedirect('/install');
    $this->get('/install')->assertOk()->assertSee('dir="rtl"', false);
});

it('switches the installer language', function () {
    $this->get('/install?lang=en')->assertOk()->assertSee('dir="ltr"', false)->assertSee('Welcome to Qalam');
});

it('shows the requirements check', function () {
    $this->get('/install/requirements')->assertOk()->assertSee('zip')->assertSee('intl');
});

it('blocks later steps until earlier ones are complete', function () {
    $this->get('/install/database')->assertRedirect(route('installer.requirements'));
    $this->get('/install/site')->assertRedirect(route('installer.requirements'));
    expect(Illuminate\Support\Facades\Route::has('installer.license'))->toBeFalse()
        ->and(collect(Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->map->uri()->filter(fn ($uri) => str_contains($uri, 'license'))->all())->toBe([]);
});

it('shows the SQLite fields, not the MySQL ones, when SQLite was chosen', function () {
    $sqlite = $this->withSession(['installer.step' => 1, '_old_input' => ['driver' => 'sqlite']])->get('/install/database')->assertOk()->getContent();

    $hidden = fn (string $html, string $marker) => (bool) preg_match('/<div [^>]*'.$marker.'[^>]*style="display: none;?"/', $html);

    expect($hidden($sqlite, 'class="row" data-mysql'))->toBeTrue()
        ->and($hidden($sqlite, 'data-sqlite'))->toBeFalse()
        ->and($sqlite)->toContain(e(__('installer.database.sqlite_hint')));

    $this->flushSession();
    $mysql = $this->withSession(['installer.step' => 1])->get('/install/database')->assertOk()->getContent();

    expect($hidden($mysql, 'class="row" data-mysql'))->toBeFalse()
        ->and($hidden($mysql, 'data-sqlite'))->toBeTrue();
});

it('installs end to end on a local domain without contacting any server', function () {
    Illuminate\Support\Facades\Http::fake();

    $this->withSession(['installer.step' => 1])
        ->post('/install/database', ['driver' => 'sqlite', 'database' => 'qalam_installer_test'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('installer.site'));

    expect(file_get_contents($this->env))->toContain('DB_CONNECTION=sqlite');

    $this->withSession(['installer.step' => 2])
        ->get('/install/site')
        ->assertOk()
        ->assertSee(__('installer.license.notice'))
        ->assertSee('https://qalamcms.com/license')
        ->assertDontSee('name="accept_terms"', false);

    $form = [
        'site_title' => 'مدونة قلم',
        'site_url' => 'http://localhost',
        'default_locale' => 'ar',
        'admin_name' => 'محمد',
        'admin_email' => 'Admin@Example.com',
        'admin_password' => 'secret12345',
        'admin_password_confirmation' => 'secret12345',
    ];

    $this->withSession(['installer.step' => 2])
        ->post('/install/site', $form)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('installer.done'));

    expect(Installer::isInstalled())->toBeTrue()
        ->and(app(App\Core\Settings\Settings::class)->get('legal.terms_accepted_at'))->toBeNull()
        ->and(app(App\Core\Settings\Settings::class)->get('site.install_id'))->toMatch('/^[0-9A-Z]{26}$/');

    $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();

    expect($admin->hasRole('admin'))->toBeTrue()
        ->and(file_get_contents($this->env))
        ->toContain('APP_URL=http://localhost')
        ->toContain('QUEUE_CONNECTION=database')
        ->toContain('APP_DEBUG=false');

    $this->get('/install')->assertRedirect('/');
    $this->get('/install/done')->assertOk()->assertSee(PHP_OS_FAMILY === 'Windows' ? 'schedule:work' : 'schedule:run');
    Illuminate\Support\Facades\Http::assertNothingSent();
});

it('reports a bad database connection without leaving the step', function () {
    $this->withSession(['installer.step' => 1])
        ->post('/install/database', [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 1,
            'database' => 'nope',
            'username' => 'nope',
            'password' => 'nope',
        ])
        ->assertSessionHasErrors('database');

    expect(Installer::isInstalled())->toBeFalse();
});

it('explains a bad database name, names fields by their labels and requires the MySQL fields only for MySQL', function () {
    $this->withSession(['installer.step' => 1])
        ->post('/install/database', ['driver' => 'sqlite', 'database' => '../../evil'])
        ->assertSessionHasErrors(['database' => __('installer.database.name_invalid')]);

    $this->flushSession();
    $this->withSession(['installer.step' => 1])
        ->post('/install/database', ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'qalam'])
        ->assertSessionHasErrors(['username' => __('validation.required', ['attribute' => __('installer.database.username')])]);

    $this->flushSession();
    $mysql = $this->withSession(['installer.step' => 1])->get('/install/database')->getContent();
    $this->flushSession();
    $sqlite = $this->withSession(['installer.step' => 1, '_old_input' => ['driver' => 'sqlite']])->get('/install/database')->getContent();

    expect(preg_match('/<input id="username"[^>]*\srequired/', $mysql))->toBe(1)
        ->and(preg_match('/<input id="username"[^>]*\srequired/', $sqlite))->toBe(0)
        ->and($this->get('/install')->getContent())->toContain('SQLite');
});

it('installs on a public domain with no registration, key or server call', function () {
    Illuminate\Support\Facades\Http::fake();

    $this->withSession(['installer.step' => 1])
        ->post('/install/database', ['driver' => 'sqlite', 'database' => 'qalam_installer_test']);

    $this->withSession(['installer.step' => 2])
        ->post('/install/site', installerSiteForm(['site_url' => 'https://customer.sa']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('installer.done'));

    expect(Installer::isInstalled())->toBeTrue()
        ->and(Illuminate\Support\Facades\Schema::hasTable('license_state'))->toBeFalse();

    Illuminate\Support\Facades\Http::assertNothingSent();
});

function installerSiteForm(array $overrides = []): array
{
    return array_merge([
        'site_title' => 'مدونة قلم',
        'site_url' => 'http://localhost',
        'default_locale' => 'ar',
        'admin_name' => 'محمد',
        'admin_email' => 'admin@example.com',
        'admin_password' => 'secret12345',
        'admin_password_confirmation' => 'secret12345',
    ], $overrides);
}

it('stays closed when the installed marker is lost but the database has an administrator', function () {
    $this->withSession(['installer.step' => 1])
        ->post('/install/database', ['driver' => 'sqlite', 'database' => 'qalam_installer_test']);
    $this->withSession(['installer.step' => 2])->post('/install/site', installerSiteForm());

    expect(Installer::isInstalled())->toBeTrue();
    unlink(config('qalam.installed_marker'));

    expect(Installer::isInstalled())->toBeTrue()
        ->and(is_file(config('qalam.installed_marker')))->toBeTrue();

    $this->get('/install')->assertRedirect('/');
    $this->get('/install/site')->assertRedirect('/');
});

function unfinishedInstall(object $test): array
{
    $test->withSession(['installer.step' => 1])
        ->post('/install/database', ['driver' => 'sqlite', 'database' => 'qalam_installer_test']);

    $token = Installer::markInProgress();
    $admin = User::query()->forceCreate(['name' => 'محمد', 'email' => 'admin@example.com', 'password' => 'secret12345']);
    $admin->syncRoles(['admin']);

    return ['installer.step' => 2, 'installer.owner' => $token, 'installer.admin_id' => $admin->getKey()];
}

it('keeps the installer open for the session that owns an unfinished install', function () {
    $session = unfinishedInstall($this);

    expect(Installer::isInstalled())->toBeFalse();
    $this->withSession($session)->get('/install/site')->assertOk();
});

it('ignores an abandoned installing marker once an administrator exists', function () {
    unfinishedInstall($this);

    $progress = dirname(config('qalam.installed_marker')).'/installing.json';
    expect(is_file($progress))->toBeTrue()
        ->and(Installer::isInstalled())->toBeFalse();

    touch($progress, time() - Installer::PROGRESS_TTL - 60);

    expect(Installer::isInstalled())->toBeTrue();
    $this->get('/install')->assertRedirect('/');
});

it('keeps the installer closed when a configured database cannot be reached', function () {
    config([
        'database.connections.qalam_dead' => ['driver' => 'sqlite', 'database' => $this->dir.'/missing-'.uniqid().'/db.sqlite', 'prefix' => ''],
        'database.default' => 'qalam_dead',
    ]);

    expect(Installer::isInstalled())->toBeTrue()
        ->and(Installer::failedClosed())->toBeTrue()
        ->and(is_file(config('qalam.installed_marker')))->toBeFalse();

    $this->get('/install')->assertStatus(503)->assertHeader('Retry-After');
    $this->get('/install/site')->assertStatus(503);
});

it('still opens the installer on a fresh copy without a database configured', function () {
    config(['database.connections.qalam_fresh' => ['driver' => 'mysql', 'database' => '', 'host' => '127.0.0.1'], 'database.default' => 'qalam_fresh']);

    expect(Installer::isInstalled())->toBeFalse()
        ->and(Installer::failedClosed())->toBeFalse();
});

it('never overwrites an existing account from the site step', function () {
    $this->withSession(['installer.step' => 1])
        ->post('/install/database', ['driver' => 'sqlite', 'database' => 'qalam_installer_test']);

    $existing = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'original-pass-1']);

    $this->withSession(['installer.step' => 2])
        ->post('/install/site', installerSiteForm(['admin_email' => 'Owner@Example.com']))
        ->assertSessionHasErrors('admin_email');

    expect(\Illuminate\Support\Facades\Hash::check('original-pass-1', $existing->fresh()->password))->toBeTrue()
        ->and($existing->fresh()->hasRole('admin'))->toBeFalse();
});

it('lets the same wizard session correct the administrator it created', function () {
    $session = unfinishedInstall($this);

    $this->withSession($session)->post('/install/site', installerSiteForm(['admin_name' => 'Corrected']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('installer.done'));

    expect(User::query()->where('email', 'admin@example.com')->sole()->name)->toBe('Corrected')
        ->and(Installer::isInstalled())->toBeTrue();
});

it('closes the installer to every other browser session once the administrator exists', function () {
    unfinishedInstall($this);
    $this->flushSession();

    $this->get('/install/requirements')->assertForbidden();
    $this->withSession(['installer.step' => 2])->post('/install/database', ['driver' => 'sqlite', 'database' => 'other'])->assertForbidden();
    $this->withSession(['installer.step' => 2])->post('/install/site', installerSiteForm(['admin_email' => 'intruder@example.com']))->assertForbidden();

    expect(User::query()->where('email', 'intruder@example.com')->exists())->toBeFalse()
        ->and(file_get_contents($this->env))->not->toContain('DB_DATABASE=other');
});
