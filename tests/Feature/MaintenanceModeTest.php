<?php

use App\Core\Maintenance\MaintenanceMode;
use App\Core\Settings\Settings;
use App\Filament\Pages\MaintenanceTools\MaintenanceMode as MaintenancePage;
use App\Models\User;
use App\Plugins\PackageInstaller;
use App\Updater\UpdateHistory;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function maintenanceSet(array $values): void
{
    $prefixed = [];

    foreach ($values as $key => $value) {
        $prefixed['maintenance.'.$key] = $value;
    }

    app(Settings::class)->setMany($prefixed);
}

function maintenanceMode(): MaintenanceMode
{
    return app(MaintenanceMode::class);
}

it('is off by default and the site is public', function () {
    expect(maintenanceMode()->mode())->toBe('off');

    $this->get('/')->assertOk()->assertDontSee('qalam-maintenance', false);
});

it('answers 503 with Retry-After, noindex and no caching in maintenance mode', function () {
    maintenanceSet(['mode' => 'maintenance', 'contact' => 'info@example.com']);

    $this->get('/')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '3600')
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeaderMissing('X-Qalam-Cache')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('الموقع تحت الصيانة')
        ->assertSee('dir="rtl"', false)
        ->assertSee('mailto:info@example.com', false);

    expect($this->get('/')->headers->get('Cache-Control'))->toContain('no-store');

    $this->get('/some-page')->assertStatus(503);
    $this->get('/blog/anything')->assertStatus(503);
});

it('uses the configured Retry-After, or the time left until the launch date', function () {
    maintenanceSet(['mode' => 'maintenance', 'retry_after' => 15]);
    $this->get('/')->assertStatus(503)->assertHeader('Retry-After', '900');

    maintenanceSet(['launch_at' => now('Asia/Riyadh')->addHours(2)->format('Y-m-d H:i')]);
    $retry = (int) $this->get('/')->headers->get('Retry-After');

    expect($retry)->toBeGreaterThan(7000)->toBeLessThanOrEqual(7200);
});

it('shows coming soon with 200, noindex and a countdown, and switches itself off at launch', function () {
    maintenanceSet(['mode' => 'coming_soon', 'launch_at' => now('Asia/Riyadh')->addDays(2)->format('Y-m-d H:i')]);

    $this->get('/')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeaderMissing('Retry-After')
        ->assertHeaderMissing('X-Qalam-Cache')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('data-launch=', false)
        ->assertSee('قريباً');

    maintenanceSet(['launch_at' => now('Asia/Riyadh')->subMinute()->format('Y-m-d H:i')]);

    expect(maintenanceMode()->mode())->toBe('off');
    $this->get('/')->assertOk()->assertDontSee('data-launch=', false);
});

it('renders the per-locale text with the theme colours, self-contained', function () {
    maintenanceSet(['mode' => 'maintenance', 'title' => ['ar' => 'نعود قريباً جداً', 'en' => 'Back very soon']]);

    $html = $this->get('/')->assertStatus(503)->assertSee('نعود قريباً جداً')->assertSee('--q-primary:#', false)->getContent();

    expect($html)->not->toContain('https://fonts.')->not->toContain('cdn')->not->toContain('<link rel="stylesheet"');

    app()->setLocale('en');
    expect(app(\App\Core\Maintenance\MaintenancePage::class)->html('maintenance'))->toContain('Back very soon')->toContain('dir="ltr"');
});

it('answers robots.txt with 503 in maintenance and Disallow in coming soon', function () {
    maintenanceSet(['mode' => 'maintenance']);
    $this->get('/robots.txt')->assertStatus(503)->assertHeader('Retry-After');

    maintenanceSet(['mode' => 'coming_soon']);
    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
});

it('lets the private preview link through with a signed cookie, until the token is rotated', function () {
    maintenanceSet(['mode' => 'maintenance']);
    $token = maintenanceMode()->ensureToken();

    $response = $this->get('/?preview='.$token)->assertRedirect('https://example.com');
    $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === MaintenanceMode::COOKIE);

    expect($cookie)->not->toBeNull()
        ->and($cookie->getValue())->not->toBe($token)
        ->and($cookie->isHttpOnly())->toBeTrue();

    $this->withUnencryptedCookie(MaintenanceMode::COOKIE, $cookie->getValue())->get('/')->assertOk()->assertDontSee('الموقع تحت الصيانة');

    $this->unencryptedCookies = [];
    $this->get('/?preview=wrong')->assertStatus(503);
    $this->withUnencryptedCookie(MaintenanceMode::COOKIE, 'forged')->get('/')->assertStatus(503);

    maintenanceMode()->rotateToken();
    $this->withUnencryptedCookie(MaintenanceMode::COOKIE, $cookie->getValue())->get('/')->assertStatus(503);
});

it('lets allowed IP addresses and CIDR ranges through, without caching their pages', function () {
    maintenanceSet(['mode' => 'maintenance', 'allowed_ips' => "10.0.0.1\n127.0.0.0/8"]);

    $this->get('/')->assertOk()->assertHeaderMissing('X-Qalam-Cache');

    maintenanceSet(['allowed_ips' => '10.0.0.1']);
    $this->get('/')->assertStatus(503);
});

it('lets anyone who can open the admin see the site, but not other signed-in users', function () {
    maintenanceSet(['mode' => 'maintenance']);

    $this->actingAs(User::factory()->role('editor')->create())->get('/')->assertOk()->assertDontSee('الموقع تحت الصيانة');

    auth()->logout();
    $this->actingAs(User::factory()->create())->get('/')->assertStatus(503);
});

it('never blocks the admin panel, login, health check or assets', function () {
    maintenanceSet(['mode' => 'maintenance']);

    $this->get('/admin/login')->assertOk();
    $this->get('/up')->assertOk();
    $this->actingAs(User::factory()->role('admin')->create())->get('/admin')->assertOk();

    expect(MaintenanceMode::alwaysPasses(\Illuminate\Http\Request::create('/themes/qalam-default/app.css')))->toBeTrue()
        ->and(MaintenanceMode::alwaysPasses(\Illuminate\Http\Request::create('/uploads/x.png')))->toBeTrue()
        ->and(MaintenanceMode::alwaysPasses(\Illuminate\Http\Request::create('/about')))->toBeFalse();
});

it('shows a warning badge in the admin while active, linking to the settings page', function () {
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee('qalam-maintenance-badge', false);

    maintenanceSet(['mode' => 'coming_soon']);

    $this->actingAs($admin)->get('/admin')
        ->assertOk()
        ->assertSee('qalam-maintenance-badge', false)
        ->assertSee(__('maintenance.badge.coming_soon'))
        ->assertSee(MaintenancePage::getUrl(), false);
});

it('opens the settings page for super admins only', function () {
    $this->actingAs(User::factory()->role('admin')->create())->get(MaintenancePage::getUrl())->assertOk()->assertSee('?preview=', false);
    expect($this->actingAs(User::factory()->role('editor')->create())->get(MaintenancePage::getUrl())->getStatusCode())->toBeIn([302, 403]);
    expect(MaintenancePage::canAccess())->toBeFalse();
});

it('saves the settings from the admin page and rotates the preview link', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $old = maintenanceMode()->ensureToken();

    Livewire::test(MaintenancePage::class)
        ->fillForm([
            'mode' => 'maintenance',
            'title' => ['ar' => 'صيانة مجدولة', 'en' => 'Scheduled maintenance'],
            'retry_after' => 30,
            'allowed_ips' => "203.0.113.7\n10.0.0.0/8",
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    app(Settings::class)->flush();

    expect(maintenanceMode()->mode())->toBe('maintenance')
        ->and(maintenanceMode()->get('title'))->toBe(['ar' => 'صيانة مجدولة', 'en' => 'Scheduled maintenance'])
        ->and(maintenanceMode()->retryAfter())->toBe(1800)
        ->and(maintenanceMode()->isAutomatic())->toBeFalse();

    Livewire::test(MaintenancePage::class)->fillForm(['allowed_ips' => 'not-an-ip'])->call('save')->assertHasFormErrors(['allowed_ips']);

    Livewire::test(MaintenancePage::class)->call('rotateToken');
    app(Settings::class)->flush();

    expect(maintenanceMode()->token())->not->toBe($old)->toHaveLength(32);
});

it('switches maintenance on during a task and off afterwards, even when it fails', function () {
    $seen = maintenanceMode()->during('core-update', fn () => [maintenanceMode()->mode(), maintenanceMode()->isAutomatic()]);

    expect($seen)->toBe(['maintenance', true])
        ->and(maintenanceMode()->mode())->toBe('off')
        ->and(maintenanceMode()->isAutomatic())->toBeFalse();

    expect(fn () => maintenanceMode()->during('core-update', fn () => throw new RuntimeException('boom')))->toThrow(RuntimeException::class, 'boom');
    expect(maintenanceMode()->mode())->toBe('off');

    // Nested tasks: only the outer one switches off.
    maintenanceMode()->during('core-update', function () {
        maintenanceMode()->during('migrations', fn () => null);
        expect(maintenanceMode()->mode())->toBe('maintenance');
    });
    expect(maintenanceMode()->mode())->toBe('off');
});

it('never overrides or switches off a mode the admin set', function () {
    maintenanceSet(['mode' => 'coming_soon']);

    maintenanceMode()->during('core-update', fn () => expect(maintenanceMode()->mode())->toBe('coming_soon'));

    expect(maintenanceMode()->mode())->toBe('coming_soon')->and(maintenanceMode()->isAutomatic())->toBeFalse();

    // The admin takes over while an automatic switch is on: it stays on afterwards.
    maintenanceSet(['mode' => 'off']);
    maintenanceMode()->during('core-update', fn () => maintenanceSet(['mode' => 'maintenance', 'auto' => false]));

    expect(maintenanceMode()->mode())->toBe('maintenance');
});

it('ignores an automatic switch left behind by a crashed task', function () {
    maintenanceSet(['mode' => 'maintenance', 'auto' => true, 'auto_at' => now()->subHours(3)->toIso8601String()]);

    expect(maintenanceMode()->mode())->toBe('off');
    $this->get('/')->assertOk();
});

it('switches maintenance on around a core update and off again when it fails', function () {
    $during = null;

    Http::fake([
        '*/core/updates' => Http::response(['version' => '9.9.9', 'download_url' => 'https://downloads.qalamcms.com/qalam.zip', 'sha256' => str_repeat('a', 64), 'signature' => 'x']),
        'downloads.qalamcms.com/*' => function () use (&$during) {
            $during = [maintenanceMode()->mode(), maintenanceMode()->get('auto_reason')];

            return Http::response('not a real release');
        },
    ]);

    $history = app(UpdateService::class)->run();

    expect($during)->toBe(['maintenance', 'core-update'])
        ->and($history->status)->toBe(UpdateHistory::FAILED)
        ->and(maintenanceMode()->mode())->toBe('off')
        ->and(maintenanceMode()->isAutomatic())->toBeFalse();
});

it('keeps a manual mode through a core update', function () {
    maintenanceSet(['mode' => 'coming_soon']);

    Http::fake([
        '*/core/updates' => Http::response(['version' => '9.9.9', 'download_url' => 'https://downloads.qalamcms.com/qalam.zip', 'sha256' => str_repeat('a', 64), 'signature' => 'x']),
        'downloads.qalamcms.com/*' => Http::response('not a real release'),
    ]);

    app(UpdateService::class)->run();

    expect(maintenanceMode()->mode())->toBe('coming_soon')->and(maintenanceMode()->isAutomatic())->toBeFalse();
});

it('switches maintenance on for migrations and plugin installs', function () {
    UpdateService::migrateNow();
    expect(maintenanceMode()->mode())->toBe('off');

    $zip = tempnam(sys_get_temp_dir(), 'qalam').'.zip';
    file_put_contents($zip, 'broken');

    expect(fn () => app(PackageInstaller::class)->install($zip, 'plugin'))->toThrow(RuntimeException::class);
    expect(maintenanceMode()->mode())->toBe('off')->and(maintenanceMode()->isAutomatic())->toBeFalse();

    @unlink($zip);
});
