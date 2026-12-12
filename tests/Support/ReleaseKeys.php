<?php

namespace Tests\Support;

final class ReleaseKeys
{
    private static ?string $keypair = null;

    public static function keypair(): string
    {
        return self::$keypair ??= sodium_crypto_sign_keypair();
    }

    public static function publicKey(): string
    {
        return base64_encode(sodium_crypto_sign_publickey(self::keypair()));
    }

    public static function sign(string $sha256): string
    {
        return base64_encode(sodium_crypto_sign_detached($sha256, sodium_crypto_sign_secretkey(self::keypair())));
    }
}
