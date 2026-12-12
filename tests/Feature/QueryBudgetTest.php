<?php

use App\Core\Cache\PageCache;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(PageCache::class)->flush();
    $this->author = User::factory()->create(['name' => 'كاتب']);
    $this->category = Category::create(['name' => 'أخبار', 'slug' => 'news', 'locale' => 'ar']);
    $this->tag = Tag::create(['name' => 'تقنية', 'slug' => 'tech', 'locale' => 'ar']);
});

afterEach(function () {
    app(PageCache::class)->flush();
});

function budgetPosts(int $count): void
{
    $test = test();

    for ($i = 0; $i < $count; $i++) {
        $post = Post::factory()->published()->create([
            'title' => 'مقالة البحث رقم '.$i,
            'author_id' => $test->author->id,
            'published_at' => now()->subMinutes($i + 1),
        ]);
        $post->categories()->attach($test->category);
        $post->tags()->attach($test->tag);
    }
}

function queriesFor(string $url): int
{
    test()->get($url)->assertOk();
    app(PageCache::class)->flush();

    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($url)->assertOk();
    DB::disableQueryLog();
    $count = count(DB::getQueryLog());
    DB::flushQueryLog();
    app(PageCache::class)->flush();

    return $count;
}

dataset('listings', [
    'home' => ['/', 20],
    'category' => ['/category/news', 22],
    'tag' => ['/tag/tech', 22],
    'search' => ['/search?q=البحث', 26],
    'feed' => ['/feed', 14],
    'sitemap' => ['/sitemap.xml', 14],
]);

it('keeps listing pages within their query budget and free of N+1 queries', function (string $url, int $budget) {
    budgetPosts(2);
    $few = queriesFor($url);

    budgetPosts(10);
    $many = queriesFor($url);

    expect($many)->toBe($few)->and($many)->toBeLessThanOrEqual($budget);
})->with('listings');

it('keeps a single post within its query budget', function () {
    budgetPosts(3);
    $post = Post::query()->where('type', Post::TYPE_POST)->latest('id')->firstOrFail();

    expect(queriesFor('/blog/'.rawurlencode($post->slug)))->toBeLessThanOrEqual(24);
});
