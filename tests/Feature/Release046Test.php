<?php

use App\Core\Business\Vat;
use App\Core\Content\Addresses;
use App\Core\Documents\Dates;
use App\Core\Documents\Pdf;
use App\Plugins\Hooks;

it('shares one set of VAT settings, defaulting to 15% with prices that include VAT', function () {
    expect(Vat::settings())->toBe(['registered' => true, 'rate' => 15.0, 'inclusive' => true])
        ->and(Vat::rate())->toBe(15.0);

    Hooks::filter('business.vat', fn () => ['registered' => false, 'rate' => 250, 'inclusive' => false]);

    expect(Vat::settings())->toBe(['registered' => false, 'rate' => 100.0, 'inclusive' => false])
        ->and(Vat::rate())->toBe(0.0)
        ->and(Vat::inclusive())->toBeFalse();
});

it('tells plugins when a public address moves, appears or goes away', function () {
    $seen = [];
    Hooks::action('url.moved', function (string $from, string $to) use (&$seen) {
        $seen[] = "moved $from $to";
    });
    Hooks::action('url.arrived', function (string $url) use (&$seen) {
        $seen[] = "arrived $url";
    });
    Hooks::action('url.gone', function (string $url) use (&$seen) {
        $seen[] = "gone $url";
    });

    Addresses::changed('/store/a', '/store/b');
    Addresses::changed(null, '/store/c');
    Addresses::changed('/store/c', null);
    Addresses::changed('/store/d', '/store/d');
    Addresses::changed(null, null);

    expect($seen)->toBe(['moved /store/a /store/b', 'arrived /store/c', 'gone /store/c']);
});

it('renders Arabic PDFs with the bundled font and gives Hijri dates', function () {
    $mpdf = Pdf::make('A4', sys_get_temp_dir().'/qalam-pdf-'.uniqid());
    $mpdf->WriteHTML('<p>فاتورة ضريبية</p>');

    expect(substr(Pdf::output($mpdf), 0, 5))->toBe('%PDF-')
        ->and(is_file(Pdf::font('bold')))->toBeTrue()
        ->and(Dates::gregorian(new DateTimeImmutable('2026-12-01')))->toBe('2026/12/01');

    if (class_exists(IntlDateFormatter::class)) {
        expect(Dates::hijri(new DateTimeImmutable('2026-12-01'), 'en'))->toEndWith(' AH');
    }
});

it('flattens transparent WebP logos into PNG so the PDF keeps the transparency', function () {
    $dir = sys_get_temp_dir().'/qalam-img-'.uniqid();
    mkdir($dir);
    $image = imagecreatetruecolor(40, 40);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagewebp($image, $dir.'/logo.webp', 90);

    $png = Pdf::image($dir.'/logo.webp', $dir.'/cache');
    $out = imagecreatefrompng($png);

    expect($png)->toEndWith('.png')
        ->and((imagecolorat($out, 0, 0) >> 24) & 0x7F)->toBe(127);
})->skip(! function_exists('imagewebp'), 'GD with WebP is not available');
