<?php

use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Plugins\Hooks;
use App\Themes\Head;
use App\Themes\Theme;
use App\Themes\ThemeManager;

it('passes the site title and tagline through the site.identity filter everywhere', function () {
    app(Settings::class)->setMany(['general.site_title' => 'Base title', 'general.tagline' => 'Base tagline']);

    Hooks::filter('site.identity', fn (array $identity, string $locale) => [
        'title' => $identity['title'].' ['.$locale.']',
        'tagline' => 'Tagline '.$locale,
    ]);

    expect(SiteIdentity::get('en'))->toBe(['title' => 'Base title [en]', 'tagline' => 'Tagline en', 'description' => '', 'footer' => '']);

    $head = app(Head::class)->render(app(ThemeManager::class)->active(), [], ['locale' => 'ar']);
    expect($head)->toContain('Base title [ar]')->toContain('Tagline ar');

    $this->get('/feed')->assertOk()
        ->assertSee('<title>Base title [ar]</title>', false)
        ->assertSee('<description>Tagline ar</description>', false);

    $this->get('/')->assertOk()->assertSee('Base title [ar]');
});

it('ignores a filter that does not return an array', function () {
    app(Settings::class)->setMany(['general.site_title' => 'Base title']);
    Hooks::filter('site.identity', fn () => null);

    expect(SiteIdentity::title())->toBe('Base title');
});

it('stores the light logo as a relative path and exposes its url to themes', function () {
    app(Settings::class)->setMany(['general.logo_light' => 'branding/light.png']);

    $renderer = app(\App\Themes\ThemeRenderer::class);
    $globals = (fn () => $this->globals(app(ThemeManager::class)->active(), []))->call($renderer);

    expect(app(Settings::class)->get('general.logo_light'))->toBe('branding/light.png')
        ->and($globals['site']['logo_light'])->toBe(rtrim(config('app.url'), '/').'/uploads/branding/light.png')
        ->and($globals['site']['logo'])->toBeNull();
});

it('merges validated customizer options into tokens.options', function () {
    $theme = new Theme('t', sys_get_temp_dir(), [
        'tokens' => ['options' => ['header_cta' => true, 'footer_logo' => 'auto', 'hidden' => 'x']],
        'customizer' => ['options' => [
            'header_cta',
            'footer_logo' => ['type' => 'select', 'label' => ['ar' => 'شعار التذييل', 'en' => 'Footer logo'], 'choices' => ['auto' => 'Auto', 'original' => 'Original', 'text' => 'Text']],
            'missing' => ['type' => 'toggle'],
        ]],
    ]);

    expect(array_keys($theme->customizerOptions()))->toBe(['header_cta', 'footer_logo'])
        ->and($theme->customizerOptions()['header_cta']['type'])->toBe('toggle');

    $themes = app(ThemeManager::class);

    expect($themes->tokens($theme, ['options' => ['header_cta' => false, 'footer_logo' => 'text', 'hidden' => 'y']])['options'])
        ->toBe(['header_cta' => false, 'footer_logo' => 'text', 'hidden' => 'x'])
        ->and($themes->tokens($theme, ['options' => ['header_cta' => 'no', 'footer_logo' => 'evil']])['options'])
        ->toBe(['header_cta' => true, 'footer_logo' => 'auto', 'hidden' => 'x']);
});
