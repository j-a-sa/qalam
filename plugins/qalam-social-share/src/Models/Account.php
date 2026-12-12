<?php

namespace QalamSocialShare\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * A social account the site posts to, one per network. Tokens, passwords and signing secrets live in
 * "secrets", which is encrypted as a whole and never sent back to the browser.
 *
 * @property string $network
 * @property ?string $name
 * @property ?array $settings
 * @property ?array $secrets
 * @property bool $auto
 * @property string $status
 * @property ?string $error
 * @property ?\Illuminate\Support\Carbon $error_at
 * @property ?\Illuminate\Support\Carbon $token_expires_at
 * @property ?\Illuminate\Support\Carbon $connected_at
 */
class Account extends Model
{
    public const CONNECTED = 'connected';

    public const RECONNECT = 'reconnect';

    protected $table = 'qalam_social_share_accounts';

    protected $fillable = ['network', 'name', 'settings', 'secrets', 'auto', 'status', 'error', 'error_at', 'token_expires_at', 'connected_at'];

    protected $hidden = ['secrets'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'secrets' => 'encrypted:array',
            'auto' => 'boolean',
            'error_at' => 'datetime',
            'token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
        ];
    }

    public static function for(string $network): ?self
    {
        return static::query()->where('network', $network)->first();
    }

    public function usable(): bool
    {
        return $this->status === self::CONNECTED;
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /** A stored secret, or '' when it is missing or can no longer be decrypted (the app key changed). */
    public function secret(string $key): string
    {
        try {
            return (string) ($this->secrets[$key] ?? '');
        } catch (Throwable) {
            return '';
        }
    }

    /** @param  array<string, ?string>  $values */
    public function putSecrets(array $values): void
    {
        try {
            $current = (array) $this->secrets;
        } catch (Throwable) {
            $current = [];
        }

        $this->secrets = array_merge($current, array_filter($values, fn ($value) => $value !== null && $value !== ''));
    }

    public function needsReconnect(string $reason): void
    {
        $this->forceFill(['status' => self::RECONNECT, 'error' => mb_substr($reason, 0, 500), 'error_at' => now()])->save();
    }

    public function healthy(): void
    {
        if ($this->status !== self::CONNECTED || $this->error !== null) {
            $this->forceFill(['status' => self::CONNECTED, 'error' => null, 'error_at' => null])->save();
        }
    }
}
