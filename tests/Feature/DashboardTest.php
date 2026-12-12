<?php

use App\Filament\Support\DashboardMetrics;
use App\Filament\Widgets\QuickLinks;
use App\Filament\Widgets\RecentActivity;
use App\Filament\Widgets\RecentContent;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\WelcomeHero;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use Livewire\Livewire;

function dashboardStats(): array
{
    return collect(DashboardMetrics::all())
        ->filter(fn (array $m) => in_array($m['key'], ['posts', 'drafts', 'scheduled', 'pages'], true))
        ->mapWithKeys(fn (array $m) => [$m['label'] => (string) $m['value']])
        ->all();
}

it('shows the dashboard widgets to every role', function (string $role) {
    $this->actingAs(User::factory()->role($role)->create());

    $response = $this->get('/admin')
        ->assertOk()
        ->assertSeeLivewire(WelcomeHero::class)
        ->assertSeeLivewire(StatsOverview::class)
        ->assertSeeLivewire(RecentContent::class)
        ->assertSeeLivewire(QuickLinks::class);

    $role === 'admin' ? $response->assertSeeLivewire(RecentActivity::class) : $response->assertDontSeeLivewire(RecentActivity::class);
})->with(['admin', 'editor', 'author']);

it('greets the user and offers only the shortcuts their role allows', function () {
    $this->actingAs(User::factory()->role('admin')->create(['name' => 'سارة']));

    Livewire::test(WelcomeHero::class)
        ->assertSee('سارة')
        ->assertSee([__('dashboard.links.new_post'), __('dashboard.hero.page')]);
    Livewire::test(QuickLinks::class)
        ->assertSee([__('dashboard.tiles.media'), __('dashboard.tiles.theme'), __('dashboard.tiles.market'), __('dashboard.tiles.settings')]);

    $this->actingAs(User::factory()->role('editor')->create());
    Livewire::test(WelcomeHero::class)->assertSee([__('dashboard.links.new_post'), __('dashboard.hero.page')]);
    Livewire::test(QuickLinks::class)
        ->assertSee([__('dashboard.tiles.media'), __('dashboard.links.view_site')])
        ->assertDontSee([__('dashboard.tiles.theme'), __('dashboard.tiles.market'), __('dashboard.tiles.settings')]);

    $this->actingAs(User::factory()->role('author')->create());
    Livewire::test(WelcomeHero::class)
        ->assertSee(__('dashboard.links.new_post'))
        ->assertDontSee(__('dashboard.hero.page'));
    Livewire::test(QuickLinks::class)
        ->assertSee(__('dashboard.links.view_site'))
        ->assertDontSee([__('dashboard.tiles.theme'), __('dashboard.tiles.market'), __('dashboard.tiles.settings')]);
});

it('counts posts by status, ignoring trashed ones and pages', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Post::factory()->count(3)->create(['status' => Post::PUBLISHED]);
    Post::factory()->count(2)->create(['status' => Post::DRAFT]);
    Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addDay()]);
    Post::factory()->create(['status' => Post::PUBLISHED])->delete();
    Post::factory()->create(['type' => Post::TYPE_PAGE, 'status' => Post::PUBLISHED]);

    expect(dashboardStats())->toEqual([
        __('dashboard.stats.published') => '3',
        __('dashboard.stats.drafts') => '2',
        __('dashboard.stats.scheduled') => '1',
        __('dashboard.stats.pages') => '1',
    ]);

    Livewire::test(StatsOverview::class)
        ->assertSee([__('dashboard.stats.published'), __('dashboard.stats.drafts'), __('dashboard.stats.scheduled'), __('dashboard.stats.pages')])
        ->assertSeeHtml('<polyline');
});

it('counts and lists only an author\'s own posts, and no pages', function () {
    $author = User::factory()->role('author')->create();
    $mine = Post::factory()->create(['author_id' => $author->id, 'status' => Post::DRAFT, 'title' => 'مقالتي أنا']);
    Post::factory()->count(2)->create(['status' => Post::DRAFT, 'title' => 'مقالة كاتب آخر']);
    Post::factory()->create(['type' => Post::TYPE_PAGE, 'title' => 'صفحة الموقع']);

    $this->actingAs($author);

    $stats = dashboardStats();

    expect($stats[__('dashboard.stats.drafts')])->toBe('1')
        ->and($stats)->not->toHaveKey(__('dashboard.stats.pages'));

    Livewire::test(RecentContent::class)
        ->assertSee($mine->title)
        ->assertDontSee(['مقالة كاتب آخر', 'صفحة الموقع']);
});

it('lists recent posts and pages for editors, newest first, without trashed ones', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    Post::factory()->create(['title' => 'الأقدم', 'updated_at' => now()->subDays(3)]);
    Post::factory()->create(['type' => Post::TYPE_PAGE, 'title' => 'صفحة الأمس', 'updated_at' => now()->subDay()]);
    Post::factory()->create(['title' => 'الأحدث', 'updated_at' => now()]);
    Post::factory()->create(['title' => 'في سلة المحذوفات'])->delete();

    Livewire::test(RecentContent::class)
        ->assertSeeInOrder(['الأحدث', 'صفحة الأمس', 'الأقدم'])
        ->assertSee(__('content.pages.singular'))
        ->assertDontSee('في سلة المحذوفات');
});

it('shows an empty state when there is no content yet', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(RecentContent::class)->assertSee(__('dashboard.recent.empty'));
    Livewire::test(WelcomeHero::class)->assertSee(__('dashboard.lead'));
});

it('takes metrics and the welcome line from plugins', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Hooks::filter('dashboard.metrics', fn (array $metrics) => [...$metrics, [
        'key' => 'messages', 'label' => 'رسائل النماذج', 'icon' => 'heroicon-o-envelope', 'sort' => 40,
        'value' => 7, 'series' => [1, 2, 0, 3, 4, 7], 'delta' => 3, 'url' => '/admin',
        'attention' => ['count' => 2, 'text' => '2 رسائل جديدة', 'tone' => 'tint'],
    ], ['broken'], ['key' => 'no-label']]);
    Hooks::filter('dashboard.actions', fn (array $actions) => [...$actions, ['label' => 'فاتورة', 'url' => '/admin', 'icon' => 'heroicon-o-receipt-percent', 'sort' => 30]]);

    expect(array_column(DashboardMetrics::cards(), 'key'))->toBe(['posts', 'messages', 'drafts', 'scheduled']);

    Livewire::test(StatsOverview::class)->assertSee(['رسائل النماذج', __('dashboard.delta.up', ['count' => 3])]);
    Livewire::test(WelcomeHero::class)
        ->assertSee([__('dashboard.hero.you_have'), '2 رسائل جديدة', 'فاتورة'])
        ->assertSeeInOrder([__('dashboard.hero.page'), 'فاتورة', __('dashboard.links.new_post')]);
});

it('lists recent sign-ins and edits from the audit log', function () {
    $admin = User::factory()->role('admin')->create(['name' => 'مدير الموقع']);
    $this->actingAs($admin);

    \App\Models\ActivityLog::record('page.updated', 'page:1 من نحن');

    Livewire::test(RecentActivity::class)->assertSee(['مدير الموقع', 'من نحن']);
});
