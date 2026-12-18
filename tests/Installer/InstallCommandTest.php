<?php

use App\Core\Settings\Settings;
use App\Installer\Installer;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/qalam-install-cmd-'.uniqid();
    mkdir($this->dir);
    $this->env = $this->dir.'/.env';
    copy(base_path('.env.example'), $this->env);

    config([
        'qalam.force_installed' => null,
        'qalam.installed_marker' => $this->dir.'/installed.json',
        'qalam.env_path' => $this->env,
    ]);

    $this->sqlite = database_path('qalam_install_cmd.sqlite');
    @unlink($this->sqlite);
});

afterEach(function () {
    Illuminate\Support\Facades\DB::purge('sqlite');
    @unlink($this->sqlite);
    Illuminate\Support\Facades\File::deleteDirectory($this->dir);
});

function installArgs(array $overrides = []): array
{
    return array_merge([
        '--db-driver' => 'sqlite',
        '--db-name' => 'qalam_install_cmd',
        '--url' => 'http://localhost',
        '--title' => 'متجر الورد',
        '--locale' => 'ar',
        '--admin-name' => 'مدير',
        '--admin-email' => 'Owner@Example.com',
        '--admin-password' => 'secret12345',
        '--json' => true,
    ], $overrides);
}

it('installs Qalam without the browser and locks the installer', function () {
    $this->artisan('qalam:install', installArgs())
        ->expectsOutputToContain('"ok":true')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'owner@example.com')->firstOrFail();

    expect(Installer::isInstalled())->toBeTrue()
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(app(Settings::class)->get('general.site_title'))->toBe('متجر الورد')
        ->and(app(Settings::class)->get('general.admin_email'))->toBe('owner@example.com')
        ->and(app(Settings::class)->get('legal.terms_version'))->toBeNull()
        ->and(file_get_contents($this->env))->toContain('APP_URL=http://localhost')->toContain('APP_DEBUG=false');

    $this->artisan('qalam:install', installArgs())->expectsOutputToContain('already_installed')->assertFailed();
});

it('refuses to install with bad input', function (array $overrides, string $code) {
    $this->artisan('qalam:install', installArgs($overrides))->expectsOutputToContain('"code":"'.$code.'"')->assertFailed();

    expect(Installer::isInstalled())->toBeFalse();
})->with([
    'weak password' => [['--admin-password' => 'short'], 'validation'],
    'bad url' => [['--url' => 'not a url'], 'validation'],
    'bad locale' => [['--locale' => 'xx'], 'validation'],
]);

it('reads the admin password from the environment so it stays out of the process list', function () {
    putenv('QALAM_INSTALL_ADMIN_PASSWORD=fromEnv12345');

    $this->artisan('qalam:install', installArgs(['--admin-password' => null]))->assertSuccessful();

    putenv('QALAM_INSTALL_ADMIN_PASSWORD');

    expect(Illuminate\Support\Facades\Hash::check('fromEnv12345', User::query()->firstOrFail()->password))->toBeTrue();
});

it('installs a public site with no registration option and no server call', function () {
    Http::fake();

    $this->artisan('qalam:install', installArgs(['--url' => 'https://shop.sa']))
        ->expectsOutputToContain('"ok":true')
        ->doesntExpectOutputToContain('registered')
        ->assertSuccessful();

    expect(app(Settings::class)->get('site.install_id'))->toMatch('/^[0-9A-Z]{26}$/')
        ->and(Illuminate\Support\Facades\Artisan::all()['qalam:install']->getDefinition()->hasOption('register'))->toBeFalse()
        ->and(Illuminate\Support\Facades\Artisan::all()['qalam:install']->getDefinition()->hasOption('accept-terms'))->toBeFalse();

    Http::assertNothingSent();
});
