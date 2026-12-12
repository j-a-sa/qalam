<?php

use App\Core\Customers\Directory;
use App\Filament\Pages\Customers;
use App\Models\User;
use App\Plugins\Hooks;
use Livewire\Livewire;

it('merges contacts from every plugin into one customer per email or phone', function () {
    Hooks::filter('customers.records', fn (array $rows) => array_merge($rows, [
        ['name' => 'سارة', 'phone' => '0551234567', 'source' => 'Store', 'at' => 100, 'amount' => 5000],
        ['name' => 'Sara Ahmed', 'email' => 'SARA@example.com', 'phone' => '+966 55 123 4567', 'source' => 'Bookings', 'at' => 200],
        ['name' => 'سارة أحمد', 'email' => 'sara@example.com', 'source' => 'Store', 'at' => 300, 'amount' => 2500],
        ['name' => 'Omar', 'email' => 'omar@example.com', 'source' => 'Forms', 'at' => 150],
        ['name' => 'No contact', 'source' => 'Forms', 'at' => 400],
    ]));

    $all = Directory::all();
    $sara = $all['e:sara@example.com'];

    expect($all)->toHaveCount(2)
        ->and($sara['name'])->toBe('سارة أحمد')
        ->and($sara['phone'])->toBe('0551234567')
        ->and($sara['sources'])->toBe(['Store' => 2, 'Bookings' => 1])
        ->and($sara['amount'])->toBe(7500)
        ->and([$sara['first_at'], $sara['last_at']])->toBe([100, 300]);
});

it('shows the customers list only to people who manage customers, when a plugin adds them', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    expect(Customers::canAccess())->toBeFalse();

    Hooks::filter('customers.sources', fn (array $s) => $s + ['test' => true]);
    Hooks::filter('customers.records', fn (array $rows) => array_merge($rows, [['name' => 'ليلى', 'email' => 'layla@example.com', 'source' => 'Test', 'at' => time()]]));

    Livewire::test(Customers::class)->assertOk()->assertSee('ليلى')->assertSee('layla@example.com')
        ->set('tableSearch', 'nobody')->assertDontSee('ليلى');

    $this->actingAs(User::factory()->role('editor')->create());
    expect(Customers::canAccess())->toBeFalse();
});

it('lets admins create roles with chosen permissions that users then get', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\App\Filament\Resources\Roles\Pages\CreateRole::class)
        ->fillForm(['name' => 'sales_staff', 'label_ar' => 'موظف مبيعات', 'label_en' => 'Sales staff', 'perm_general' => ['access admin'], 'perm_pages' => ['pages.manage']])
        ->call('create')->assertHasNoFormErrors();

    $role = Spatie\Permission\Models\Role::findByName('sales_staff', 'web');
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['access admin', 'pages.manage'])
        ->and(App\Core\Users\Roles::label('sales_staff', 'ar'))->toBe('موظف مبيعات');

    Spatie\Permission\Models\Permission::findByName('access admin', 'web')->delete();
    Spatie\Permission\Models\Permission::create(['name' => 'access admin', 'guard_name' => 'web']);
    expect(array_key_first(App\Core\Users\Roles::permissionGroups()))->toBe('general');
    Spatie\Permission\Models\Role::findByName('sales_staff', 'web')->givePermissionTo('access admin');

    $staff = User::factory()->create();
    $staff->assignRole('sales_staff');
    expect($staff->fresh()->can('pages.manage'))->toBeTrue()->and($staff->can('settings.manage'))->toBeFalse();

    Livewire::test(\App\Filament\Resources\Roles\Pages\EditRole::class, ['record' => Spatie\Permission\Models\Role::findByName('editor', 'web')->id])
        ->assertFormSet(['name' => 'editor'])->fillForm(['perm_menus' => []])->call('save')->assertHasNoFormErrors();
    expect(Spatie\Permission\Models\Role::findByName('editor', 'web')->hasPermissionTo('menus.manage'))->toBeFalse();

    $this->get(\App\Filament\Resources\Roles\RoleResource::getUrl('edit', ['record' => Spatie\Permission\Models\Role::findByName('admin', 'web')->id]))->assertForbidden();
});

it('offers delete only on custom roles nobody has', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $free = Spatie\Permission\Models\Role::create(['name' => 'temp_staff', 'guard_name' => 'web']);
    $taken = Spatie\Permission\Models\Role::create(['name' => 'busy_staff', 'guard_name' => 'web']);
    User::factory()->create()->assignRole('busy_staff');
    $delete = fn ($role) => Filament\Actions\Testing\TestAction::make('delete')->table($role);
    $list = Livewire::test(\App\Filament\Resources\Roles\Pages\ListRoles::class);

    foreach (['admin', 'editor', 'author'] as $name) {
        $list->assertActionHidden($delete(Spatie\Permission\Models\Role::findByName($name, 'web')));
    }

    $list->assertActionHidden($delete($taken))->assertActionVisible($delete($free))->callAction($delete($free));

    expect(Spatie\Permission\Models\Role::query()->pluck('name')->all())->not->toContain('temp_staff')->toContain('editor', 'busy_staff');
});

it('keeps the roles editor away from everyone but admins', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    $this->get(\App\Filament\Resources\Roles\RoleResource::getUrl())->assertForbidden();
});

it('sorts media into folders, filters by folder with its subfolders and moves files in bulk', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $make = fn (string $name, ?string $folder) => App\Models\Media::query()->create(['disk' => 'uploads', 'path' => '2026/12/'.$name, 'filename' => $name, 'original_name' => $name, 'mime' => 'image/jpeg', 'size' => 10, 'folder' => $folder]);
    $shoe = $make('shoe.jpg', 'منتجات/أحذية');
    $bag = $make('bag.jpg', 'منتجات');
    $logo = $make('logo.jpg', null);

    expect(App\Models\Media::folderName('  منتجات // أحذية '))->toBe('منتجات/أحذية')
        ->and(App\Models\Media::folderName(' / '))->toBeNull();

    Livewire::test(App\Filament\Resources\Media\Pages\ListMedia::class)
        ->filterTable('folder', 'منتجات')->assertCanSeeTableRecords([$shoe, $bag])->assertCanNotSeeTableRecords([$logo])
        ->filterTable('folder', '__none')->assertCanSeeTableRecords([$logo])->assertCanNotSeeTableRecords([$shoe])
        ->resetTableFilters()
        ->callTableBulkAction('moveToFolder', [$logo, $bag], ['folder' => 'شعارات'])->assertHasNoTableBulkActionErrors();

    expect($logo->fresh()->folder)->toBe('شعارات')->and($bag->fresh()->folder)->toBe('شعارات')->and($shoe->fresh()->folder)->toBe('منتجات/أحذية');
});
