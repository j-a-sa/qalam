<?php

use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Installer\Installer;
use App\Models\Menu;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('updates the browser tab title after a save', function () {
    $admin = User::factory()->role('admin')->create();
    $post = Post::factory()->create(['author_id' => $admin->id, 'title' => 'Old title']);
    $this->actingAs($admin);

    $component = Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['title' => 'New title'])
        ->call('save')
        ->assertHasNoFormErrors();

    $scripts = collect($component->effects['xjs'] ?? [])->pluck('expression');

    expect($scripts->contains(fn (string $js) => str_starts_with($js, 'document.title = ') && str_contains($js, 'New title')))->toBeTrue();
});

it('shows the author address left to right in the user form and picks roles with checkboxes', function () {
    app()->setLocale('ar');
    $html = $this->actingAs(User::factory()->role('admin')->create())->get('/admin/users/create')->assertOk()->getContent();

    expect($html)->toContain('<bdi dir="ltr">/'.\App\Content\Permalinks::base('author').'/الرابط</bdi>')
        ->toContain('type="checkbox"')
        ->not->toContain('/author/address');
});

it('creates a user with two roles from the checkbox list', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $editor = Role::findByName('editor');
    $author = Role::findByName('author');

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Two Roles', 'email' => 'two-roles@example.com', 'locale' => 'ar', 'password' => 'secret-pass-123', 'roles' => [(string) $editor->id, (string) $author->id]])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->where('email', 'two-roles@example.com')->first()->getRoleNames()->sort()->values()->all())->toBe(['author', 'editor']);
});

it('gives a new site a primary menu with a Home link, once', function () {
    Installer::createDefaultMenu('ar');
    Installer::createDefaultMenu('ar');

    $menus = Menu::query()->where('location', 'primary')->where('locale', 'ar')->get();

    expect($menus)->toHaveCount(1)
        ->and($menus->first()->name)->toBe('القائمة الرئيسية')
        ->and($menus->first()->items()->pluck('label', 'url')->all())->toBe(['/' => 'الرئيسية']);

    $this->get('/')->assertOk()->assertSee('الرئيسية');
});

it('shows progress while a plugin change runs and loads the dashboard cards with the page', function () {
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/plugins')->assertOk()->assertSee(__('plugins.working'));

    $dashboard = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

    foreach ([\App\Filament\Widgets\StatsOverview::class, \App\Filament\Widgets\RecentContent::class, \App\Filament\Widgets\RecentActivity::class] as $widget) {
        expect((new ReflectionProperty($widget, 'isLazy'))->getValue())->toBeFalse();
    }

    expect($dashboard)->not->toContain('x-intersect="$wire.__lazyLoad');
});

it('tells Windows installs to run schedule:work and others to add a cron job', function () {
    $html = view('installer.done', ['step' => 4, 'adminUrl' => url('/admin'), 'errors' => new Illuminate\Support\ViewErrorBag])->render();

    PHP_OS_FAMILY === 'Windows'
        ? expect($html)->toContain('schedule:work')->not->toContain('/dev/null')
        : expect($html)->toContain('schedule:run >> /dev/null');
});

it('keeps the footer at the bottom of short pages in the default theme', function () {
    $css = (string) file_get_contents(base_path('themes/qalam-default/assets/style.css'));

    expect($css)->toContain('.q-body{min-height:100vh;min-height:100dvh;display:flex;flex-direction:column}')
        ->toContain('flex:1 0 auto}');
});
