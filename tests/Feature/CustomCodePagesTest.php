<?php

use App\Core\Content\CustomCode;
use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

function ccpCode(string $slot, string $where, ?string $pages = null, bool $front = false): void
{
    app(Settings::class)->setMany([
        'code.'.$slot => '<meta name="ccp-'.$slot.'" content="1">',
        'code.'.$slot.'_where' => $where,
        'code.'.$slot.'_pages' => $pages,
        'code.'.$slot.'_front' => $front,
    ]);
}

beforeEach(function () {
    Post::factory()->page()->published()->create(['slug' => 'contact']);
    Post::factory()->page()->published()->create(['slug' => 'about']);
    Post::factory()->published()->create(['slug' => 'hello']);
});

it('loads site-wide code on every page by default', function () {
    app(Settings::class)->set('code.head', '<meta name="ccp-head" content="1">');

    foreach (['/', '/contact', '/about', '/blog/hello'] as $path) {
        expect($this->get($path)->getContent())->toContain('name="ccp-head"');
    }
});

it('loads code only on the chosen pages', function () {
    ccpCode('head', CustomCode::ONLY, "/contact\n\n  /about/  ");

    expect($this->get('/contact')->getContent())->toContain('name="ccp-head"')
        ->and($this->get('/about')->getContent())->toContain('name="ccp-head"')
        ->and($this->get('/')->getContent())->not->toContain('name="ccp-head"')
        ->and($this->get('/blog/hello')->getContent())->not->toContain('name="ccp-head"');
});

it('loads code on every page except the chosen ones', function () {
    ccpCode('body_end', CustomCode::EXCEPT, '/contact');

    expect($this->get('/contact')->getContent())->not->toContain('name="ccp-body_end"')
        ->and($this->get('/about')->getContent())->toContain('name="ccp-body_end"')
        ->and($this->get('/')->getContent())->toContain('name="ccp-body_end"');
});

it('matches wildcards exactly and treats other characters literally', function () {
    ccpCode('body_start', CustomCode::ONLY, '/blog/*');

    expect($this->get('/blog/hello')->getContent())->toContain('name="ccp-body_start"')
        ->and($this->get('/contact')->getContent())->not->toContain('name="ccp-body_start"');

    expect(CustomCode::matchesAny('/blog/a/b', '/blog/*'))->toBeTrue()
        ->and(CustomCode::matchesAny('/blog', '/blog/*'))->toBeFalse()
        ->and(CustomCode::matchesAny('/contact-us', '/contact'))->toBeFalse()
        ->and(CustomCode::matchesAny('/xcontact', '/contact'))->toBeFalse()
        ->and(CustomCode::matchesAny('/contact', '/con.act'))->toBeFalse()
        ->and(CustomCode::matchesAny('/about', '/(about|contact)'))->toBeFalse()
        ->and(CustomCode::matchesAny('/a+b', '/a+b'))->toBeTrue()->and(CustomCode::matchesAny('/aab', '/a+b'))->toBeFalse()
        ->and(CustomCode::matchesAny('/مقالات/أول', '/مقالات/*'))->toBeTrue()
        ->and(CustomCode::matchesAny('/shop/x/cart', '/shop/*/cart'))->toBeTrue()
        ->and(CustomCode::matchesAny('/shop/x/checkout', '/shop/*/cart'))->toBeFalse();
});

it('can choose the front page', function () {
    ccpCode('head', CustomCode::ONLY, null, true);

    expect($this->get('/')->getContent())->toContain('name="ccp-head"')
        ->and($this->get('/contact')->getContent())->not->toContain('name="ccp-head"');

    ccpCode('head', CustomCode::EXCEPT, null, true);

    expect($this->get('/')->getContent())->not->toContain('name="ccp-head"')
        ->and($this->get('/contact')->getContent())->toContain('name="ccp-head"');
});

it('ignores the language prefix of a multilingual site', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    Post::factory()->page()->published()->create(['slug' => 'contact-en', 'locale' => 'en']);
    Post::factory()->published()->create(['slug' => 'english', 'locale' => 'en']);

    ccpCode('head', CustomCode::ONLY, "/contact-en\n/blog/*", true);

    expect($this->get('/en/contact-en')->assertOk()->getContent())->toContain('name="ccp-head"')
        ->and($this->get('/en/blog/english')->assertOk()->getContent())->toContain('name="ccp-head"')
        ->and($this->get('/en')->assertOk()->getContent())->toContain('name="ccp-head"')
        ->and($this->get('/contact')->assertOk()->getContent())->not->toContain('name="ccp-head"');
});

it('keeps per-page code on every page whatever the site-wide choice', function () {
    ccpCode('head', CustomCode::ONLY, '/about');
    Post::factory()->page()->published()->create(['slug' => 'offer', 'custom_code' => ['head' => '<meta name="page-only" content="1">']]);

    expect($this->get('/offer')->getContent())->toContain('name="page-only"')->not->toContain('name="ccp-head"');
});

it('saves the choice from site settings', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->assertFormSet(['code.head_where' => CustomCode::ALL])
        ->assertFormFieldHidden('code.head_pages')
        ->fillForm(['code.head' => '<meta name="ccp-head" content="1">', 'code.head_where' => CustomCode::EXCEPT, 'code.head_pages' => '/contact', 'code.head_front' => true])
        ->assertFormFieldVisible('code.head_pages')
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);
    expect($settings->get('code.head_where'))->toBe(CustomCode::EXCEPT)
        ->and($settings->get('code.head_pages'))->toBe('/contact')
        ->and($settings->get('code.head_front'))->toBeTrue()
        ->and($settings->get('code.body_end_where'))->toBe(CustomCode::ALL);

    expect($this->get('/contact')->getContent())->not->toContain('name="ccp-head"')
        ->and($this->get('/about')->getContent())->toContain('name="ccp-head"');
});

it('matches long paths against many wildcards quickly and exactly', function () {
    $path = '/'.str_repeat('a', 5000).'c';
    $start = microtime(true);

    expect(CustomCode::matchesAny($path, '/*a*a*a*a*b'))->toBeFalse()
        ->and(CustomCode::matchesAny('/blog/2026/post', '/blog/*/post'))->toBeTrue()
        ->and(CustomCode::matchesAny('/blog/post', '/blog/*/post'))->toBeFalse()
        ->and(CustomCode::matchesAny('/aba', '/a*ba'))->toBeTrue()
        ->and(CustomCode::matchesAny('/ab', '/ab*b'))->toBeFalse()
        ->and(microtime(true) - $start)->toBeLessThan(0.5);
});
