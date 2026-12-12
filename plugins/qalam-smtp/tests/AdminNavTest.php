<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use QalamSmtp\Models\LogEntry;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-smtp'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
});

it('shows one Email item in the menu, with the mail server and the log settings as its tabs', function () {
    expect($this->adminNavLabels())->toContain(__('qalam-smtp::messages.hub'))
        ->not->toContain(__('qalam-smtp::messages.title'));

    $this->get('/admin/qalam-smtp')->assertOk()
        ->assertSee('qa-hub-tabs')
        ->assertSee('/admin/plugins/settings?plugin=qalam-smtp')
        ->assertSee('/admin/settings?tab='.SiteSettings::MAIL_TAB);
    $this->get('/admin/plugins/settings?plugin=qalam-smtp')->assertOk()->assertSee('qa-hub-tabs')->assertSee('/admin/qalam-smtp');
    $this->get('/admin/settings?tab='.SiteSettings::MAIL_TAB)->assertOk();
});

it('says the email log is off on the Email page, keeps what was logged, and logs again when turned on', function () {
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-smtp', ['log_enabled' => true, 'keep_days' => 45]);
    Mail::raw('one', fn ($m) => $m->to('a@example.com')->subject('Kept subject'));
    expect(LogEntry::query()->count())->toBe(1);

    $settings->set('plugin.qalam-smtp', ['log_enabled' => false, 'keep_days' => 45]);
    Mail::raw('two', fn ($m) => $m->to('b@example.com')->subject('Not logged'));

    expect(LogEntry::query()->count())->toBe(1);
    $this->get('/admin/qalam-smtp')->assertOk()->assertSee('qa-feature-off')->assertSee('Kept subject');

    $settings->set('plugin.qalam-smtp', ['log_enabled' => true, 'keep_days' => 45]);
    Mail::raw('three', fn ($m) => $m->to('c@example.com')->subject('Logged again'));

    $this->get('/admin/qalam-smtp')->assertOk()->assertDontSee('qa-feature-off')->assertSee('Kept subject')->assertSee('Logged again');
    expect($settings->get('plugin.qalam-smtp')['keep_days'])->toBe(45);
});

it('keeps the mail settings in Site settings when the SMTP module is off', function () {
    app(PluginManager::class)->deactivate('qalam-smtp');

    expect($this->adminNavLabels())->not->toContain(__('qalam-smtp::messages.hub'));
    $this->get('/admin/settings?tab='.SiteSettings::MAIL_TAB)->assertOk()->assertSee(__('settings.mail.mailer'));
});
