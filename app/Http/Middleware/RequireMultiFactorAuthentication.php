<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Plugins\Hooks;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

class RequireMultiFactorAuthentication extends EnsureMultiFactorAuthenticationIsEnabled
{
    public static function required(): bool
    {
        $user = Filament::auth()->user();

        return ! $user || (bool) Hooks::applyFilters('admin.mfa_required', false, $user);
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        if (! $user || ! Hooks::applyFilters('admin.mfa_required', false, $user)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
