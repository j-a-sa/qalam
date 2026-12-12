<?php

use App\Core\System\SchedulerHeartbeat;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\HealthCheck;
use App\Filament\Support\AdminAttention;
use App\Models\User;
use App\Support\SiteHealth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

afterEach(function () {
    File::delete(SchedulerHeartbeat::path());
});

function healthByKey(): array
{
    return collect(app(SiteHealth::class)->checks())->keyBy('key')->all();
}

it('lists the site health checks with their state', function () {
    app()->setLocale('en');
    config(['app.debug' => true, 'app.url' => 'http://example.com', 'mail.default' => 'log']);
    File::delete(SchedulerHeartbeat::path());
    $this->actingAs(User::factory()->role('admin')->create());

    $checks = healthByKey();

    expect($checks['debug']['status'])->toBe(SiteHealth::DANGER)
        ->and($checks['https']['status'])->toBe(SiteHealth::DANGER)
        ->and($checks['mail']['status'])->toBe(SiteHealth::WARNING)
        ->and($checks['scheduler']['detail'])->toBe(__('health.scheduler.never'))
        ->and($checks['two_factor']['status'])->toBe(SiteHealth::WARNING)
        ->and($checks['storage']['status'])->toBe(SiteHealth::OK)
        ->and($checks['php']['status'])->toBe(SiteHealth::OK);

    config(['app.debug' => false, 'app.url' => 'https://example.com', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.com']);
    SchedulerHeartbeat::beat();
    $checks = healthByKey();

    expect($checks['debug']['status'])->toBe(SiteHealth::OK)
        ->and($checks['https']['status'])->toBe(SiteHealth::OK)
        ->and($checks['mail']['status'])->toBe(SiteHealth::OK)
        ->and($checks['scheduler']['status'])->toBe(SiteHealth::OK);

    Livewire::test(HealthCheck::class)
        ->assertOk()
        ->assertSee(__('health.checks.scheduler'))
        ->assertSee(__('health.debug.off'));
});

it('warns admins about mail and cron in the bell and on the dashboard', function () {
    app()->setLocale('en');
    config(['mail.default' => 'log']);
    File::delete(SchedulerHeartbeat::path());
    $this->actingAs(User::factory()->role('admin')->create());

    $texts = collect(AdminAttention::items())->where('tone', 'warning')->pluck('text');

    expect($texts->contains(fn ($t) => str_contains($t, __('health.mail.off'))))->toBeTrue()
        ->and($texts->contains(fn ($t) => str_contains($t, __('health.scheduler.never'))))->toBeTrue();

    $this->get(Dashboard::getUrl())->assertOk()->assertSee(__('dashboard.hero.health', ['check' => __('health.checks.mail')]));
});

it('keeps site health and its warnings from editors and the demo', function () {
    config(['mail.default' => 'log']);
    $editor = User::factory()->role('editor')->create();

    expect(app(SiteHealth::class)->warnings($editor))->toBe([]);
    $this->actingAs($editor)->get(HealthCheck::getUrl())->assertForbidden();

    config(['qalam.demo.enabled' => true]);
    expect(app(SiteHealth::class)->warnings(User::factory()->role('admin')->create()))->toBe([]);
});

it('sends a test email to the signed-in admin, a few times at most', function () {
    Mail::fake();
    app()->setLocale('en');
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    \Illuminate\Support\Facades\RateLimiter::clear('qalam-test-mail:'.$admin->getKey());

    $page = Livewire::test(HealthCheck::class);

    foreach (range(1, HealthCheck::TEST_MAIL_LIMIT) as $ignored) {
        $page->call('sendTestMail')->assertNotified(__('health.test_mail_sent', ['email' => $admin->email]));
    }

    $page->call('sendTestMail')->assertNotified(__('health.test_mail_wait'));
});
