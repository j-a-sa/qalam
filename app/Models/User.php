<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    use HasRoles {
        hasPermissionTo as private roleHasPermissionTo;
    }

    protected $fillable = ['name', 'email', 'password', 'locale', 'slug', 'bio'];

    /** Set by the sign-up page only: every other account is created by someone trusted, so its email counts as verified. */
    public bool $signingUp = false;

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if ($user->email_verified_at === null && ! $user->signingUp) {
                $user->email_verified_at = now();
            }
        });

        static::saving(function (User $user) {
            if ($user->slug === null || $user->slug === '' || $user->isDirty('slug')) {
                $base = \App\Core\Arabic\ArabicText::slug((string) ($user->slug ?: $user->name)) ?: 'author';
                $slug = $base;
                $i = 2;

                while (static::query()->where('slug', $slug)->whereKeyNot($user->id)->exists()) {
                    $slug = $base.'-'.$i++;
                }

                $user->slug = $slug;
            }
        });
    }

    /** The public author page (shown only once the user has published a post). */
    public function authorUrl(): ?string
    {
        return $this->slug ? url('/'.\App\Content\Permalinks::base('author').'/'.rawurlencode($this->slug)) : null;
    }

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'passkey_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->can('access admin');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'author_id');
    }

    public function preferredLocale(): string
    {
        return array_key_exists((string) $this->locale, config('qalam.locales')) ? $this->locale : config('app.locale');
    }

    /** The public demo administrator never gets users or update permissions (Spatie's gate checks this first). */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        $name = is_string($permission) ? $permission : ($permission->name ?? null);

        if (is_string($name) && in_array($name, \App\Demo\DemoGuard::DENIED_ABILITIES, true) && $this->isDemoAdmin()) {
            return false;
        }

        return $this->roleHasPermissionTo($permission, $guardName);
    }

    /** One of the public demo accounts (editor or administrator). */
    public function isDemoAccount(): bool
    {
        return (bool) config('qalam.demo.enabled')
            && (strcasecmp((string) $this->email, (string) config('qalam.demo.email')) === 0 || $this->isDemoAdmin());
    }

    /** The public demo administrator: may look everywhere but only change content. */
    public function isDemoAdmin(): bool
    {
        return (bool) config('qalam.demo.enabled') && strcasecmp((string) $this->email, (string) config('qalam.demo.admin_email')) === 0;
    }
}
