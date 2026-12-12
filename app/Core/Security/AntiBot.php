<?php

declare(strict_types=1);

namespace App\Core\Security;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

final class AntiBot
{
    public const TOKEN = '_t';

    public const HONEYPOT = '_website';

    public const MAX_AGE = 6 * 3600;

    public static function token(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    public static function timely(mixed $token, int $minSeconds): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $issued = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            return false;
        }

        $age = now()->timestamp - $issued;

        return $issued > 0 && $age >= $minSeconds && $age <= self::MAX_AGE;
    }

    public static function passes(Request $request, int $minSeconds): bool
    {
        return blank($request->input(self::HONEYPOT)) && self::timely($request->input(self::TOKEN), $minSeconds);
    }
}
