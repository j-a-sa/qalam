<?php

declare(strict_types=1);

namespace App\Demo;

use RuntimeException;

final class CoverArt
{
    public const PALETTES = [
        ['#0f3d3e', '#1f6f6b', '#e3a23b'],
        ['#123c69', '#2f6f9f', '#f2c14e'],
        ['#3d1f4f', '#7a3e7a', '#f29e4c'],
        ['#1d3b2a', '#3f7d56', '#e9c46a'],
        ['#5a1e1e', '#a23b2a', '#f4d35e'],
        ['#1b1b3a', '#3a3a7a', '#5ec2b7'],
        ['#0b3c49', '#0f7173', '#f7b267'],
        ['#2b2d42', '#4a4e69', '#ef8354'],
        ['#073b3a', '#0b6e4f', '#fca311'],
        ['#33202a', '#7d4e57', '#d7b377'],
    ];

    public static function render(string $path, int $seed, int $width = 1600, int $height = 900): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('GD is required to draw demo images.');
        }

        mt_srand($seed);
        [$from, $to, $accent] = array_map([self::class, 'rgb'], self::PALETTES[$seed % count(self::PALETTES)]);

        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, true);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x += 4) {
                $t = min(1, max(0, ($x / $width) * 0.55 + ($y / $height) * 0.45));
                $color = imagecolorallocate($image, ...self::mix($from, $to, $t));
                imagefilledrectangle($image, $x, $y, $x + 3, $y, $color);
            }
        }

        for ($i = 0; $i < 7; $i++) {
            $size = mt_rand((int) ($height * 0.25), (int) ($height * 1.1));
            $color = imagecolorallocatealpha($image, ...[...($i % 3 === 0 ? $accent : [255, 255, 255]), mt_rand(100, 118)]);
            imagefilledellipse($image, mt_rand(-200, $width + 200), mt_rand(-200, $height + 200), $size, $size, $color);
        }

        imagesetthickness($image, 3);
        $line = imagecolorallocatealpha($image, ...[...$accent, 40]);

        for ($i = 0; $i < 4; $i++) {
            $cx = mt_rand((int) ($width * 0.15), (int) ($width * 0.85));
            $cy = mt_rand((int) ($height * 0.2), (int) ($height * 0.8));
            $r = mt_rand(140, 420);
            imagearc($image, $cx, $cy, $r, $r, mt_rand(0, 180), mt_rand(200, 360), $line);
        }

        $dot = imagecolorallocatealpha($image, 255, 255, 255, 95);

        for ($x = 40; $x < $width; $x += 48) {
            for ($y = 40; $y < $height; $y += 48) {
                imagefilledellipse($image, $x, $y, 4, 4, $dot);
            }
        }

        $dir = dirname($path);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        imagejpeg($image, $path, 86);
        imagedestroy($image);
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function mix(array $a, array $b, float $t): array
    {
        return [(int) round($a[0] + ($b[0] - $a[0]) * $t), (int) round($a[1] + ($b[1] - $a[1]) * $t), (int) round($a[2] + ($b[2] - $a[2]) * $t)];
    }
}
