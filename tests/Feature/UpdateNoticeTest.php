<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\Dashboard;
use App\Mail\UpdateAvailable;
use App\Models\User;
use App\Updater\UpdateNotice;
use Illuminate\Support\Facades\Mail;

function offerRelease(bool $security = false, string $version = '9.9.0'): void
{
    app(Settings::class)->set('updates.available', ['version' => $version, 'changelog' => 'Fixes.', 'security' => $security]);
}

it('shows the update banner to admins until they hide it for that version', function () {
    app()->setLocale('en');
    offerRelease();
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    $this->get(Dashboard::getUrl())->assertOk()->assertSee(__('updates.banner', ['version' => '9.9.0']));

    $this->from(Dashboard::getUrl())->post(route('admin.update-notice.dismiss'))->assertRedirect(Dashboard::getUrl());

    $this->get(Dashboard::getUrl())->assertOk()->assertDontSee(__('updates.banner', ['version' => '9.9.0']));

    offerRelease(version: '9.9.1');

    $this->get(Dashboard::getUrl())->assertSee(__('updates.banner', ['version' => '9.9.1']));
});

it('keeps a security update banner visible and marks it in the bell', function () {
    app()->setLocale('en');
    offerRelease(security: true);
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    $this->post(route('admin.update-notice.dismiss'));

    expect(app(UpdateNotice::class)->banner($admin))->toBe(['version' => '9.9.0', 'security' => true])
        ->and(collect(\App\Filament\Support\AdminAttention::items())->firstWhere('tone', 'danger')['text'] ?? null)
        ->toBe(__('admin.attention.update_security', ['version' => '9.9.0']));

    $this->get(Dashboard::getUrl())->assertSee(__('updates.banner_security', ['version' => '9.9.0']))->assertDontSee(__('updates.banner_dismiss'));
});

it('hides the banner from editors and does not let them dismiss it', function () {
    offerRelease();
    $editor = User::factory()->role('editor')->create();

    expect(app(UpdateNotice::class)->banner($editor))->toBeNull();

    $this->actingAs($editor)->post(route('admin.update-notice.dismiss'))->assertForbidden();
    auth()->logout();
    $this->post(route('admin.update-notice.dismiss'))->assertForbidden();
});

it('picks the changelog in the mail language and retries a version no email reached', function () {
    app()->setLocale('en');
    app(Settings::class)->set('updates.available', ['version' => '9.9.0', 'changelog' => ['ar' => 'إصلاحات', 'en' => 'Fixes in English'], 'security' => false]);

    expect((new UpdateAvailable(app(\App\Updater\UpdateService::class)->available()))->render())->toContain('Fixes in English');

    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    User::factory()->role('admin')->create();

    expect(app(UpdateNotice::class)->sendEmail())->toBeFalse()
        ->and(app(Settings::class)->get(UpdateNotice::NOTIFIED_KEY))->toBeNull();
});

it('sends the update email once per version to the people who manage updates', function () {
    Mail::fake();
    $admin = User::factory()->role('admin')->create();
    User::factory()->role('editor')->create();
    offerRelease(security: true);

    expect(app(UpdateNotice::class)->sendEmail())->toBeTrue()
        ->and(app(UpdateNotice::class)->sendEmail())->toBeFalse();

    Mail::assertSent(UpdateAvailable::class, 1);
    Mail::assertSent(UpdateAvailable::class, fn (UpdateAvailable $mail) => $mail->hasTo($admin->email));

    offerRelease(version: '9.9.1');
    app(UpdateNotice::class)->sendEmail();
    Mail::assertSent(UpdateAvailable::class, 2);
});

it('sends no update email on the demo', function () {
    Mail::fake();
    config(['qalam.demo.enabled' => true]);
    User::factory()->role('admin')->create();
    offerRelease();

    expect(app(UpdateNotice::class)->sendEmail())->toBeFalse();
    Mail::assertNothingSent();
});
