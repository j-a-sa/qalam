<?php

use App\Core\Content\ScheduledPublisher;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

it('publishes due scheduled posts on a front-end request when cron does not run', function () {
    $post = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addMinutes(5)]);

    $this->travel(10)->minutes();
    $this->get('/')->assertOk();

    expect($post->fresh()->status)->toBe(Post::PUBLISHED);
});

it('checks for due posts at most once a minute', function () {
    $first = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addMinutes(5)]);
    $second = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addSeconds(320)]);

    $this->travel(5)->minutes();
    $this->get('/')->assertOk();
    $this->travel(30)->seconds();
    $this->get('/')->assertOk(); // within the throttle window: not checked again

    expect($first->fresh()->status)->toBe(Post::PUBLISHED)
        ->and($second->fresh()->status)->toBe(Post::SCHEDULED);

    $this->travel(61)->seconds();
    $this->get('/')->assertOk();

    expect($second->fresh()->status)->toBe(Post::PUBLISHED);
});

it('throttles through an atomic cache key', function () {
    Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addMinute()]);
    $this->travel(2)->minutes();

    expect(Cache::has(ScheduledPublisher::CACHE_KEY))->toBeFalse()
        ->and(app(ScheduledPublisher::class)->publishDueThrottled())->toBe(1)
        ->and(app(ScheduledPublisher::class)->publishDueThrottled())->toBe(0)
        ->and(Cache::has(ScheduledPublisher::CACHE_KEY))->toBeTrue();
});

it('fires post.published only once when cron and a lazy run publish the same post', function () {
    $post = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addMinute()]);
    $this->travel(2)->minutes();

    $fired = 0;
    \App\Plugins\Hooks::action('post.published', function () use (&$fired) {
        $fired++;
    });

    // The other run already flipped the row between this run's SELECT and its UPDATE: simulate that by
    // publishing the row directly when the first run reaches the post (it still holds the stale model).
    $first = true;
    Post::retrieved(function (Post $retrieved) use ($post, &$first) {
        if ($first && $retrieved->is($post)) {
            $first = false;
            Illuminate\Support\Facades\DB::table('posts')->where('id', $post->id)->update(['status' => Post::PUBLISHED]);
        }
    });

    expect(app(ScheduledPublisher::class)->publishDue())->toBe(0)
        ->and($fired)->toBe(0)
        ->and($post->fresh()->status)->toBe(Post::PUBLISHED);

    // A normal run still publishes and fires once.
    $other = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addMinute()]);
    $this->travel(2)->minutes();

    expect(app(ScheduledPublisher::class)->publishDue())->toBe(1)
        ->and(app(ScheduledPublisher::class)->publishDue())->toBe(0)
        ->and($fired)->toBe(1)
        ->and($other->fresh()->status)->toBe(Post::PUBLISHED);
});

it('also publishes due posts on admin requests', function () {
    $post = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addMinutes(5)]);

    $this->travel(10)->minutes();
    $this->actingAs(User::factory()->role('admin')->create())->get('/admin')->assertOk();

    expect($post->fresh()->status)->toBe(Post::PUBLISHED);
});

it('warns on the post form and the dashboard when the scheduler is not running', function () {
    $this->travel(1)->years(); // any heartbeat on disk is now stale
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(CreatePost::class)
        ->fillForm(['status' => Post::SCHEDULED])
        ->assertSee(__('content.scheduler_stale'));

    Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addDay()]);
    Cache::put(ScheduledPublisher::CACHE_KEY, time(), 60); // keep the lazy publisher out of this request

    Livewire::test(\App\Filament\Widgets\StatsOverview::class)->assertSee(__('dashboard.stats.scheduler_stale'));
});
