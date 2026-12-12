<?php

declare(strict_types=1);

namespace App\Core\Business;

use InvalidArgumentException;

/** ZATCA QR payload: tag-length-value fields, base64 encoded. A value over 255 bytes is refused. */
final class ZatcaTlv
{
    public static function encode(array $tags): string
    {
        $out = '';

        foreach ($tags as $tag => $value) {
            $value = (string) $value;
            $length = strlen($value);

            if ($length > 255) {
                throw new InvalidArgumentException("QR tag {$tag} is longer than 255 bytes.");
            }

            $out .= chr((int) $tag).chr($length).$value;
        }

        return base64_encode($out);
    }

    public static function decode(string $base64): array
    {
        $raw = base64_decode($base64, true);
        $tags = [];
        $i = 0;

        if ($raw === false) {
            return [];
        }

        while ($i + 2 <= strlen($raw)) {
            $tag = ord($raw[$i]);
            $length = ord($raw[$i + 1]);
            $tags[$tag] = substr($raw, $i + 2, $length);
            $i += 2 + $length;
        }

        return $tags;
    }

    public static function phase1(string $seller, string $vat, string $timestamp, string $total, string $vatTotal): string
    {
        return self::encode([1 => $seller, 2 => $vat, 3 => $timestamp, 4 => $total, 5 => $vatTotal]);
    }
}
