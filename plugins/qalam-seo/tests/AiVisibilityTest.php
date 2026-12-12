<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
});

function qseoAiPost(array $extra = []): Post
{
    return Post::factory()->published()->create(array_merge([
        'title' => 'دليل الفخار',
        'slug' => 'pottery-guide',
        'excerpt' => 'كل ما تحتاجه للبدء',
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'الأدوات']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'طين ', 'marks' => []], ['type' => 'text', 'text' => 'وعجلة', 'marks' => [['type' => 'bold']]]]],
        ]],
    ], $extra));
}

it('publishes llms.txt and llms-full.txt', function () {
    app(Settings::class)->set('plugin.qalam-seo', ['ai_summary' => 'مدونة عن الحرف اليدوية.']);
    qseoAiPost();
    qseoAiPost(['title' => 'مخفي', 'slug' => 'hidden', 'noindex' => true]);

    $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('مدونة عن الحرف اليدوية.')
        ->assertSee('- [دليل الفخار]('.url('/blog/pottery-guide').'.md): كل ما تحتاجه للبدء', false)
        ->assertDontSee('مخفي');

    $this->get('/llms-full.txt')->assertOk()->assertSee('## الأدوات', false)->assertSee('**وعجلة**', false);
});

it('serves Markdown copies of posts and links them', function () {
    qseoAiPost();

    $this->get('/blog/pottery-guide.md')->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSee('# دليل الفخار', false)
        ->assertSee('## الأدوات', false);

    $this->get('/blog/pottery-guide')->assertSee('type="text/markdown"', false);
    $this->get('/blog/missing.md')->assertNotFound();

    Post::factory()->published()->create(['title' => 'Pottery guide', 'slug' => 'pottery-guide-en', 'locale' => 'en']);
    $this->get('/en/blog/pottery-guide-en.md')->assertOk()->assertSee('# Pottery guide', false);
    $this->get('/en/blog/pottery-guide.md')->assertRedirect(url('/blog/pottery-guide.md'))->assertStatus(301);
});

it('applies content filters so gated content stays gated in Markdown', function () {
    qseoAiPost();
    \App\Plugins\Hooks::filter('post.content', fn (string $html) => '<p>للأعضاء فقط</p>', 5);

    $this->get('/blog/pottery-guide.md')->assertOk()->assertSee('للأعضاء فقط')->assertDontSee('## الأدوات', false);
    $this->get('/llms-full.txt')->assertOk()->assertSee('للأعضاء فقط')->assertDontSee('**وعجلة**', false);
});

it('controls AI crawlers in robots.txt', function () {
    app(Settings::class)->set('plugin.qalam-seo', ['ai_allow_training' => false, 'ai_allow_search' => true]);

    $robots = $this->get('/robots.txt')->assertOk()->getContent();

    expect($robots)->toContain("User-agent: GPTBot\n")->toContain("User-agent: ClaudeBot\n")
        ->not->toContain('OAI-SearchBot')
        ->and(strrpos($robots, 'Sitemap:'))->toBeGreaterThan(strrpos($robots, 'Disallow: /'));
});

it('caches llms files until a post changes and throttles them', function () {
    qseoAiPost();
    $this->get('/llms-full.txt')->assertOk()->assertSee('دليل الفخار');

    \Illuminate\Support\Facades\DB::table('posts')->where('slug', 'pottery-guide')->update(['title' => 'عنوان بلا حفظ']);
    $this->get('/llms-full.txt')->assertSee('دليل الفخار')->assertDontSee('عنوان بلا حفظ');

    Post::query()->where('slug', 'pottery-guide')->first()->update(['title' => 'عنوان جديد']);
    $this->get('/llms-full.txt')->assertSee('عنوان جديد');

    $route = app('router')->getRoutes()->getByName('qalam-seo.llms-full');
    expect(collect($route->gatherMiddleware())->contains(fn ($m) => str_starts_with((string) $m, 'throttle:')))->toBeTrue();
});

it('keeps member-only posts out of llms files', function () {
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $open = qseoAiPost();
    $locked = qseoAiPost(['title' => 'درس خاص', 'slug' => 'private-lesson', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'سر المهنة الكامل']]]]]]);
    \Illuminate\Support\Facades\DB::table('qalam_member_rules')->insert(['post_id' => $locked->id, 'plan_ids' => null, 'created_at' => now(), 'updated_at' => now()]);

    $this->get('/llms.txt')->assertOk()->assertSee('درس خاص')->assertDontSee('سر المهنة');
    $this->get('/llms-full.txt')->assertOk()->assertSee('دليل الفخار')->assertDontSee('درس خاص')->assertDontSee('سر المهنة');
});
