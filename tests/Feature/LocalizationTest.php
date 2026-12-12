<?php

use App\Core\Content\TermTranslations;
use App\Core\Content\Translations;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Support\LocaleFormat;

beforeEach(function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);

    $this->ar = Post::factory()->published()->create(['title' => 'مقال', 'slug' => 'maqal', 'locale' => 'ar']);
    $this->en = Post::factory()->published()->create(['title' => 'Article', 'slug' => 'article', 'locale' => 'en']);
    Translations::link($this->ar, $this->en);
});

it('gives the description and footer text of each language', function () {
    app(Settings::class)->setMany([
        'seo.meta_description' => 'وصف عام',
        'general.footer_text' => 'جميع الحقوق محفوظة',
        'languages.descriptions' => ['en' => 'An English description'],
        'languages.footers' => ['en' => 'All rights reserved'],
    ]);

    expect(SiteIdentity::description('en'))->toBe('An English description')
        ->and(SiteIdentity::footer('en'))->toBe('All rights reserved')
        ->and(SiteIdentity::description('ar'))->toBe('وصف عام')
        ->and(SiteIdentity::footer('ar'))->toBe('جميع الحقوق محفوظة');

    $this->get('/en')->assertOk()->assertSee('<meta name="description" content="An English description">', false)->assertSee('<p class="q-footer__copy">All rights reserved</p>', false);
    $this->get('/')->assertOk()->assertSee('<meta name="description" content="وصف عام">', false);
    $this->get('/en/feed')->assertOk()->assertSee('<description>An English description</description>', false);
});

it('links categories and tags across languages for hreflang and the sitemap', function () {
    $news = Category::query()->create(['name' => 'أخبار', 'slug' => 'akhbar', 'locale' => 'ar']);
    $english = Category::query()->create(['name' => 'News', 'slug' => 'news', 'locale' => 'en']);
    $lonely = Category::query()->create(['name' => 'Other', 'slug' => 'other', 'locale' => 'en']);
    $tagAr = Tag::query()->create(['name' => 'تقنية', 'slug' => 'tiqniya', 'locale' => 'ar']);
    $tagEn = Tag::query()->create(['name' => 'Tech', 'slug' => 'tech', 'locale' => 'en']);
    $this->ar->tags()->attach($tagAr);
    $this->en->tags()->attach($tagEn);

    expect(TermTranslations::link($news, $english))->toBeTrue()
        ->and(TermTranslations::link($news, $tagEn))->toBeFalse()
        ->and(TermTranslations::link($news, $news))->toBeFalse()
        ->and(TermTranslations::link($tagAr, $tagEn))->toBeTrue()
        ->and(TermTranslations::of($english->refresh())->keys()->sort()->values()->all())->toBe(['ar', 'en']);

    $this->get('/en/category/news')->assertOk()
        ->assertSee('<link rel="alternate" hreflang="ar" href="'.url('/category/akhbar').'">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/category/news').'">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/category/akhbar').'">', false);

    $this->get('/en/category/other')->assertOk()->assertDontSee('<link rel="alternate" hreflang', false);
    $this->get('/search?q=x')->assertDontSee('<link rel="alternate" hreflang', false);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($sitemap)->toContain('xmlns:xhtml="http://www.w3.org/1999/xhtml"')
        ->toContain('<xhtml:link rel="alternate" hreflang="en" href="'.url('/en/category/news').'"/>')
        ->toContain('<xhtml:link rel="alternate" hreflang="ar" href="'.url('/tag/tiqniya').'"/>')
        ->toContain('<xhtml:link rel="alternate" hreflang="x-default" href="'.url('/blog/maqal').'"/>')
        ->toContain('<xhtml:link rel="alternate" hreflang="en" href="'.url('/en/blog/article').'"/>');

    TermTranslations::unlink($english->refresh());

    expect($news->refresh()->translation_group)->toBeNull()
        ->and($lonely->refresh()->translation_group)->toBeNull();
});

it('lists no alternates on a single-language site', function () {
    app(Settings::class)->set('languages.enabled', ['ar']);

    expect($this->get('/sitemap.xml')->assertOk()->getContent())->not->toContain('<xhtml:link');
});

it('formats numbers, money, percentages and dates by language and digit setting', function () {
    app()->setLocale('en');

    expect(LocaleFormat::number(1234567.891, 2))->toBe('1,234,567.89')
        ->and(LocaleFormat::currency(1500, 'USD'))->toBe('$1,500.00')
        ->and(LocaleFormat::percent(0.25))->toBe('25%')
        ->and(LocaleFormat::number('abc'))->toBe('')
        ->and(LocaleFormat::currency(5, 'bad!'))->toBe('')
        ->and(LocaleFormat::date('2026-03-05 12:00:00', 'd MMMM y'))->toBe('5 March 2026');

    app()->setLocale('ar');

    expect(LocaleFormat::date('2026-03-05 12:00:00', 'MMMM'))->toBe('مارس')
        ->and(LocaleFormat::number(12))->toBe('12');

    app(Settings::class)->set('datetime.numerals', 'arabic');

    expect(LocaleFormat::number(12))->toBe('١٢');
})->skip(! class_exists(NumberFormatter::class), 'intl is not installed');

it('lets sandboxed themes use the formatting filters', function () {
    app()->setLocale('en');
    $theme = app(\App\Themes\ThemeManager::class)->find('qalam-default');
    $twig = app(\App\Themes\TwigFactory::class)->make($theme, []);

    expect($twig->createTemplate('{{ 1234|number }} {{ 0.5|percent }} {{ 10|currency("USD") }} {{ "2026-03-05"|local_date("y") }}')->render())
        ->toBe('1,234 50% $10.00 2026');
})->skip(! class_exists(NumberFormatter::class), 'intl is not installed');
