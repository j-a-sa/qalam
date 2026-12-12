<?php

use App\Marketplace\Changelog;

it('splits a combined "Arabic. English." changelog by locale', function () {
    $text = 'التحويلات: إضافة ‎/path/‎ تعرض الآن رسالة واضحة، وحالة الأحرف لا تُحتسب. Redirects: adding /path/ now shows a clear message, and letter case is ignored.';

    expect(Changelog::forLocale($text, 'ar'))->toBe('التحويلات: إضافة ‎/path/‎ تعرض الآن رسالة واضحة، وحالة الأحرف لا تُحتسب.')
        ->and(Changelog::forLocale($text, 'en'))->toBe('Redirects: adding /path/ now shows a clear message, and letter case is ignored.');
});

it('keeps Latin words inside the Arabic half', function () {
    $text = 'اسم الموقع يمكن أن يختلف حسب اللغة (فلتر site.identity). The site title can differ per language (site.identity filter).';

    expect(Changelog::forLocale($text, 'ar'))->toBe('اسم الموقع يمكن أن يختلف حسب اللغة (فلتر site.identity).')
        ->and(Changelog::forLocale($text, 'en'))->toBe('The site title can differ per language (site.identity filter).');
});

it('reads {ar,en} arrays and JSON strings, falling back to the other language', function () {
    expect(Changelog::forLocale(['ar' => 'إصلاحات', 'en' => 'Fixes'], 'en'))->toBe('Fixes')
        ->and(Changelog::forLocale('{"ar":"إصلاحات","en":"Fixes"}', 'ar'))->toBe('إصلاحات')
        ->and(Changelog::forLocale(['ar' => 'إصلاحات', 'en' => ''], 'en'))->toBe('إصلاحات');
});

it('returns text as-is when it cannot be split', function (string $text) {
    expect(Changelog::forLocale($text, 'en'))->toBe($text)
        ->and(Changelog::forLocale($text, 'ar'))->toBe($text);
})->with([
    'arabic only' => ['تحسينات عامة.'],
    'english only' => ['General improvements.'],
    'no sentence break' => ['تحسينات Improvements'],
    'arabic after english' => ['Fixes. إصلاحات.'],
]);
