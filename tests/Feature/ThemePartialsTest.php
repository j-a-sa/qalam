<?php

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Themes\ThemeManager;
use App\Themes\TwigFactory;
use Illuminate\Support\Facades\File;
use Twig\Error\RuntimeError;

beforeEach(function () {
    app(PageCache::class)->flush();
    TwigFactory::forgetCompiled();
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('themes/test-partials-child'));
});

function partialsTwig(): Twig\Environment
{
    return app(TwigFactory::class)->make(app(ThemeManager::class)->active(), []);
}

function partialsChildTheme(array $templates): void
{
    File::ensureDirectoryExists(base_path('themes/test-partials-child/templates/partials'));
    File::put(base_path('themes/test-partials-child/theme.json'), json_encode(['name' => 'Partials child', 'version' => '1.0.0', 'parent' => 'qalam-default']));

    foreach ($templates as $path => $source) {
        File::ensureDirectoryExists(dirname(base_path('themes/test-partials-child/templates/'.$path)));
        File::put(base_path('themes/test-partials-child/templates/'.$path), $source);
    }

    app()->forgetInstance(ThemeManager::class);
    app(Settings::class)->set('appearance.theme', 'test-partials-child');
}

it('renders the default theme home and single pages through its partials', function () {
    $post = Post::factory()->published()->create(['title' => 'مقالة الأجزاء', 'locale' => 'ar']);

    $this->get('/')
        ->assertOk()
        ->assertSee('<header class="q-header">', false)
        ->assertSee('<a class="q-brand"', false)
        ->assertSee('<form class="q-search"', false)
        ->assertSee('<footer class="q-footer">', false)
        ->assertSee('<article class="q-card"', false)
        ->assertSee('مقالة الأجزاء');

    $this->get('/blog/'.rawurlencode($post->slug))
        ->assertOk()
        ->assertSee('<header class="q-header">', false)
        ->assertSee('<header class="q-wrap q-article__header">', false)
        ->assertSee('<div class="q-meta">', false)
        ->assertSee('<div class="q-wrap q-prose">', false)
        ->assertSee('<footer class="q-footer">', false)
        ->assertSee('data-qalam-credit', false);
});

it('lets a plugin replace a partial through the theme.partial filter', function () {
    Post::factory()->page()->published()->create(['slug' => 'partials', 'locale' => 'ar']);

    Hooks::filter('theme.partial.header', fn (string $html, string $name, array $context) => str_contains($html, 'q-header') && $name === 'header' && isset($context['site'])
        ? '<header class="plugin-header">'.e($context['site']['title']).'</header>'
        : $html);
    Hooks::filter('theme.partial.search-form', fn () => '<form class="plugin-search"></form>');

    $this->get('/partials')
        ->assertOk()
        ->assertSee('<header class="plugin-header">', false)
        ->assertDontSee('class="q-header"', false)
        ->assertDontSee('plugin-search', false)
        ->assertSee('<footer class="q-footer">', false);
});

it('replaces nested partials and ignores a filter that returns no string', function () {
    Hooks::filter('theme.partial.search-form', fn () => '<form class="plugin-search"></form>');
    Hooks::filter('theme.partial.footer', fn () => ['not', 'html']);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('<form class="plugin-search"></form>')
        ->not->toContain('<form class="q-search"')
        ->toContain('<footer class="q-footer">');
});

it('loads a child theme partial before the parent one', function () {
    partialsChildTheme([
        'partials/header.twig' => '<header class="child-header">{{ partial(\'brand\') }}</header>',
        'partials/post-meta.twig' => '<div class="child-meta">{{ post.title }}</div>',
    ]);
    $post = Post::factory()->published()->create(['title' => 'Child meta', 'locale' => 'en']);

    $this->get('/blog/'.$post->slug)
        ->assertOk()
        ->assertSee('<header class="child-header"><a class="q-brand"', false)
        ->assertDontSee('class="q-header"', false)
        ->assertSee('<div class="child-meta">Child meta</div>', false)
        ->assertDontSee('<div class="q-meta">', false)
        ->assertSee('<footer class="q-footer">', false);
});

it('passes the current context merged with the given values and escapes theme output', function () {
    partialsChildTheme(['partials/greeting.twig' => '<p>{{ greeting }} {{ name }}</p>']);

    expect(partialsTwig()->createTemplate("{{ partial('greeting', {name: '<b>Ali</b>'}) }}")->render(['greeting' => 'Hi', 'name' => 'x']))
        ->toBe('<p>Hi &lt;b&gt;Ali&lt;/b&gt;</p>');
});

it('refuses partial names outside the partials folder', function () {
    $calls = 0;
    Hooks::filter('theme.partial.../layout', function (string $html) use (&$calls) {
        $calls++;

        return $html;
    });

    $twig = partialsTwig();

    foreach (['../layout', 'x/../../layout', '@parent/header', 'Header', 'header.twig', '/etc/passwd', ''] as $name) {
        expect($twig->createTemplate('{{ partial(name) }}')->render(['name' => $name]))->toBe('');
    }

    expect($calls)->toBe(0);
});

it('returns what the filter supplies for a partial the theme lacks', function () {
    $twig = partialsTwig();

    expect($twig->createTemplate("[{{ partial('related-posts') }}]")->render())->toBe('[]');

    Hooks::filter('theme.partial.related-posts', fn (string $html, string $name, array $context) => $html.'<aside class="plugin-related">'.e($context['post']['title'] ?? '').'</aside>');

    expect($twig->createTemplate("{{ partial('related-posts', {post: {title: '<i>'}}) }}")->render())
        ->toBe('<aside class="plugin-related">&lt;i&gt;</aside>');
});

it('keeps partials inside the sandbox and stops endless nesting', function () {
    partialsChildTheme([
        'partials/unsafe.twig' => "{{ ['a']|map(v => v)|join }}",
        'partials/loop.twig' => "{{ partial('loop') }}",
    ]);

    expect(fn () => partialsTwig()->createTemplate("{{ partial('unsafe') }}")->render())->toThrow(Twig\Sandbox\SecurityError::class)
        ->and(fn () => partialsTwig()->createTemplate("{{ partial('loop') }}")->render())->toThrow(RuntimeError::class);
});
