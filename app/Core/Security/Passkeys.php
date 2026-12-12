<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Audit\Audit;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;
use Throwable;

/**
 * Passkeys (WebAuthn): registering one for the signed-in person, and checking one at sign-in, either on
 * its own or as the second step after a password. Challenges live in the session and are used once.
 */
final class Passkeys
{
    private const CHALLENGE = 'qalam.passkey.challenge';

    private const TIMEOUT = 60;

    public const MAX_PER_USER = 20;

    public const RECOVERY_CODES = 8;

    public static function enabled(): bool
    {
        try {
            return (bool) SecurityConfig::get('passkeys') && Schema::hasTable('passkeys');
        } catch (Throwable) {
            return false;
        }
    }

    public static function has(User $user): bool
    {
        return self::enabled() && Passkey::query()->where('user_id', $user->getKey())->exists();
    }

    /** The options the browser needs to create a passkey for this person. */
    public static function registrationOptions(User $user): array
    {
        $webAuthn = self::webAuthn();
        $exclude = Passkey::query()->where('user_id', $user->getKey())->pluck('credential_id')->map(fn (string $id) => self::decode($id))->all();
        $args = $webAuthn->getCreateArgs(self::userHandle($user), (string) $user->email, (string) ($user->name ?: $user->email), self::TIMEOUT, 'required', 'required', null, $exclude);

        self::remember('register', $webAuthn->getChallenge(), $user->getKey());

        return json_decode((string) json_encode($args), true);
    }

    /** Checks the browser's answer and stores the new passkey. Throws a readable message when it fails. */
    public static function register(User $user, string $name, array $response): Passkey
    {
        if (Passkey::query()->where('user_id', $user->getKey())->count() >= self::MAX_PER_USER) {
            throw new PasskeyException(__('security.passkeys.too_many'));
        }

        $challenge = self::pull('register', $user->getKey());

        try {
            $data = self::webAuthn()->processCreate(
                self::decode((string) ($response['clientDataJSON'] ?? '')),
                self::decode((string) ($response['attestationObject'] ?? '')),
                $challenge,
                true,
                true,
                false,
                false,
            );
        } catch (WebAuthnException $e) {
            throw new PasskeyException(__('security.passkeys.failed'), previous: $e);
        }

        $credentialId = self::encode((string) $data->credentialId);

        if (Passkey::query()->where('credential_hash', hash('sha256', $credentialId))->exists()) {
            throw new PasskeyException(__('security.passkeys.exists'));
        }

        $passkey = Passkey::query()->create([
            'user_id' => $user->getKey(),
            'name' => mb_substr(trim($name) !== '' ? trim($name) : __('security.passkeys.default_name'), 0, 100),
            'credential_hash' => hash('sha256', $credentialId),
            'credential_id' => $credentialId,
            'public_key' => (string) $data->credentialPublicKey,
            'sign_count' => (int) ($data->signatureCounter ?? 0),
            'transports' => array_values(array_filter((array) ($response['transports'] ?? []), 'is_string')),
        ]);

        Audit::record('auth.passkey_added', $user, ['name' => $passkey->name]);

        return $passkey;
    }

    public static function hasRecoveryCodes(User $user): bool
    {
        return self::storedCodes($user) !== [];
    }

    /** New recovery codes for when no passkey is at hand. They are shown once and stored only as hashes. */
    public static function newRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => strtolower(implode('-', str_split(bin2hex(random_bytes(5)), 5))), range(1, self::RECOVERY_CODES));

        $user->forceFill(['passkey_recovery_codes' => encrypt(array_map(fn (string $code) => hash('sha256', $code), $codes))])->saveQuietly();
        Audit::record('auth.passkey_recovery_codes', $user);

        return $codes;
    }

    /** Uses up one recovery code; true when it was valid. */
    public static function useRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', strtolower(trim($code)));
        $stored = self::storedCodes($user);
        $remaining = array_values(array_filter($stored, fn (string $known) => ! hash_equals($known, $hash)));

        if (count($remaining) === count($stored)) {
            return false;
        }

        $user->forceFill(['passkey_recovery_codes' => $remaining === [] ? null : encrypt($remaining)])->saveQuietly();
        Audit::record('auth.passkey_recovery_code_used', $user, ['remaining' => count($remaining)]);

        return true;
    }

    private static function storedCodes(User $user): array
    {
        $stored = $user->getAttribute('passkey_recovery_codes');

        try {
            return is_string($stored) && $stored !== '' ? array_values(array_filter((array) decrypt($stored), 'is_string')) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** The options for signing in with any passkey on this device (the browser lists them). */
    public static function loginOptions(): array
    {
        $webAuthn = self::webAuthn();
        $args = $webAuthn->getGetArgs([], self::TIMEOUT, true, true, true, true, true, 'required');

        self::remember('login', $webAuthn->getChallenge());

        return json_decode((string) json_encode($args), true);
    }

    /**
     * Checks a signed answer and returns the person it belongs to. When $user is given (the second step
     * after a password), the passkey must be one of theirs.
     */
    public static function verify(array $response, ?User $user = null): User
    {
        $challenge = self::pull('login');
        $credentialId = (string) ($response['id'] ?? '');
        $passkey = $credentialId !== '' ? Passkey::query()->with('user')->where('credential_hash', hash('sha256', self::encode(self::decode($credentialId))))->first() : null;

        if (! $passkey || ! $passkey->user || ($user && ! $passkey->user->is($user))) {
            throw new PasskeyException(__('security.passkeys.unknown'));
        }

        $webAuthn = self::webAuthn();

        try {
            $webAuthn->processGet(
                self::decode((string) ($response['clientDataJSON'] ?? '')),
                self::decode((string) ($response['authenticatorData'] ?? '')),
                self::decode((string) ($response['signature'] ?? '')),
                $passkey->public_key,
                $challenge,
                $passkey->sign_count > 0 ? $passkey->sign_count : null,
                true,
                true,
            );
        } catch (WebAuthnException $e) {
            throw new PasskeyException(__('security.passkeys.failed'), previous: $e);
        }

        $passkey->forceFill(['sign_count' => (int) ($webAuthn->getSignatureCounter() ?? $passkey->sign_count), 'last_used_at' => now()])->saveQuietly();

        return $passkey->user;
    }

    public static function remove(User $user, int $id): bool
    {
        $passkey = Passkey::query()->where('user_id', $user->getKey())->whereKey($id)->first();

        if (! $passkey) {
            return false;
        }

        $passkey->delete();
        Audit::record('auth.passkey_removed', $user, ['name' => $passkey->name]);

        return true;
    }

    public static function rpId(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost());
    }

    private static function webAuthn(): WebAuthn
    {
        return new WebAuthn((string) (config('app.name') ?: 'Qalam'), self::rpId(), null, true);
    }

    private static function userHandle(User $user): string
    {
        return substr(hash_hmac('sha256', 'passkey-user:'.$user->getKey(), (string) config('app.key'), true), 0, 32);
    }

    private static function remember(string $purpose, ByteBuffer $challenge, mixed $user = null): void
    {
        session()->put(self::CHALLENGE, ['purpose' => $purpose, 'challenge' => $challenge->getHex(), 'user' => $user, 'expires' => now()->addSeconds(self::TIMEOUT * 5)->getTimestamp()]);
    }

    private static function pull(string $purpose, mixed $user = null): ByteBuffer
    {
        $stored = session()->pull(self::CHALLENGE);

        if (! is_array($stored) || ($stored['purpose'] ?? null) !== $purpose || (int) ($stored['expires'] ?? 0) < now()->getTimestamp() || ($user !== null && ($stored['user'] ?? null) !== $user)) {
            throw new PasskeyException(__('security.passkeys.expired'));
        }

        return ByteBuffer::fromHex((string) $stored['challenge']);
    }

    private static function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    }

    private static function encode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
