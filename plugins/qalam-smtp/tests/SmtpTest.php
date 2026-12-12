<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use QalamSmtp\Filament\SmtpPage;
use QalamSmtp\Models\LogEntry;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-smtp'))->toBe([]);
});

it('logs every email the site sends', function () {
    Mail::raw('مرحباً', fn ($m) => $m->to('a@example.com')->subject('اختبار'));

    $entry = LogEntry::query()->firstOrFail();

    expect($entry->to)->toBe('a@example.com')
        ->and($entry->subject)->toBe('اختبار')
        ->and($entry->status)->toBe(LogEntry::SENT);
});

it('can turn logging off', function () {
    app(Settings::class)->set('plugin.qalam-smtp', ['log_enabled' => false]);

    Mail::raw('x', fn ($m) => $m->to('a@example.com')->subject('x'));

    expect(LogEntry::query()->count())->toBe(0);
});

it('applies provider presets without touching credentials', function () {
    app(Settings::class)->setMany(['mail.username' => 'me@example.com']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SmtpPage::class)
        ->callAction('preset', ['preset' => 'zoho'])
        ->assertNotified();

    $mail = app(Settings::class)->group('mail');

    expect($mail['host'])->toBe('smtp.zoho.com')
        ->and((int) $mail['port'])->toBe(465)
        ->and($mail['encryption'])->toBe('ssl')
        ->and($mail['username'])->toBe('me@example.com');
});

it('sends a test email', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SmtpPage::class)
        ->callAction('test', ['to' => 'owner@example.com'])
        ->assertNotified();

    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(1)
        ->and(LogEntry::query()->where('to', 'owner@example.com')->value('status'))->toBe(LogEntry::SENT);
});

it('is only for administrators', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    expect(SmtpPage::canAccess())->toBeFalse();
});
