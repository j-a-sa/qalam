<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;

function userToken(User $user, array $abilities): string
{
    app('auth')->forgetGuards();

    return $user->createToken('test', $abilities)->plainTextToken;
}

it('shows only published authors to the public, without private fields', function () {
    $writer = User::factory()->role('author')->create(['name' => 'Writer']);
    User::factory()->role('author')->create(['name' => 'Silent']);
    Post::factory()->published()->create(['author_id' => $writer->id]);

    $this->getJson('/api/v1/users')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Writer')->assertJsonMissingPath('data.0.email');
    $this->getJson('/api/v1/users/'.$writer->slug)->assertOk();
    $this->getJson('/api/v1/users/'.User::query()->where('name', 'Silent')->value('id'))->assertNotFound();
});

it('gives managers the full list and every token its own account', function () {
    $admin = User::factory()->role('admin')->create();
    $author = User::factory()->role('author')->create();

    $this->withToken(userToken($admin, ['users:read']))->getJson('/api/v1/users?role=author')
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.email', $author->email)->assertJsonPath('data.0.roles', ['author']);
    $this->withToken(userToken($author, ['content:read']))->getJson('/api/v1/users/me')->assertJsonPath('data.email', $author->email);
    $this->withToken(userToken($author, ['users:read']))->getJson('/api/v1/users')->assertJsonPath('meta.total', 0);
});

it('creates and updates users but keeps the admin role to administrators', function () {
    $admin = User::factory()->role('admin')->create();
    $token = userToken($admin, ['users:write', 'users:read']);

    $id = $this->withToken($token)->postJson('/api/v1/users', [
        'name' => 'New Editor', 'email' => 'new-editor@example.com', 'password' => 'a-long-password-1', 'roles' => ['editor'],
    ])->assertCreated()->assertJsonPath('data.roles', ['editor'])->json('data.id');

    $this->withToken($token)->postJson('/api/v1/users', ['name' => 'x', 'email' => 'new-editor@example.com', 'password' => 'a-long-password-1'])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
    $this->withToken($token)->patchJson('/api/v1/users/'.$admin->id, ['roles' => ['editor']])->assertForbidden()->assertJsonPath('code', 'forbidden');

    config(['qalam.permissions.editor' => [...config('qalam.permissions.editor'), 'users.manage']]);
    $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    $editor = User::query()->findOrFail($id);
    $editorToken = userToken($editor, ['users:write']);
    $this->withToken($editorToken)->patchJson('/api/v1/users/'.$id, ['roles' => ['admin']])->assertForbidden();
    $this->withToken($editorToken)->patchJson('/api/v1/users/'.$admin->id, ['name' => 'Renamed'])->assertForbidden();
    expect($editor->fresh()->hasRole('admin'))->toBeFalse();

    $this->withToken(userToken($admin, ['users:write']))->deleteJson('/api/v1/users/'.$id)->assertNoContent();
    $this->withToken(userToken($admin, ['users:write']))->deleteJson('/api/v1/users/'.$admin->id)->assertForbidden();
});

it('reads public settings and lets only settings managers change the allowed ones', function () {
    app(Settings::class)->set('mail.password', 'hidden-value');
    $admin = User::factory()->role('admin')->create();
    $editor = User::factory()->role('editor')->create();

    $this->getJson('/api/v1/settings')->assertOk()->assertJsonStructure(['data' => ['name', 'url', 'default_locale', 'locales', 'settings' => ['general', 'reading']]])
        ->assertDontSee('hidden-value');

    $this->withToken(userToken($editor, ['settings:write']))->patchJson('/api/v1/settings', ['general' => ['tagline' => 'x']])->assertForbidden();
    $this->withToken(userToken($admin, ['content:write']))->patchJson('/api/v1/settings', ['general' => ['tagline' => 'x']])->assertJsonPath('code', 'missing_ability');

    $token = userToken($admin, ['settings:write']);
    $this->withToken($token)->patchJson('/api/v1/settings', ['general' => ['tagline' => 'New tagline'], 'reading' => ['posts_per_page' => 7]])
        ->assertOk()->assertJsonPath('data.settings.reading.posts_per_page', 7);
    $this->withToken($token)->patchJson('/api/v1/settings', ['mail' => ['password' => 'x']])->assertOk();
    $this->withToken($token)->patchJson('/api/v1/settings', ['general' => ['logo' => 'x']])->assertStatus(422);

    expect(qalam_setting('general.tagline'))->toBe('New tagline')
        ->and(qalam_setting('mail.password'))->toBe('hidden-value');
});

it('revokes a user API tokens when their password changes', function () {
    $user = User::factory()->role('editor')->create();
    $token = $user->createToken('test', ['content:read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/posts?status=draft')->assertOk();

    $user->update(['password' => 'a-brand-new-password-123']);
    app('auth')->forgetGuards();

    expect($user->tokens()->count())->toBe(0);
    $this->withToken($token)->getJson('/api/v1/posts?status=draft')->assertUnauthorized();
});
