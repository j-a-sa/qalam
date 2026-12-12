<?php

namespace QalamSmtp\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * The mailbox connected with OAuth. There is at most one; the client secret and refresh token are encrypted.
 *
 * @property string $provider
 * @property string $email
 * @property string $client_id
 * @property string $client_secret
 * @property ?string $tenant
 * @property ?string $refresh_token
 * @property ?\Illuminate\Support\Carbon $connected_at
 * @property ?string $error
 * @property ?\Illuminate\Support\Carbon $error_at
 */
class OAuthAccount extends Model
{
    protected $table = 'qalam_smtp_oauth';

    protected $fillable = ['provider', 'email', 'client_id', 'client_secret', 'tenant', 'refresh_token', 'connected_at', 'error', 'error_at'];

    protected $hidden = ['client_secret', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'refresh_token' => 'encrypted',
            'connected_at' => 'datetime',
            'error_at' => 'datetime',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }

    public function connected(): bool
    {
        try {
            return filled($this->refresh_token);
        } catch (Throwable) {
            return false;
        }
    }
}
