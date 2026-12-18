<?php

use App\Core\Privacy\PersonalData;
use App\Filament\Pages\MaintenanceTools\PersonalData as PersonalDataPage;
use App\Models\ActivityLog;
use App\Models\User;
use App\Plugins\Hooks;
use Livewire\Livewire;

it('exports the account and activity of an email and erases what it may', function () {
    $user = User::factory()->create(['name' => 'سارة', 'email' => 'sara@example.com']);
    $other = User::factory()->create(['email' => 'other@example.com']);
    ActivityLog::query()->create(['user_id' => $user->id, 'action' => 'auth.login', 'ip' => '10.0.0.1', 'user_agent' => 'UA', 'created_at' => now()]);
    $theirs = ActivityLog::query()->create(['user_id' => $other->id, 'action' => 'auth.login', 'ip' => '10.0.0.2', 'user_agent' => 'UA', 'created_at' => now()]);

    expect(PersonalData::normalize('not-an-email'))->toBeNull()
        ->and(fn () => PersonalData::export('nope'))->toThrow(InvalidArgumentException::class);

    $export = PersonalData::export('SARA@example.com');

    expect($export['email'])->toBe('sara@example.com')
        ->and($export['groups']['account']['items'][0])->toMatchArray(['name' => 'سارة', 'email' => 'sara@example.com'])
        ->and($export['groups']['account']['items'][0])->not->toHaveKeys(['password', 'remember_token'])
        ->and($export['groups']['activity']['items'][0])->toMatchArray(['action' => 'auth.login', 'ip' => '10.0.0.1']);

    $summary = PersonalData::erase('sara@example.com');

    expect($summary['account'])->toMatchArray(['erased' => 0, 'kept' => 1, 'reason' => __('privacy.sources.account_kept')])
        ->and($summary['activity'])->toMatchArray(['erased' => 1, 'kept' => 0])
        ->and(ActivityLog::query()->where('user_id', $user->id)->value('ip'))->toBeNull()
        ->and($theirs->fresh()->ip)->toBe('10.0.0.2')
        ->and(User::query()->whereKey($user->id)->exists())->toBeTrue();
});

it('ignores sources with an unsafe email column', function () {
    Hooks::filter('privacy.personal_data', fn (array $s) => $s + ['bad' => ['model' => User::class, 'email' => 'email) or (1=1', 'erase' => 'delete']]);

    expect(PersonalData::sources())->not->toHaveKey('bad');
});

it('lets only administrators find, export and erase personal data from the page', function () {
    $admin = User::factory()->role('admin')->create();
    User::factory()->create(['email' => 'sara@example.com']);

    $this->actingAs($admin)->get(PersonalDataPage::getUrl())->assertOk()->assertSee(__('privacy.heading'));

    Livewire::test(PersonalDataPage::class)
        ->set('email', 'bad')->call('search')->assertHasErrors('email')
        ->set('email', 'sara@example.com')->call('search')->assertHasNoErrors()
        ->assertSet('found.account.count', 1)
        ->call('download')->assertFileDownloaded()
        ->call('erase')->assertSet('erased.account.kept', 1);

    expect(ActivityLog::query()->where('action', 'privacy.export')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'privacy.erase')->value('properties'))->toBe(['erased' => 0, 'kept' => 1]);

    $this->actingAs(User::factory()->role('editor')->create());
    expect(PersonalDataPage::canAccess())->toBeFalse();
});
