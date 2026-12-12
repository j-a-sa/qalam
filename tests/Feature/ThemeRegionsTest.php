<?php

use App\Core\Cache\PageCache;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Themes\ThemeManager;
use App\Themes\TwigFactory;

beforeEach(function () {
    app(PageCache::class)->flush();
    TwigFactory::forgetCompiled();
});

afterEach(fn () => app(PageCache::class)->flush());

it('passes a region through unchanged when no plugin replaces it', function () {
    $twig = app(TwigFactory::class)->make(app(ThemeManager::class)->active(), []);
    $source = "<p>a</p>\n{% apply region('header') %}<header class=\"x\">{{ title }}</header>\n{% endapply %}<p>b</p>";

    expect($twig->createTemplate($source)->render(['title' => '<b>']))->toBe("<p>a</p>\n<header class=\"x\">&lt;b&gt;</header>\n<p>b</p>");
});

it('lets a plugin replace the theme header and footer through the region filters', function () {
    $post = Post::factory()->page()->published()->create(['slug' => 'regions', 'locale' => 'ar']);
    $before = $this->get('/regions')->assertOk()->assertSee('class="q-header"', false)->assertSee('class="q-footer"', false)->getContent();

    Hooks::filter('theme.region.header', fn (string $html, array $context) => str_contains($html, 'q-header') && isset($context['site']) ? '<header class="plugin-header">'.e($context['site']['title']).'</header>' : $html);
    Hooks::filter('theme.region.footer', fn (string $html) => '<footer class="plugin-footer"></footer>');
    app(PageCache::class)->flush();

    $after = $this->get('/regions')->assertOk()->getContent();

    expect($after)->toContain('<header class="plugin-header">')->toContain('<footer class="plugin-footer"></footer>')
        ->not->toContain('class="q-header"')->not->toContain('class="q-footer"');

    $main = fn (string $html) => (string) strstr((string) strstr((string) preg_replace('~<header class="(q|plugin)-header">.*?</header>\R?~s', '', $html), '<body'), '</main>', true);

    expect($main($after))->toBe($main($before))
        ->and($after)->toContain('data-qalam-credit');
});

it('routes the header and footer of every bundled theme through the region filters', function () {
    foreach (glob(base_path('themes/*/templates/layout.twig')) as $layout) {
        $source = (string) file_get_contents($layout);

        foreach (['header', 'footer'] as $region) {
            expect($source)->toMatch("~\{% apply region\('{$region}'\) %\}(\{% include 'partials/{$region}\.twig' %\}|\{\{ partial\('{$region}'\) \}\})\{% endapply %\}~");
        }
    }
});
