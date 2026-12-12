<?php

use App\Core\Cache\PageCache;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(PageCache::class)->flush();
});

afterEach(fn () => app(PageCache::class)->flush());

function menuWithItems(): array
{
    $published = Post::factory()->page()->published()->create(['title' => 'صفحة منشورة', 'slug' => null]);
    $draft = Post::factory()->page()->create(['title' => 'صفحة مسودة', 'slug' => null]);
    $menu = Menu::query()->create(['name' => 'رئيسية', 'location' => 'primary', 'locale' => 'ar']);

    $root = $menu->rootItems()->create(['type' => 'page', 'target_id' => $published->id, 'sort' => 1]);
    $level2 = $root->children()->create(['type' => 'custom', 'label' => 'المستوى الثاني', 'url' => '/two', 'sort' => 1]);
    $level2->children()->create(['type' => 'custom', 'label' => 'المستوى الثالث', 'url' => '/three', 'sort' => 1]);
    $menu->rootItems()->create(['type' => 'page', 'target_id' => $draft->id, 'sort' => 2]);
    $menu->rootItems()->create(['type' => 'post', 'target_id' => 999999, 'sort' => 3, 'label' => 'هدف محذوف']);

    return [$menu, $published, $draft];
}

it('renders only published targets, at any depth, with one query per target type', function () {
    [$menu, $published] = menuWithItems();

    $tree = $menu->tree(publishedOnly: true);

    expect($tree)->toHaveCount(3)
        ->and($tree[0]->displayLabel())->toBe('صفحة منشورة')
        ->and($tree[0]->children[0]->children[0]->displayLabel())->toBe('المستوى الثالث')
        ->and($tree[1]->hasTarget())->toBeFalse()
        ->and($tree[2]->hasTarget())->toBeFalse();

    DB::enableQueryLog();
    $tree[0]->href();
    $tree[0]->displayLabel();
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '"posts"')))->toBeEmpty();

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('صفحة منشورة')
        ->not->toContain('صفحة مسودة')
        ->not->toContain('هدف محذوف');
});

it('memoises the target of a menu item', function () {
    $page = Post::factory()->page()->published()->create();
    $item = MenuItem::query()->create(['menu_id' => Menu::query()->create(['name' => 'x', 'location' => 'footer', 'locale' => 'ar'])->id, 'type' => 'page', 'target_id' => $page->id]);

    DB::enableQueryLog();
    $item->href();
    $item->displayLabel();
    $item->target();

    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '"posts"')))->toHaveCount(1);
});

it('caches the built menu until content changes', function () {
    [$menu, $published] = menuWithItems();

    // Pin the page-cache generation so other processes sharing storage/ can't change it mid-test.
    $cache = new class extends PageCache
    {
        public string $value = 'one';

        public function generation(): string
        {
            return $this->value;
        }
    };
    app()->instance(PageCache::class, $cache);

    $this->get('/search?q=abc')->assertOk()->assertSee('صفحة منشورة');

    // A quiet save does not flush, so the next (never page-cached) search page reuses the cached tree.
    $published->forceFill(['title' => 'عنوان جديد'])->saveQuietly();
    DB::enableQueryLog();

    $this->get('/search?q=abcd')->assertOk()->assertSee('صفحة منشورة');
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '"menu_items"')))->toBeEmpty();

    // A flush (every real save does one) changes the generation, which invalidates the menu.
    $cache->value = 'two';
    $this->get('/search?q=abcde')->assertSee('عنوان جديد');

    // And a real save does bump the actual generation.
    $before = (new PageCache)->generation();
    $published->update(['title' => 'عنوان أحدث']);
    expect((new PageCache)->generation())->not->toBe($before);
});

it('still shows draft targets in the admin menu editor', function () {
    [, , $draft] = menuWithItems();

    $item = MenuItem::query()->where('target_id', $draft->id)->first();

    expect($item->displayLabel())->toBe('صفحة مسودة');
    $this->actingAs(User::factory()->role('admin')->create())->get('/admin/menus')->assertOk();
});
