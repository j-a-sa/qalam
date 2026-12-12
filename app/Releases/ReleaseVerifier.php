<?php

declare(strict_types=1);

namespace App\Releases;

use SodiumException;

class ReleaseVerifier
{
    public function __construct(private readonly string $publicKeyBase64) {}

    public function verify(string $file, string $sha256, string $signature): bool
    {
        if (! is_file($file) || ! preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            return false;
        }

        if (! hash_equals($sha256, (string) hash_file('sha256', $file))) {
            return false;
        }

        $publicKey = base64_decode($this->publicKeyBase64, true);
        $sig = base64_decode($signature, true);

        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($sig, $sha256, $publicKey);
        } catch (SodiumException) {
            return false;
        }
    }
}
