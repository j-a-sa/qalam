<?php

use App\Core\Settings\Settings;
use App\Core\Users\Registration;
use App\Filament\Auth\Register;
use App\Filament\Pages\SiteSettings;
use App\Models\Post;
use App\Models\User;
use Filament\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function allowSignUp(string $role = 'contributor'): void
{
    app(Settings::class)->setMany(['users.registration' => true, 'users.default_role' => $role]);
}

it('keeps sign-up closed until an administrator turns it on', function () {
    $this->get('/admin/register')->assertNotFound();
    $this->get('/admin/login')->assertOk()->assertDontSee('/admin/register');

    allowSignUp();

    $this->get('/admin/register')->assertOk();
    $this->get('/admin/login')->assertOk()->assertSee('/admin/register');
});

it('creates a contributor who must confirm their email before getting in', function () {
    Notification::fake();
    allowSignUp();

    Livewire::test(Register::class)
        ->fillForm(['name' => 'Sara', 'email' => 'sara@example.com', 'password' => 'a-long-password-1', 'passwordConfirmation' => 'a-long-password-1'])
        ->call('register')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'sara@example.com')->firstOrFail();

    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->getRoleNames()->all())->toBe(['contributor']);

    Notification::assertSentTo($user, VerifyEmail::class);

    $this->actingAs($user)->get('/admin')->assertRedirect('/admin/email-verification/prompt');

    $user->markEmailAsVerified();
    $this->actingAs($user->fresh())->get('/admin')->assertOk();
});

it('refuses a sign-up sent after sign-up was turned off', function () {
    allowSignUp();
    $page = Livewire::test(Register::class)
        ->fillForm(['name' => 'Late', 'email' => 'late@example.com', 'password' => 'a-long-password-1', 'passwordConfirmation' => 'a-long-password-1']);

    app(Settings::class)->set('users.registration', false);

    $page->call('register')->assertStatus(404);

    expect(User::query()->where('email', 'late@example.com')->exists())->toBeFalse();
});

it('never offers a role that can run the site, even when one is stored', function () {
    expect(array_keys(Registration::roles()))->toContain('contributor', 'author', 'editor')->not->toContain('admin');

    allowSignUp('admin');

    expect(Registration::defaultRole())->toBe('contributor');

    allowSignUp();
    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(SiteSettings::class)
        ->set('data.users.registration', true)
        ->set('data.users.default_role', 'admin')
        ->call('save')
        ->assertHasErrors(['data.users.default_role']);

    expect(app(Settings::class)->get('users.default_role'))->toBe('contributor');

    Livewire::test(SiteSettings::class)
        ->set('data.users.registration', true)
        ->set('data.users.default_role', 'author')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(Settings::class)->get('users.default_role'))->toBe('author')
        ->and(Registration::enabled())->toBeTrue();
});

it('treats accounts made by administrators, the installer or the command line as verified', function () {
    $user = User::query()->create(['name' => 'Staff', 'email' => 'staff@example.com', 'password' => 'secret-password']);

    expect($user->hasVerifiedEmail())->toBeTrue();
});

it('lets a contributor write drafts but not publish them', function () {
    $contributor = User::factory()->role('contributor')->create();
    $post = Post::factory()->create(['author_id' => $contributor->id, 'status' => Post::DRAFT]);

    expect($contributor->can('update', $post))->toBeTrue()
        ->and($contributor->can('publish', $post))->toBeFalse()
        ->and($contributor->can('create', Post::class))->toBeTrue();
});
