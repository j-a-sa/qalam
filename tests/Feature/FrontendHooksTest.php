<?php

use App\Core\Cache\PageCache;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Themes\ThemeRenderer;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('plugins/hook-fixture'));
});

it('lets plugins answer frontend requests before Qalam does', function () {
    Hooks::filter('frontend.intercept', fn ($response, $request) => $request->is('/') ? new Response('maintenance', 503) : $response);

    $this->get('/')->assertStatus(503)->assertSee('maintenance');
});

it('lets plugins change frontend responses', function () {
    Hooks::filter('frontend.response', function (Response $response) {
        $response->headers->set('X-Plugin', 'yes');

        return $response;
    });

    $this->get('/')->assertOk()->assertHeader('X-Plugin', 'yes');
});

it('lets plugins veto page caching', function () {
    Post::factory()->published()->create();

    Hooks::filter('page_cache.store', fn () => false);
    $this->get('/')->assertOk()->assertHeaderMissing('X-Qalam-Cache');
});

it('lets plugins redirect missing pages and observe 404s', function () {
    $seen = [];
    Hooks::action('frontend.404', function ($request) use (&$seen) {
        $seen[] = $request->path();
    });
    Hooks::filter('frontend.not_found', fn ($alt, $request) => $request->is('old-page') ? new RedirectResponse(url('/new-page'), 301) : $alt);

    $this->get('/old-page')->assertRedirect(url('/new-page'))->assertStatus(301);
    $this->get('/missing-page')->assertNotFound();

    expect($seen)->toBe(['missing-page']);
});

it('renders namespaced plugin templates inside the theme', function () {
    File::ensureDirectoryExists(base_path('plugins/hook-fixture/templates'));
    File::put(base_path('plugins/hook-fixture/templates/page.twig'), "{% extends 'layout.twig' %}{% block content %}<p id=\"plugin-page\">{{ message }}</p>{% endblock %}");

    expect(app(ThemeRenderer::class)->resolve(
        new \Twig\Environment(tap(new \Twig\Loader\FilesystemLoader([base_path('themes/qalam-default/templates')]), fn ($l) => $l->addPath(base_path('plugins/hook-fixture/templates'), 'hook-fixture'))),
        ['@hook-fixture/page'],
    ))->toBe('@hook-fixture/page.twig');
});
