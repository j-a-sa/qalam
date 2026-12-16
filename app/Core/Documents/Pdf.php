<?php

declare(strict_types=1);

namespace App\Core\Documents;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The PDF engine shared by business documents (invoices, quotations): mPDF set up for Arabic with the
 * IBM Plex Sans Arabic font that ships with Qalam, and images made safe for it.
 */
final class Pdf
{
    public static function make(string $paper, string $tempDir): Mpdf
    {
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => in_array($paper, ['A4', 'Letter'], true) ? $paper : 'A4',
            'margin_top' => 12,
            'margin_bottom' => 16,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_footer' => 7,
            'tempDir' => $tempDir,
            'fontDir' => [self::fontDir()],
            'fontdata' => [
                'plex' => [
                    'R' => 'IBMPlexSansArabic-Regular.ttf',
                    'B' => 'IBMPlexSansArabic-Bold.ttf',
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'default_font' => 'plex',
            'directionality' => 'rtl',
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'useSubstitutions' => false,
            'showImageErrors' => false,
            'whitelistStreamWrappers' => [],
            'img_dpi' => 150,
        ]);
    }

    public static function output(Mpdf $mpdf): string
    {
        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    public static function fontDir(): string
    {
        return resource_path('fonts');
    }

    /** The document font file for the HTML view ("regular" or "bold"). */
    public static function font(string $weight): string
    {
        return self::fontDir().'/IBMPlexSansArabic-'.($weight === 'bold' ? 'Bold' : 'Regular').'.ttf';
    }

    /**
     * A logo, signature or stamp as a PNG of at most 1200 px whose transparent pixels are plain
     * transparent white, which mPDF draws reliably. Unreadable images are left as they are.
     */
    public static function image(?string $path, string $tempDir): ?string
    {
        if (! is_string($path) || $path === '' || ! is_file($path)) {
            return null;
        }

        if (! function_exists('imagecreatefromstring')) {
            return $path;
        }

        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $target = rtrim($tempDir, '/').'/img-'.md5($path.'|'.filemtime($path).'|'.filesize($path)).'.png';

        if (is_file($target)) {
            return $target;
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if ($source === false) {
            return $path;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1.0, 1200 / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, 127));

        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }

        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        for ($x = 0; $x < $w; $x++) {
            for ($y = 0; $y < $h; $y++) {
                $rgba = imagecolorat($canvas, $x, $y);

                if ((($rgba >> 24) & 0x7F) === 127) {
                    imagesetpixel($canvas, $x, $y, imagecolorallocatealpha($canvas, 255, 255, 255, 127));
                }
            }
        }

        imagepng($canvas, $target, 6);

        return is_file($target) ? $target : $path;
    }
}
