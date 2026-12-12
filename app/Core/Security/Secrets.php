<?php

declare(strict_types=1);

namespace App\Core\Security;

use Illuminate\Support\Facades\Crypt;
use Throwable;

final class Secrets
{
    public const PREFIX = 'enc:';

    public static function encrypt(string $value): string
    {
        return self::PREFIX.Crypt::encryptString($value);
    }

    public static function isEncrypted(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    public static function decrypt(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        if (! self::isEncrypted($value)) {
            return $value;
        }

        try {
            return Crypt::decryptString(substr($value, strlen(self::PREFIX)));
        } catch (Throwable) {
            return null;
        }
    }

    public static function encryptOnce(mixed $value): mixed
    {
        if (blank($value) || self::isEncrypted($value) || ! is_scalar($value)) {
            return $value;
        }

        return self::encrypt((string) $value);
    }
}
