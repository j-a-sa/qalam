<?php

use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use App\Core\Customers\Directory;
use App\Demo\DemoGuard;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\VersionConstraint;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

it('never stores the empty body of a HEAD request in the page cache', function () {
    $cache = app(PageCache::class);
    $cache->flush();
    $dir = PageCacheServer::directory(base_path());
    Post::factory()->page()->published()->create(['title' => 'من نحن', 'slug' => 'about']);

    $this->call('HEAD', '/about')->assertOk();
    expect(is_dir($dir) ? File::allFiles($dir) : [])->toBe([]);

    $this->get('/about')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');
    $pages = collect(File::allFiles($dir))->filter(fn ($f) => $f->getExtension() === 'html')->values();
    expect($pages)->toHaveCount(1)
        ->and(filesize($pages[0]->getPathname()))->toBeGreaterThan(0);

    $cache->flush();
    @unlink($dir.'.generation');
});

it('keeps the admin role for admins: managing users cannot grant it, take over or delete an admin', function () {
    $admin = User::factory()->role('admin')->create();
    $staff = User::factory()->role('editor')->create();
    Role::findByName('editor', 'web')->givePermissionTo('users.manage');
    $adminRole = Role::findByName('admin', 'web');
    $editorRole = Role::findByName('editor', 'web');
    $staff = $staff->fresh();

    expect(DemoGuard::guardRoles($staff, $staff, [$editorRole->id, $adminRole->id]))->toBe([$editorRole->id])
        ->and(DemoGuard::scopeAssignableRoles(Role::query(), $staff)->pluck('name')->all())->not->toContain('admin')
        ->and($staff->can('update', $admin))->toBeFalse()
        ->and($staff->can('delete', $admin))->toBeFalse()
        ->and($staff->can('update', $staff))->toBeTrue()
        ->and($admin->can('update', $staff))->toBeTrue();

    // The last admin cannot drop their own admin role; with a second admin they can.
    expect(DemoGuard::guardRoles($admin, $admin, [$editorRole->id]))->toContain($adminRole->id);
    User::factory()->role('admin')->create();
    expect(DemoGuard::guardRoles($admin, $admin, [$editorRole->id]))->toBe([$editorRole->id]);
});

it('compares short versions as their full form', function (string $version, string $constraint, bool $ok) {
    expect(VersionConstraint::satisfies($version, $constraint))->toBe($ok);
})->with([
    ['1.2.0', '<=1.2', true],
    ['1.2.0', '=1.2', true],
    ['0.4', '>=0.4.0', true],
    ['1.2.1', '<=1.2', false],
    ['0.4.11', '^0.4', true],
    ['0.5.0', '^0.4', false],
]);

it('schedules a post saved as published with a future date', function () {
    $post = Post::factory()->published()->create(['published_at' => now()->addDay()]);

    expect($post->fresh()->status)->toBe(Post::SCHEDULED);
});

it('keeps one customer when a phone-only record follows one with email and phone', function () {
    Hooks::filter('customers.records', fn (array $rows) => [...$rows,
        ['email' => 'a@example.com', 'phone' => '0551234567', 'name' => 'سارة', 'source' => 'store', 'at' => 1],
        ['phone' => '+966551234567', 'name' => 'سارة', 'source' => 'bookings', 'at' => 2],
    ]);

    $customers = Directory::all();

    expect($customers)->toHaveCount(1)
        ->and(array_values($customers)[0]['sources'])->toBe(['store' => 1, 'bookings' => 1]);
});

it('sends the site security headers on page cache hits too', function () {
    $cache = app(PageCache::class);
    $cache->flush();
    Post::factory()->page()->published()->create(['title' => 'من نحن', 'slug' => 'about']);
    app(\Illuminate\Contracts\Http\Kernel::class)->pushMiddleware(AuditRun7HeadersProbe::class);

    $this->get('/about')->assertOk()->assertHeader('X-Qalam-Cache', 'MISS');
    $saved = json_decode((string) file_get_contents(PageCacheServer::headersPath(base_path())), true);

    expect($saved['headers']['Content-Security-Policy'] ?? null)->toBe("default-src 'self'")
        ->and($saved['headers']['Strict-Transport-Security'] ?? null)->toBe('max-age=31536000');

    $cache->flush();
    @unlink(PageCacheServer::headersPath(base_path()));
    @unlink(PageCacheServer::directory(base_path()).'.generation');
});

class AuditRun7HeadersProbe
{
    public function handle($request, \Closure $next)
    {
        $response = $next($request);
        $response->headers->set('Content-Security-Policy', "default-src 'self'");
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000');

        return $response;
    }
}

it('does not let a user manager hand out or take away a role stronger than their own', function () {
    $staff = User::factory()->role('editor')->create();
    Role::findByName('editor', 'web')->givePermissionTo('users.manage');
    $strong = Role::create(['name' => 'site-owner', 'guard_name' => 'web']);
    $strong->givePermissionTo(['users.manage', 'plugins.manage']);
    $editorRole = Role::findByName('editor', 'web');
    $staff = $staff->fresh();
    $owner = User::factory()->create();
    $owner->assignRole($strong);

    expect(DemoGuard::guardRoles($staff, $staff, [$editorRole->id, $strong->id]))->toBe([$editorRole->id])
        ->and(DemoGuard::guardRoles($staff, $owner, []))->toBe([$strong->id])
        ->and(DemoGuard::scopeAssignableRoles(Role::query(), $staff)->pluck('name')->all())->not->toContain('site-owner')->toContain('editor');

    $this->withToken($staff->createToken('t', ['users:write'])->plainTextToken)
        ->patchJson('/api/v1/users/'.$staff->id, ['roles' => ['editor', 'site-owner']])
        ->assertForbidden();

    expect($staff->fresh()->hasRole('site-owner'))->toBeFalse();
});
