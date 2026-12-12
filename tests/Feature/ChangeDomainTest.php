<?php

use App\Core\Cache\PageCache;
use App\Core\Content\ContentRenderer;
use App\Domain\ChangeDomain;
use App\Domain\SiteHost;
use App\Filament\Pages\SiteSettings;
use App\Installer\EnvironmentWriter;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** Never touches the real .env, and never runs the real cache-clearing commands. */
class TestChangeDomain extends ChangeDomain
{
    public static int $clears = 0;

    protected function clearCaches(): void
    {
        self::$clears++;
    }
}

const ENV_SAMPLE = "APP_NAME=Qalam\r\n# keep this comment\r\nAPP_URL=https://example.com\r\n\r\nDB_CONNECTION=mysql\r\nSESSION_DRIVER=file\r\n";

beforeEach(function () {
    $this->envPath = tempnam(sys_get_temp_dir(), 'qalam-env-');
    file_put_contents($this->envPath, ENV_SAMPLE);
    config(['qalam.env_path' => $this->envPath, 'app.url' => 'https://example.com']);

    TestChangeDomain::$clears = 0;
    $this->app->bind(ChangeDomain::class, TestChangeDomain::class);
});

afterEach(function () {
    @unlink($this->envPath);
});

it('rewrites only APP_URL, flushes caches and calls no server', function () {
    Http::fake();
    $this->mock(PageCache::class)->shouldReceive('flush')->atLeast()->once();

    $this->artisan('qalam:change-domain', ['url' => 'https://new-site.com/'])->assertSuccessful();

    expect(file_get_contents($this->envPath))->toBe(str_replace('APP_URL=https://example.com', 'APP_URL=https://new-site.com', ENV_SAMPLE))
        ->and(config('app.url'))->toBe('https://new-site.com')
        ->and(TestChangeDomain::$clears)->toBe(1);

    Http::assertNothingSent();
});

it('moves to and from a local address without any extra step', function () {
    Http::fake();

    expect(app(ChangeDomain::class)->run('http://localhost:8000')->ok)->toBeTrue()
        ->and(file_get_contents($this->envPath))->toContain('APP_URL=http://localhost:8000')
        ->and(app(ChangeDomain::class)->run('https://example.org')->ok)->toBeTrue()
        ->and(file_get_contents($this->envPath))->toContain('APP_URL=https://example.org');

    Http::assertNothingSent();
});

it('changes nothing on a dry run', function () {
    Http::fake();

    $this->artisan('qalam:change-domain', ['url' => 'https://new-site.com', '--dry-run' => true])
        ->expectsOutputToContain('Would set APP_URL=https://new-site.com')
        ->assertSuccessful();

    Http::assertNothingSent();
    expect(file_get_contents($this->envPath))->toBe(ENV_SAMPLE)
        ->and(TestChangeDomain::$clears)->toBe(0);
});

it('rejects invalid addresses', function (string $url) {
    Http::fake();

    expect(app(ChangeDomain::class)->run($url)->ok)->toBeFalse();
    Http::assertNothingSent();
    expect(file_get_contents($this->envPath))->toBe(ENV_SAMPLE);
})->with(['example.org', 'ftp://example.org', 'https://example.org/?a=1', 'https://exa mple.org', 'https://user:pw@example.org', 'https://example.com']);

it('reads the host of an address without www', function () {
    expect(SiteHost::normalize('https://WWW.Example.com/path'))->toBe('example.com')
        ->and(SiteHost::normalize('example.org'))->toBe('example.org')
        ->and(SiteHost::current())->toBe('example.com');
});

it('rewrites old absolute links in content and menus and re-renders stored html', function () {
    $post = Post::factory()->create(['content' => ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'inside', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'http://www.example.com/blog/x']]]],
            ['type' => 'text', 'text' => 'outside', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com.evil.org/y']]]],
        ]],
        ['type' => 'image', 'attrs' => ['src' => 'https://example.com/uploads/demo/a.jpg', 'alt' => '']],
    ]]]);
    $menu = Menu::query()->create(['name' => 'Main', 'location' => 'primary', 'locale' => 'ar']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'type' => 'custom', 'label' => 'About', 'url' => 'https://example.com/about', 'sort' => 1]);
    $other = MenuItem::query()->create(['menu_id' => $menu->id, 'type' => 'custom', 'label' => 'X', 'url' => 'https://other.org/', 'sort' => 2]);
    $revisions = $post->revisions()->count();

    expect(app(ChangeDomain::class)->run('https://new-site.com')->ok)->toBeTrue();

    $post->refresh();
    $nodes = $post->content['content'];

    expect($nodes[0]['content'][0]['marks'][0]['attrs']['href'])->toBe('https://new-site.com/blog/x')
        ->and($nodes[0]['content'][1]['marks'][0]['attrs']['href'])->toBe('https://example.com.evil.org/y')
        ->and($nodes[1]['attrs']['id'])->toBe('demo/a.jpg')
        ->and($post->content_html)->toContain('https://new-site.com/blog/x')
        ->and($post->content_html)->not->toContain('https://example.com/')
        ->and($post->revisions()->count())->toBe($revisions)
        ->and($item->fresh()->url)->toBe('https://new-site.com/about')
        ->and($other->fresh()->url)->toBe('https://other.org/');
});

it('keeps the stored html of a post that cannot be rendered, with the new address', function () {
    $post = Post::factory()->create();
    Illuminate\Support\Facades\DB::table('posts')->where('id', $post->id)->update(['content_html' => '<p><a href="https://example.com/a">a</a></p>']);
    $this->app->instance(ContentRenderer::class, new class extends ContentRenderer
    {
        public function tryRender(array|string|null $content): ?string
        {
            return null;
        }
    });

    expect(app(ChangeDomain::class)->run('https://new-site.com')->ok)->toBeTrue()
        ->and(Illuminate\Support\Facades\DB::table('posts')->where('id', $post->id)->value('content_html'))->toBe('<p><a href="https://new-site.com/a">a</a></p>');
});

it('changes the domain from the Settings page action', function () {
    Http::fake();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->callAction('changeDomain', data: ['url' => 'https://new-site.com'])
        ->assertHasNoActionErrors();

    expect(file_get_contents($this->envPath))->toContain('APP_URL=https://new-site.com');
    Http::assertNothingSent();
});

it('validates the address in the action and keeps it from editors and the demo', function () {
    Http::fake();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->callAction('changeDomain', data: ['url' => 'not a url'])
        ->assertHasActionErrors(['url']);

    Http::assertNothingSent();

    config(['qalam.demo.enabled' => true]);
    Livewire::test(SiteSettings::class)->assertActionHidden('changeDomain');
    config(['qalam.demo.enabled' => false]);

    $this->actingAs(User::factory()->role('editor')->create());
    Livewire::test(SiteSettings::class)->assertForbidden();
});

it('writes the env file atomically and keeps other lines', function () {
    $writer = new EnvironmentWriter($this->envPath);
    $writer->set(['APP_URL' => 'https://a.org', 'NEW_KEY' => 'two words']);

    expect(file_get_contents($this->envPath))->toBe(str_replace('APP_URL=https://example.com', 'APP_URL=https://a.org', ENV_SAMPLE)."NEW_KEY=\"two words\"\n")
        ->and($writer->get('NEW_KEY'))->toBe('two words')
        ->and($writer->get('MISSING'))->toBeNull()
        ->and(glob(dirname($this->envPath).'/.'.basename($this->envPath).'.*.tmp'))->toBe([]);
});
