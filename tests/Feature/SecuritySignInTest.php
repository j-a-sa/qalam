<?php

use App\Core\Security\KnownDevices;
use App\Core\Security\LoginThrottle;
use App\Core\Security\Passkeys;
use App\Core\Security\PasswordPolicy;
use App\Core\Security\SecurityConfig;
use App\Core\Security\UserSessions;
use App\Filament\Pages\AccountSecurity;
use App\Models\ActivityLog;
use App\Models\User;
use App\Providers\SecurityServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function sentMails(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
}

beforeEach(function () {
    config(['mail.default' => 'array']);
});

it('locks an email and address out after repeated wrong passwords, doubles each new lockout and emails administrators', function () {
    SecurityConfig::save(['max_attempts' => 3, 'lockout_minutes' => 10]);
    User::factory()->role('admin')->create(['email' => 'boss@example.com', 'password' => 'right-password-1']);
    $wrong = ['email' => 'Boss@Example.com ', 'password' => 'wrong'];
    $right = ['email' => 'boss@example.com', 'password' => 'right-password-1'];

    foreach (range(1, 3) as $i) {
        expect(Auth::attempt($wrong))->toBeFalse();
    }

    expect(fn () => Auth::attempt($right))->toThrow(ValidationException::class);
    expect(ActivityLog::query()->where('action', 'auth.login_failed')->count())->toBe(3)
        ->and(ActivityLog::query()->where('action', 'auth.lockout')->first()?->properties)->toMatchArray(['email' => 'boss@example.com', 'scope' => 'pair'])
        ->and(sentMails())->toHaveCount(1)
        ->and(collect(sentMails()[0]->getOriginalMessage()->getTo())->map->getAddress()->all())->toBe(['boss@example.com']);

    $this->travel(11)->minutes();
    expect(Auth::attempt($right))->toBeTrue();
    Auth::logout();

    foreach (range(1, 3) as $i) {
        expect(Auth::attempt($wrong))->toBeFalse();
    }

    $this->travel(11)->minutes();
    expect(fn () => Auth::attempt($right))->toThrow(ValidationException::class);

    $this->travel(10)->minutes();
    expect(Auth::attempt($right))->toBeTrue();
});

it('limits one address across many emails, and one account across many addresses', function () {
    SecurityConfig::save(['max_attempts' => 2, 'notify_lockout' => false]);

    foreach (range(1, 8) as $i) {
        Auth::attempt(['email' => "guess{$i}@example.com", 'password' => 'x']);
    }

    expect(LoginThrottle::lockedUntil('someone-else@example.com', request()->ip()))->not->toBeNull()
        ->and(LoginThrottle::lockedUntil('someone-else@example.com', '198.51.100.9'))->toBeNull();

    foreach (range(1, 20) as $i) {
        request()->server->set('REMOTE_ADDR', '203.0.113.'.$i);
        Auth::attempt(['email' => 'target@example.com', 'password' => 'x']);
    }

    expect(LoginThrottle::lockedUntil('target@example.com', '192.0.2.200'))->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'auth.lockout')->get()->pluck('properties.scope')->unique()->all())->toContain('ip', 'account')
        ->and(sentMails())->toBe([]);

    LoginThrottle::unlock('target@example.com');
    expect(LoginThrottle::lockedUntil('target@example.com', '192.0.2.200'))->toBeNull();
});

it('emails a user who signs in from a new device, but not from a known one', function () {
    $user = User::factory()->role('editor')->create(['email' => 'ed@example.com']);

    Auth::login($user);
    $token = Cookie::queued(KnownDevices::COOKIE)?->getValue();
    expect($token)->toBeString()->and(sentMails())->toBe([])->and(KnownDevices::forUser($user))->toHaveCount(1);

    Cookie::unqueue(KnownDevices::COOKIE);
    request()->cookies->set(KnownDevices::COOKIE, $token);
    Auth::login($user);
    expect(sentMails())->toBe([])->and(KnownDevices::forUser($user))->toHaveCount(1);

    request()->cookies->remove(KnownDevices::COOKIE);
    Auth::login($user);
    expect(sentMails())->toHaveCount(1)
        ->and(collect(sentMails()[0]->getOriginalMessage()->getTo())->map->getAddress()->all())->toBe(['ed@example.com'])
        ->and(KnownDevices::forUser($user))->toHaveCount(2);

    SecurityConfig::save(['new_device_mail' => false]);
    Auth::login($user);
    expect(sentMails())->toHaveCount(1);

    $id = (int) KnownDevices::forUser($user)[0]['id'];
    expect(KnownDevices::forget(User::factory()->create(), $id))->toBeFalse()
        ->and(KnownDevices::forget($user, $id))->toBeTrue();
});

it('gives eight one-time recovery codes that are stored only as hashes', function () {
    $user = User::factory()->role('admin')->create();
    $codes = Passkeys::newRecoveryCodes($user);

    expect($codes)->toHaveCount(Passkeys::RECOVERY_CODES)->each->toMatch('/^[0-9a-f]{5}-[0-9a-f]{5}$/')
        ->and(Passkeys::hasRecoveryCodes($user->fresh()))->toBeTrue()
        ->and(decrypt($user->fresh()->getAttribute('passkey_recovery_codes')))->not->toContain($codes[0]);

    expect(Passkeys::useRecoveryCode($user->fresh(), ' '.strtoupper($codes[0]).' '))->toBeTrue()
        ->and(Passkeys::useRecoveryCode($user->fresh(), $codes[0]))->toBeFalse()
        ->and(Passkeys::useRecoveryCode($user->fresh(), 'abcde-12345'))->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'auth.passkey_recovery_code_used')->first()?->properties)->toBe(['remaining' => 7]);

    Passkeys::newRecoveryCodes($user->fresh());
    expect(Passkeys::useRecoveryCode($user->fresh(), $codes[1]))->toBeFalse();
});

it('answers passkey sign-in only while passkeys are on, and records a failed one', function () {
    $this->postJson('/qalam/passkeys/login/options')->assertOk()->assertJsonStructure(['publicKey' => ['challenge']]);
    $this->postJson('/qalam/passkeys/register/options')->assertUnauthorized();

    $this->postJson('/qalam/passkeys/login', ['response' => ['id' => 'abc', 'clientDataJSON' => 'e30', 'authenticatorData' => 'AA', 'signature' => 'AA']])->assertStatus(422);
    expect(ActivityLog::query()->where('action', 'auth.passkey_failed')->exists())->toBeTrue()
        ->and(Auth::check())->toBeFalse();

    SecurityConfig::save(['passkeys' => false]);
    $this->postJson('/qalam/passkeys/login/options')->assertNotFound();
});

it('lists the account sessions and devices, and signs the other sessions out', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->role('author')->create();
    $other = User::factory()->role('author')->create();
    $this->actingAs($user);
    $row = fn (string $id, User $owner) => ['id' => $id, 'user_id' => $owner->id, 'ip_address' => '198.51.100.4', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Firefox/130.0', 'payload' => '', 'last_activity' => now()->getTimestamp()];
    DB::table('sessions')->insert([$row('first-other', $user), $row('second-other', $user), $row('not-mine', $other)]);

    expect(UserSessions::available())->toBeTrue()
        ->and(collect(UserSessions::forUser($user))->pluck('id')->sort()->values()->all())->toBe(['first-other', 'second-other'])
        ->and(UserSessions::end($user, 'not-mine'))->toBeFalse();

    $before = $user->fresh()->remember_token;
    Livewire::test(AccountSecurity::class)->call('endSession', 'first-other')->assertHasNoErrors();
    expect(DB::table('sessions')->where('id', 'first-other')->exists())->toBeFalse();

    Livewire::test(AccountSecurity::class)->call('endOtherSessions');
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', 'not-mine')->exists())->toBeTrue()
        ->and($user->fresh()->remember_token)->not->toBe($before)
        ->and(ActivityLog::query()->where('action', 'auth.session_ended')->exists())->toBeTrue();

    $this->get('/admin/account-security')->assertOk();
});

it('applies the password length, and asks for letters and numbers', function () {
    $passes = fn (string $password) => Validator::make(['p' => $password], ['p' => [Password::defaults()]])->passes();

    expect($passes('abcdefgh12'))->toBeTrue()
        ->and($passes('abcdefg12'))->toBeFalse()
        ->and($passes('abcdefghijkl'))->toBeFalse()
        ->and($passes('123456789012'))->toBeFalse();

    SecurityConfig::save(['password_min' => 14]);
    expect($passes('abcdefgh12'))->toBeFalse()->and($passes('abcdefghijkl12'))->toBeTrue();

    expect(Validator::make(['p' => 'abcdefgh12'], ['p' => [PasswordPolicy::install()]])->passes())->toBeTrue();
});

it('requires two-factor sign-in for the chosen roles only', function () {
    $admin = User::factory()->role('admin')->create();
    $editor = User::factory()->role('editor')->create();

    expect(SecurityServiceProvider::roleRequiresMfa($admin))->toBeFalse();

    SecurityConfig::save(['mfa_roles' => ['admin', 'not-a-role']]);
    expect(SecurityConfig::get('mfa_roles'))->toBe(['admin'])
        ->and(SecurityServiceProvider::roleRequiresMfa($admin))->toBeTrue()
        ->and(SecurityServiceProvider::roleRequiresMfa($editor))->toBeFalse();

    $this->actingAs($editor)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin')->assertRedirect();
});

it('asks for the password again before adding a passkey or making new recovery codes', function () {
    $user = User::factory()->role('admin')->create();
    Passkeys::newRecoveryCodes($user);
    \App\Models\Passkey::query()->forceCreate(['user_id' => $user->getKey(), 'name' => 'Laptop', 'credential_hash' => hash('sha256', 'cred-1'), 'credential_id' => 'cred-1', 'public_key' => 'key', 'sign_count' => 0]);
    $this->actingAs($user);

    $this->postJson('/qalam/passkeys/register/options')->assertForbidden();
    Livewire::test(\App\Filament\Pages\AccountSecurity::class)->call('newRecoveryCodes')->assertForbidden();

    Livewire::test(\App\Filament\Pages\AccountSecurity::class)
        ->set('confirmPassword', 'not-my-password')->call('confirmPassword')
        ->assertHasErrors('confirmPassword')->assertSet('confirmPassword', '');
    expect(\App\Core\Security\PasswordConfirmation::confirmed())->toBeFalse();

    Livewire::test(\App\Filament\Pages\AccountSecurity::class)
        ->set('confirmPassword', 'password')->call('confirmPassword')->assertHasNoErrors()
        ->call('newRecoveryCodes')->assertCount('recoveryCodes', Passkeys::RECOVERY_CODES);
    $this->postJson('/qalam/passkeys/register/options')->assertOk()->assertJsonStructure(['publicKey' => ['challenge']]);

    $this->travel(16)->minutes();
    $this->postJson('/qalam/passkeys/register/options')->assertForbidden();
});

it('stops guessing the password after five wrong tries', function () {
    $user = User::factory()->role('admin')->create();
    $this->actingAs($user);

    foreach (range(1, 5) as $i) {
        expect(\App\Core\Security\PasswordConfirmation::confirm($user, 'wrong-'.$i))->toBeFalse();
    }

    expect(\App\Core\Security\PasswordConfirmation::confirm($user, 'password'))->toBeFalse();
});
