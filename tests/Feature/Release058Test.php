<?php

use App\Core\Content\RelatedPosts;
use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Themes\ViewData;

it('lists posts sharing the most categories and tags first, then the newest, in the same language', function () {
    $news = Category::query()->create(['name' => 'أخبار', 'locale' => 'ar']);
    $tech = Category::query()->create(['name' => 'تقنية', 'locale' => 'ar']);
    $tag = Tag::query()->create(['name' => 'ذكاء', 'slug' => 'ai', 'locale' => 'ar']);

    $post = Post::factory()->published()->create(['locale' => 'ar', 'title' => 'الأصل']);
    $post->categories()->sync([$news->id, $tech->id]);
    $post->tags()->sync([$tag->id]);

    $best = Post::factory()->published()->create(['locale' => 'ar', 'title' => 'الأقرب', 'published_at' => now()->subDays(10)]);
    $best->categories()->sync([$news->id, $tech->id]);
    $best->tags()->sync([$tag->id]);
    $some = Post::factory()->published()->create(['locale' => 'ar', 'title' => 'قريب', 'published_at' => now()->subDays(5)]);
    $some->categories()->sync([$news->id]);
    $newest = Post::factory()->published()->create(['locale' => 'ar', 'title' => 'الأحدث', 'published_at' => now()->subDay()]);
    Post::factory()->published()->create(['locale' => 'en', 'title' => 'English']);
    Post::factory()->create(['locale' => 'ar', 'title' => 'مسودة']);

    expect(RelatedPosts::for($post)->pluck('title')->all())->toBe(['الأقرب', 'قريب', 'الأحدث']);

    $this->get(parse_url(ViewData::postUrl($post), PHP_URL_PATH))->assertOk()
        ->assertSee('class="q-related"', false)->assertSee('الأقرب')->assertDontSee('English')->assertDontSee('مسودة');

    app(Settings::class)->set('reading.related_posts', 0);
    expect(RelatedPosts::for($post))->toHaveCount(0);
    $this->get(parse_url(ViewData::postUrl($post), PHP_URL_PATH))->assertOk()->assertDontSee('class="q-related"', false);
});
