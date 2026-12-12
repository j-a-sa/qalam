<?php

use App\Core\Cache\PageCache;
use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\Storage;

afterEach(function () {
    app(PageCache::class)->flush();
    app(ThemeManager::class)->activate('qalam-default');
});

it('renders every installed theme with responsive images and one main image', function () {
    Storage::fake('uploads');
    $image = imagecreatetruecolor(1600, 1000);
    ob_start();
    imagejpeg($image);
    Storage::disk('uploads')->put('2026/12/cover.jpg', ob_get_clean());
    $media = Media::query()->create([
        'disk' => 'uploads', 'path' => '2026/12/cover.jpg', 'filename' => 'cover.jpg', 'original_name' => 'cover.jpg',
        'mime' => 'image/jpeg', 'size' => Storage::disk('uploads')->size('2026/12/cover.jpg'),
    ]);

    $category = Category::query()->create(['name' => 'أخبار', 'slug' => 'news']);
    $posts = Post::factory()->published()->count(3)->create(['featured_media_id' => $media->id]);
    $posts->each(fn (Post $post) => $post->categories()->attach($category));
    $page = Post::factory()->page()->published()->create(['slug' => 'about', 'featured_media_id' => $media->id]);

    $themes = collect(app(ThemeManager::class)->all())->map(fn ($theme) => $theme->slug)->values();

    foreach ($themes as $slug) {
        app(ThemeManager::class)->activate($slug);

        foreach (['/', '/blog/'.$posts->first()->slug, '/'.$page->slug, '/category/news', '/search?q=a'] as $url) {
            app(PageCache::class)->flush();
            $html = $this->get($url)->assertOk()->getContent();

            expect((bool) preg_match('~<img(?![^>]*decoding=)[^>]*src="'.preg_quote(\Illuminate\Support\Str::beforeLast($media->url(), '.'), '~').'[^"]*"~', $html))->toBeFalse("{$slug} {$url}: plain featured image")
                ->and(str_contains($html, \App\Themes\ThemeAssets::PRELOAD_MARKER))->toBeFalse("{$slug} {$url}: preload marker left");

            if (! in_array($url, ['/', '/search?q=a'], true)) {
                expect(str_contains($html, 'decoding="async"'))->toBeTrue("{$slug} {$url}: no responsive image");
            }

            if (in_array($url, ['/blog/'.$posts->first()->slug, '/'.$page->slug], true)) {
                expect(str_contains($html, 'fetchpriority="high"'))->toBeTrue("{$slug} {$url}: no main image")
                    ->and(str_contains($html, '<link rel="preload" as="image"'))->toBeTrue("{$slug} {$url}: no image preload");
            }
        }
    }

    expect($themes)->toContain('qalam-default');
});
