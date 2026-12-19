<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

it('seeds the four core roles with permissions', function () {
    expect(Role::query()->pluck('name')->sort()->values()->all())->toBe(['admin', 'author', 'contributor', 'editor']);

    $author = User::factory()->role('author')->create();
    $editor = User::factory()->role('editor')->create();
    $admin = User::factory()->role('admin')->create();

    expect($author->can('posts.edit_own'))->toBeTrue()
        ->and($author->can('posts.edit_any'))->toBeFalse()
        ->and($author->can('users.manage'))->toBeFalse()
        ->and($editor->can('posts.edit_any'))->toBeTrue()
        ->and($editor->can('settings.manage'))->toBeFalse()
        ->and($admin->can('users.manage'))->toBeTrue()
        ->and($admin->can('anything.at.all'))->toBeTrue();
});

it('redirects guests to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('renders the login page in Arabic RTL by default', function () {
    $this->get('/admin/login')->assertOk()->assertSee('dir="rtl"', false);
});

it('lets an admin open the dashboard and users list', function () {
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin/users')->assertOk();
});

it('forbids authors from managing users', function () {
    $author = User::factory()->role('author')->create();

    $this->actingAs($author)->get('/admin')->assertOk();
    $this->actingAs($author)->get('/admin/users')->assertForbidden();
});

it('denies panel access to users without a role', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
});

it('uses each user\'s chosen admin language', function () {
    $admin = User::factory()->role('admin')->create(['locale' => 'en']);

    $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('dir="ltr"', false);

    $admin->update(['locale' => 'ar']);

    $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('dir="rtl"', false);
});

it('sends security headers', function () {
    $this->get('/')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('prevents an admin from deleting their own account', function () {
    $admin = User::factory()->role('admin')->create();
    $other = User::factory()->role('admin')->create();

    expect($admin->can('delete', $admin))->toBeFalse()
        ->and($admin->can('delete', $other))->toBeTrue();
});

it('translates every Filament string into Arabic', function () {
    app()->setLocale('ar');

    expect(__('filament-forms::components.select.required_description'))->toBe('اختر خياراً.')
        ->and(__('filament-tables::table.columns.editable.saved'))->toBe('تم حفظ التغيير.')
        ->and(__('filament-forms::components.select.placeholder'))->toBe('اختر');

    $flatten = function (array $lines, string $prefix = '') use (&$flatten): array {
        $keys = [];
        foreach ($lines as $key => $value) {
            $keys = array_merge($keys, is_array($value) ? $flatten($value, $prefix.$key.'.') : [$prefix.$key]);
        }

        return $keys;
    };

    foreach (glob(base_path('vendor/filament/*/resources/lang/en/*.php')) as $file) {
        $package = basename(dirname($file, 4));
        $namespace = ['filament' => 'filament-panels', 'support' => 'filament'][$package] ?? 'filament-'.$package;
        $group = basename($file, '.php');

        foreach ($flatten(require $file) as $key) {
            expect(app('translator')->hasForLocale($namespace.'::'.$group.'.'.$key, 'ar'))->toBeTrue($namespace.'::'.$group.'.'.$key);
        }
    }
});
