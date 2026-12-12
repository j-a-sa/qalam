<?php

use App\Core\Settings\Settings;
use App\Core\System\ServerCapabilities;
use App\Core\System\SystemInfo;
use App\Filament\Pages\SiteSettings;
use App\Models\User;
use Livewire\Livewire;

afterEach(fn () => ServerCapabilities::fakeProcOpen(null));

it('detects functions disabled by the host', function () {
    expect(ServerCapabilities::functionAvailable('strlen', ''))->toBeTrue()
        ->and(ServerCapabilities::functionAvailable('strlen', 'exec, STRLEN ,shell_exec'))->toBeFalse()
        ->and(ServerCapabilities::functionAvailable('no_such_function_xyz', ''))->toBeFalse();
});

it('labels the stored "mail" value honestly as server sendmail', function () {
    expect(__('settings.mail.php_mail', [], 'en'))->toBe('Server sendmail')
        ->and(__('settings.mail.php_mail', [], 'ar'))->toContain('Sendmail');
});

it('warns in Site Settings when sendmail is chosen but proc_open is disabled', function () {
    ServerCapabilities::fakeProcOpen(false);
    $this->actingAs(User::factory()->role('admin')->create());
    app(Settings::class)->set('mail.mailer', 'mail');

    Livewire::test(SiteSettings::class)
        ->assertSee(__('settings.mail.sendmail_unavailable'))
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified(__('settings.mail.sendmail_unavailable'));

    app(Settings::class)->flush();
    expect(app(Settings::class)->get('mail.mailer'))->toBe('mail');
});

it('does not warn when proc_open is available or SMTP is used', function () {
    ServerCapabilities::fakeProcOpen(true);
    $this->actingAs(User::factory()->role('admin')->create());
    app(Settings::class)->set('mail.mailer', 'mail');

    Livewire::test(SiteSettings::class)
        ->assertDontSee(__('settings.mail.sendmail_unavailable'))
        ->assertSee(__('settings.mail.sendmail_help'));

    ServerCapabilities::fakeProcOpen(false);
    app(Settings::class)->set('mail.mailer', 'smtp');

    Livewire::test(SiteSettings::class)->assertDontSee(__('settings.mail.sendmail_unavailable'));
});

it('reports proc_open on the system info page and in the support report', function () {
    ServerCapabilities::fakeProcOpen(false);
    app(Settings::class)->set('mail.mailer', 'mail');

    $info = app(SystemInfo::class)->collect();

    expect($info['proc_open'])->toBeFalse()
        ->and(app(SystemInfo::class)->report($info))->toContain('proc_open: DISABLED');
});
