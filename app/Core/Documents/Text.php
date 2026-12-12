<?php

declare(strict_types=1);

namespace App\Core\Documents;

final class Text
{
    public static function digits(?string $value): string
    {
        return preg_replace('/\D/', '', \App\Core\Arabic\ArabicText::toLatinDigits((string) $value)) ?? '';
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function lines(mixed $value): string
    {
        return nl2br(self::e(trim((string) $value)), false);
    }

    public static function quantity(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ','), '0'), '.');
    }

    public static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
