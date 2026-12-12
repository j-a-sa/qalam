<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A passkey (WebAuthn credential) someone can sign in with. Only its public key is stored. */
class Passkey extends Model
{
    protected $fillable = ['user_id', 'name', 'credential_hash', 'credential_id', 'public_key', 'sign_count', 'transports', 'last_used_at'];

    protected $hidden = ['credential_id', 'public_key', 'credential_hash'];

    protected function casts(): array
    {
        return ['transports' => 'array', 'last_used_at' => 'datetime', 'sign_count' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
