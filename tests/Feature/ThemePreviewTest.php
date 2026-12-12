<?php

use App\Core\Cache\PageCacheServer;
use App\Themes\ThemeManager;
use App\Themes\ThemePreview;
use Illuminate\Support\Facades\File;

afterEach(function () {
    File::deleteDirectory(base_path('themes/preview-theme'));
    File::deleteDirectory(public_path('themes/preview-theme'));
});

beforeEach(function () {
    File::ensureDirectoryExists(base_path('themes/preview-theme/templates'));
    File::put(base_path('themes/preview-theme/theme.json'), json_encode(['name' => 'Preview Theme', 'slug' => 'preview-theme', 'version' => '1.0.0', 'parent' => 'qalam-default']));
    File::put(base_path('themes/preview-theme/templates/index.twig'), "{% extends 'layout.twig' %}{% block content %}PREVIEW-THEME-INDEX{% endblock %}");
    app(ThemeManager::class)->refresh();
});

it('lets demo visitors preview an installed theme for themselves only', function () {
    config(['qalam.demo.enabled' => true]);

    $this->get('/?preview_theme=preview-theme')->assertRedirect(url('/'))->assertCookie(ThemePreview::COOKIE, 'preview-theme', false);

    $this->withUnencryptedCookie(ThemePreview::COOKIE, 'preview-theme')->get('/')
        ->assertOk()->assertSee('PREVIEW-THEME-INDEX')->assertSee(__('themes.live_preview.exit'));

    $this->unencryptedCookies = [];
    $this->get('/')->assertOk()->assertDontSee('PREVIEW-THEME-INDEX');

    $this->get('/?preview_theme=off')->assertRedirect(url('/'))->assertCookieExpired(ThemePreview::COOKIE);
});

it('ignores unknown themes and works only on the demo', function () {
    config(['qalam.demo.enabled' => true]);
    $this->get('/?preview_theme=../../etc')->assertRedirect(url('/'))->assertCookieExpired(ThemePreview::COOKIE);

    config(['qalam.demo.enabled' => false]);
    $this->withUnencryptedCookie(ThemePreview::COOKIE, 'preview-theme')->get('/')->assertOk()->assertDontSee('PREVIEW-THEME-INDEX');
});

it('never serves or stores previews from the page cache', function () {
    expect(PageCacheServer::isCacheable('GET', [ThemePreview::COOKIE => 'preview-theme'], []))->toBeFalse()
        ->and(PageCacheServer::isCacheable('GET', [], ['preview_theme' => 'x']))->toBeFalse();
});
