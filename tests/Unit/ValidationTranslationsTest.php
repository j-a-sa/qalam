<?php

function validationKeys(array $lines, string $prefix = ''): array
{
    $keys = [];

    foreach ($lines as $key => $value) {
        if (is_array($value) && ! in_array($key, ['custom', 'attributes'], true)) {
            $keys = [...$keys, ...validationKeys($value, $prefix.$key.'.')];
        } else {
            $keys[] = $prefix.$key;
        }
    }

    return $keys;
}

it('translates every Laravel validation rule into Arabic', function () {
    $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
    $arabic = require base_path('lang/ar/validation.php');

    expect(array_values(array_diff(validationKeys($english), validationKeys($arabic))))->toBe([]);

    foreach (validationKeys($arabic) as $key) {
        if (! in_array($key, ['custom', 'attributes'], true)) {
            expect(data_get($arabic, $key))->toBeString()->toMatch('/\p{Arabic}/u');
        }
    }
});

it('shows the Arabic message for an invalid IP address', function () {
    app()->setLocale('ar');

    $errors = validator(['ip' => 'nope'], ['ip' => 'ip'])->errors();

    expect($errors->first('ip'))->toContain('عنوان IP');
});
