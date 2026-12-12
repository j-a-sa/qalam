<?php

use App\Core\System\SchedulerHeartbeat;
use App\Core\System\SystemInfo as SystemInfoCollector;
use App\Core\Tools\ToolBusyException;
use App\Core\Tools\ToolRunner;
use App\Core\Tools\Tools\ClearCaches;
use App\Core\Tools\Tools\ReplaceUrl;
use App\Core\Tools\Tools\RerenderContent;
use App\Domain\UrlRewriter;
use App\Filament\Pages\MaintenanceTools\SystemInfo;
use App\Filament\Pages\MaintenanceTools\Tools;
use App\Marketplace\MarketCatalog;
use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Setting;
use App\Models\ToolRun;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/** Records the Artisan commands instead of running them. */
class RecordingClearCaches extends ClearCaches
{
    public static array $commands = [];

    protected function call(string $command): void
    {
        self::$commands[] = $command;
    }
}

beforeEach(function () {
    $this->admin = User::factory()->role('admin')->create();
    $this->runner = app(ToolRunner::class);
    RecordingClearCaches::$commands = [];
    $this->app->bind(ClearCaches::class, RecordingClearCaches::class);
});

function finishRun(ToolRun $run): ToolRun
{
    return app(ToolRunner::class)->runToCompletion($run);
}

// --- Access -----------------------------------------------------------------------------------

it('opens the tools and system info pages for administrators', function () {
    $this->actingAs($this->admin)->get(Tools::getUrl())->assertOk()->assertSee(__('tools.replace.heading'));
    $this->actingAs($this->admin)->get(SystemInfo::getUrl())->assertOk()->assertSee(__('tools.system.copy'));
});

it('keeps editors out', function () {
    $editor = User::factory()->role('editor')->create();
    $this->actingAs($editor)->get(Tools::getUrl())->assertForbidden();
    $this->actingAs($editor)->get(SystemInfo::getUrl())->assertForbidden();
});

it('keeps the demo administrator out', function () {
    config(['qalam.demo.enabled' => true]);
    $demo = User::factory()->role('admin')->create(['email' => config('qalam.demo.admin_email')]);

    $this->actingAs($demo)->get(Tools::getUrl())->assertForbidden();
    $this->actingAs($demo)->get(SystemInfo::getUrl())->assertForbidden();
});

it('renders in English left to right', function () {
    $this->admin->update(['locale' => 'en']);

    $this->actingAs($this->admin)->get(Tools::getUrl())->assertOk()->assertSee('dir="ltr"', false)->assertSee('Replace URL');
});

// --- Task runner --------------------------------------------------------------------------------

it('clears every cache and records the run in the activity log', function () {
    $run = $this->runner->start('clear_cache', ['target' => 'all'], $this->admin);
    $run = finishRun($run);

    expect($run->status)->toBe(ToolRun::COMPLETED)
        ->and($run->result['cleared'])->toBe(['application', 'view', 'route', 'config'])
        ->and(RecordingClearCaches::$commands)->toBe(['cache:clear', 'view:clear', 'route:clear', 'config:clear'])
        ->and($run->affected)->toBeGreaterThanOrEqual(3);

    $entry = ActivityLog::query()->where('action', 'tools.clear_cache')->sole();

    expect($entry->user_id)->toBe($this->admin->id)
        ->and($entry->subject)->toBe('tool_run:'.$run->id)
        ->and($entry->properties['status'])->toBe('completed')
        ->and($entry->properties['params'])->toBe(['target' => 'all']);
});

it('clears a single cache', function (string $target, string $command) {
    finishRun($this->runner->start('clear_cache', ['target' => $target]));

    expect(RecordingClearCaches::$commands)->toBe([$command]);
})->with([
    ['application', 'cache:clear'],
    ['view', 'view:clear'],
    ['route', 'route:clear'],
    ['config', 'config:clear'],
]);

it('rejects unknown tools and targets', function () {
    expect(fn () => $this->runner->start('nope'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->runner->start('clear_cache', ['target' => 'everything']))->toThrow(InvalidArgumentException::class);
});

it('allows only one run per tool, and releases abandoned runs', function () {
    Post::factory()->count(3)->create();
    $run = $this->runner->start('rerender');

    expect(fn () => $this->runner->start('rerender'))->toThrow(ToolBusyException::class);

    // Other tools are not blocked.
    expect(finishRun($this->runner->start('sitemap'))->status)->toBe(ToolRun::COMPLETED);

    $run->forceFill(['heartbeat_at' => now()->subMinutes(ToolRunner::STALE_MINUTES + 1)])->save();

    $second = $this->runner->start('rerender');

    expect($run->fresh()->status)->toBe(ToolRun::FAILED)
        ->and($second->isRunning())->toBeTrue();
});

it('re-renders all content in chunks without revisions or touching updated_at', function () {
    $posts = Post::factory()->count(RerenderContent::CHUNK * 2 + 5)->create();
    DB::table('posts')->update(['content_html' => '<p>stale</p>', 'updated_at' => '2020-01-01 00:00:00']);
    $revisions = DB::table('post_revisions')->count();

    $run = $this->runner->start('rerender', [], $this->admin);
    expect($run->total)->toBe($posts->count());

    // A zero budget processes exactly one chunk per poll; the position survives a "reload" (fresh model).
    $run = $this->runner->advance($run, 0);
    expect($run->progress)->toBe(RerenderContent::CHUNK)->and($run->isRunning())->toBeTrue();

    $run = $this->runner->advance(ToolRun::query()->find($run->id), 0);
    expect($run->progress)->toBe(RerenderContent::CHUNK * 2)->and($run->isRunning())->toBeTrue();

    $run = $this->runner->advance(ToolRun::query()->find($run->id), 0);

    expect($run->status)->toBe(ToolRun::COMPLETED)
        ->and($run->affected)->toBe($posts->count())
        ->and(DB::table('posts')->where('content_html', '<p>stale</p>')->count())->toBe(0)
        ->and(DB::table('posts')->where('updated_at', '!=', '2020-01-01 00:00:00')->count())->toBe(0)
        ->and(DB::table('post_revisions')->count())->toBe($revisions)
        ->and(Post::query()->first()->content_html)->toContain('مرحباً بالعالم')
        ->and(ActivityLog::query()->where('action', 'tools.rerender')->value('properties')['affected'])->toBe($posts->count());
});

it('rebuilds the sitemap and counts its addresses', function () {
    Post::factory()->published()->count(3)->create();
    Post::factory()->count(2)->create();

    $run = finishRun($this->runner->start('sitemap'));

    // Home page + three published posts.
    expect($run->status)->toBe(ToolRun::COMPLETED)->and($run->affected)->toBe(4);
});

it('clears and rebuilds the marketplace catalog cache', function () {
    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;

        return Http::response(['data' => [['slug' => 'a', 'type' => 'plugin'], ['slug' => 'b', 'type' => 'plugin']], 'meta' => [], 'updates' => []]);
    });

    // Warm the cache, so the rebuild has something to replace.
    app(MarketCatalog::class)->items('plugin');
    $before = $calls;

    $run = finishRun($this->runner->start('market_catalog'));

    expect($run->status)->toBe(ToolRun::COMPLETED)
        ->and($run->affected)->toBe(4) // two plugins + the same two for the theme request
        ->and($calls)->toBeGreaterThan($before) // refetched, not served from the old cache
        ->and(app(MarketCatalog::class)->items('plugin')['stale'])->toBeFalse();
});

it('fails the catalog run when the marketplace is unreachable', function () {
    Http::fake(['*' => Http::failedConnection()]);

    $run = finishRun($this->runner->start('market_catalog'));

    expect($run->status)->toBe(ToolRun::FAILED)
        ->and($run->error)->not->toBeEmpty()
        ->and(ActivityLog::query()->where('action', 'tools.market_catalog')->value('properties')['status'])->toBe('failed');
});

// --- Replace URL --------------------------------------------------------------------------------

function seedOldUrls(): array
{
    if (! Schema::hasTable('qalam_seo_redirects')) {
        Schema::create('qalam_seo_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 500)->unique();
            $table->string('to_url', 1000)->nullable();
            $table->timestamps();
        });
    }

    $post = Post::factory()->create(['content' => ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'one', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'http://www.old-site.com/blog/x']]]],
            ['type' => 'text', 'text' => 'two', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://old-site.com.evil.org/y']]]],
        ]],
    ]]]);
    $untouched = Post::factory()->create();
    DB::table('posts')->update(['updated_at' => '2020-01-01 00:00:00']);

    Setting::query()->create(['group' => 'general', 'key' => 'footer', 'value' => ['text' => 'See https://old-site.com/about and https://myold-site.com/']]);
    Setting::query()->create(['group' => 'general', 'key' => 'other', 'value' => 'nothing here']);

    $menu = Menu::query()->create(['name' => 'Main', 'location' => 'primary', 'locale' => 'ar']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'type' => 'custom', 'label' => 'A', 'url' => 'https://old-site.com/a', 'sort' => 1]);

    DB::table('qalam_seo_redirects')->insert(['from_path' => '/old', 'to_url' => 'https://old-site.com/new', 'created_at' => now(), 'updated_at' => now()]);

    $media = Media::query()->create([
        'disk' => 'uploads', 'path' => '2026/11/a.jpg', 'filename' => 'a.jpg', 'original_name' => 'a.jpg', 'mime' => 'image/jpeg', 'size' => 10,
        'variants' => ['thumb' => 'https://old-site.com/uploads/2026/11/a-thumb.jpg'],
    ]);

    return compact('post', 'untouched', 'item', 'media');
}

it('counts per area on a dry run and changes nothing, then applies', function () {
    $data = seedOldUrls();
    $before = DB::table('posts')->orderBy('id')->get()->toArray();

    $dry = finishRun($this->runner->start('replace_url', ['old' => 'https://old-site.com', 'new' => 'https://new-site.com', 'dry_run' => true]));

    expect($dry->status)->toBe(ToolRun::COMPLETED)
        ->and($dry->result['counts'])->toBe(['content' => 1, 'content_html' => 1, 'settings' => 1, 'menus' => 1, 'redirects' => 1, 'media' => 1])
        ->and($dry->affected)->toBe(5)
        ->and(DB::table('posts')->orderBy('id')->get()->toArray())->toEqual($before)
        ->and($data['item']->fresh()->url)->toBe('https://old-site.com/a');

    $applied = finishRun($this->runner->start('replace_url', ['old' => 'https://old-site.com', 'new' => 'https://new-site.com', 'dry_run' => false]));
    $post = $data['post']->fresh();
    $nodes = $post->content['content'][0]['content'];

    expect($applied->status)->toBe(ToolRun::COMPLETED)
        ->and($applied->result['counts'])->toBe($dry->result['counts'])
        ->and($nodes[0]['marks'][0]['attrs']['href'])->toBe('https://new-site.com/blog/x')
        ->and($nodes[1]['marks'][0]['attrs']['href'])->toBe('https://old-site.com.evil.org/y')
        ->and($post->content_html)->toContain('https://new-site.com/blog/x')->not->toContain('www.old-site.com')
        ->and($post->updated_at->year)->toBe(2020)
        ->and($post->revisions()->count())->toBe(0)
        ->and(Setting::query()->where('key', 'footer')->value('value'))->toBe(['text' => 'See https://new-site.com/about and https://myold-site.com/'])
        ->and($data['item']->fresh()->url)->toBe('https://new-site.com/a')
        ->and(DB::table('qalam_seo_redirects')->value('to_url'))->toBe('https://new-site.com/new')
        ->and($data['media']->fresh()->variants['thumb'])->toBe('https://new-site.com/uploads/2026/11/a-thumb.jpg');

    // Running again finds nothing left to replace.
    $again = finishRun($this->runner->start('replace_url', ['old' => 'https://old-site.com', 'new' => 'https://new-site.com', 'dry_run' => true]));
    expect($again->affected)->toBe(0);

    expect(ActivityLog::query()->where('action', 'tools.replace_url')->count())->toBe(3);
});

it('processes replace URL in chunks across areas', function () {
    seedOldUrls();
    Post::factory()->count(ReplaceUrl::CHUNK + 1)->create();

    $run = $this->runner->start('replace_url', ['old' => 'https://old-site.com', 'new' => 'https://new-site.com', 'dry_run' => true]);
    $polls = 0;

    while ($run->isRunning() && $polls < 50) {
        $run = $this->runner->advance(ToolRun::query()->find($run->id), 0);
        $polls++;
    }

    expect($run->status)->toBe(ToolRun::COMPLETED)
        ->and($polls)->toBeGreaterThan(2)
        ->and($run->progress)->toBe($run->total)
        ->and($run->result['counts']['content'])->toBe(1);
});

it('validates replace URL addresses', function () {
    expect(fn () => $this->runner->start('replace_url', ['old' => 'not a url', 'new' => 'https://a.com']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->runner->start('replace_url', ['old' => 'https://a.com/', 'new' => 'https://a.com']))->toThrow(InvalidArgumentException::class);
});

it('requires a matching dry run before applying from the page', function () {
    $data = seedOldUrls();

    $page = Livewire::actingAs($this->admin)->test(Tools::class)
        ->set('oldUrl', 'https://old-site.com')
        ->set('newUrl', 'https://new-site.com')
        ->call('applyReplace');

    expect($data['item']->fresh()->url)->toBe('https://old-site.com/a')
        ->and(ToolRun::query()->count())->toBe(0);

    $page->call('dryRunReplace')->assertSee(__('tools.replace.dry_result', ['count' => 5]));

    expect($data['item']->fresh()->url)->toBe('https://old-site.com/a');

    $page->call('applyReplace');

    expect($data['item']->fresh()->url)->toBe('https://new-site.com/a')
        ->and(ToolRun::query()->where('tool', 'replace_url')->count())->toBe(2);
});

it('keeps the host boundary when matching', function () {
    $rewriter = new UrlRewriter('https://example.com', 'https://new.org');

    expect($rewriter->replaceInText('a https://example.com/x b http://www.example.com c https://example.com.evil.org d xhttps://example.com e https://example.community'))
        ->toBe('a https://new.org/x b https://new.org c https://example.com.evil.org d xhttps://example.com e https://example.community')
        ->and($rewriter->replaceUrl('https://example.com:443/p?q=1'))->toBe('https://new.org/p?q=1')
        ->and($rewriter->replaceInText('<a href="https://example.com">x</a>'))->toBe('<a href="https://new.org">x</a>');
});

// --- Page polling -------------------------------------------------------------------------------

it('runs tools from the page and continues them on each poll', function () {
    Post::factory()->count(3)->create();
    DB::table('posts')->update(['content_html' => 'stale']);

    $run = $this->runner->start('rerender', [], $this->admin);

    Livewire::actingAs($this->admin)->test(Tools::class)
        ->assertSee(__('tools.running'))
        ->call('tick')
        ->assertNotified(__('tools.finished', ['tool' => __('tools.names.rerender'), 'count' => 3]));

    expect($run->fresh()->status)->toBe(ToolRun::COMPLETED);

    Livewire::actingAs($this->admin)->test(Tools::class)->call('runTool', 'sitemap');

    expect(ToolRun::query()->where('tool', 'sitemap')->value('status'))->toBe(ToolRun::COMPLETED);
});

it('records generic activity entries', function () {
    $this->actingAs($this->admin);

    $entry = ActivityLog::record('settings.updated', 'general', ['keys' => ['site_name']]);

    expect($entry->user_id)->toBe($this->admin->id)
        ->and($entry->fresh()->properties)->toBe(['keys' => ['site_name']])
        ->and($entry->created_at)->not->toBeNull();
});

// --- System info --------------------------------------------------------------------------------

it('renders system info and a report without secrets', function () {
    Livewire::actingAs($this->admin)->test(SystemInfo::class)
        ->assertOk()
        ->assertSee(config('qalam.version'))
        ->assertSee(PHP_VERSION)
        ->assertSee('pdo_mysql')
        ->assertSee('bootstrap/cache');

    $report = app(SystemInfoCollector::class)->report();

    expect($report)->toContain('Qalam: '.config('qalam.version'))
        ->toContain('PHP: '.PHP_VERSION)
        ->toContain('Scheduler last run:')
        ->not->toContain((string) config('app.key'))
        ->not->toContain('QLM-TEST-TEST-TEST-TEST');
});

it('records a scheduler heartbeat every minute and warns when it stops', function () {
    $path = SchedulerHeartbeat::path();
    $backup = is_file($path) ? file_get_contents($path) : null;
    @unlink($path);

    try {
        expect(SchedulerHeartbeat::lastRun())->toBeNull()->and(SchedulerHeartbeat::healthy())->toBeFalse();

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'qalam:scheduler-heartbeat');
        expect($event)->not->toBeNull()->and($event->getExpression())->toBe('* * * * *');

        $event->run(app());

        expect(SchedulerHeartbeat::lastRun()->diffInSeconds(now(), true))->toBeLessThan(5)
            ->and(SchedulerHeartbeat::healthy())->toBeTrue();

        Livewire::actingAs($this->admin)->test(SystemInfo::class)
            ->assertDontSee(__('tools.system.scheduler_warning', ['minutes' => SchedulerHeartbeat::WARN_AFTER]));

        $this->travel(SchedulerHeartbeat::WARN_AFTER + 1)->minutes();

        expect(SchedulerHeartbeat::healthy())->toBeFalse();

        Livewire::actingAs($this->admin)->test(SystemInfo::class)
            ->assertSee(__('tools.system.scheduler_warning', ['minutes' => SchedulerHeartbeat::WARN_AFTER]));
    } finally {
        $backup === null ? @unlink($path) : file_put_contents($path, $backup);
    }
});
