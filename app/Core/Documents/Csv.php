<?php

declare(strict_types=1);

namespace App\Core\Documents;

final class Csv
{
    public static function cell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    public static function row(array $values): array
    {
        return array_map(self::cell(...), $values);
    }
}
