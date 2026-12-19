<?php

use App\Support\SiteHealth;

it('states the PHP version the bundled libraries need', function () {
    preg_match('/PHP_VERSION_ID >= (\d+)/', (string) file_get_contents(base_path('vendor/composer/platform_check.php')), $match);
    $needed = (int) $match[1];
    $bundled = intdiv($needed, 10000).'.'.(intdiv($needed, 100) % 100).'.'.($needed % 100);
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

    expect(config('qalam.requirements.php'))->toBe($bundled)
        ->and($composer['require']['php'])->toBe('^'.$bundled);
});

it('uses the same PHP minimum in Site Health', function () {
    config(['qalam.requirements.php' => '99.0.0']);

    $check = (new ReflectionMethod(SiteHealth::class, 'checkPhp'))->invoke(app(SiteHealth::class), null);

    expect($check[0])->toBe(SiteHealth::DANGER)
        ->and($check[1])->toContain('99.0.0');
});
