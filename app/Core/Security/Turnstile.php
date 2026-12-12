<?php

declare(strict_types=1);

namespace App\Core\Security;

use Illuminate\Support\Facades\Http;
use Throwable;

final class Turnstile
{
    public const FIELD = 'cf-turnstile-response';

    public const ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function verify(string $secret, string $token, ?string $ip): bool
    {
        if ($secret === '' || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            return Http::asForm()->timeout(8)->post(self::ENDPOINT, [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip,
            ])->json('success') === true;
        } catch (Throwable) {
            return false;
        }
    }
}
