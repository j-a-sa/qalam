<?php

use App\Core\Arabic\ArabicText;

it('normalizes Arabic for search', function (string $input, string $expected) {
    expect(ArabicText::normalize($input))->toBe($expected);
})->with([
    ['أحمد', 'احمد'],
    ['إسلام', 'اسلام'],
    ['آمنة', 'امنه'],
    ['مدرسة', 'مدرسه'],
    ['مستشفى', 'مستشفي'],
    ['مُحَمَّدٌ', 'محمد'],
    ['مـــدرسة', 'مدرسه'],
    ['عام ٢٠٢٦', 'عام 2026'],
    ['Hello, World!', 'hello world'],
]);

it('builds Arabic slugs', function (string $input, string $expected) {
    expect(ArabicText::slug($input))->toBe($expected);
})->with([
    ['مرحباً بكم في قلم', 'مرحبا-بكم-في-قلم'],
    ['الإصدار ١: الجديد!', 'الإصدار-1-الجديد'],
    ['Hello World', 'hello-world'],
    ['  --قلم--  ', 'قلم'],
    ['Test <script>alert(1)</script> post', 'test-post'],
    ['مقال <b>مهم</b> جداً', 'مقال-مهم-جدا'],
]);
