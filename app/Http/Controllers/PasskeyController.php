<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Audit\Audit;
use App\Core\Security\LoginThrottle;
use App\Core\Security\PasskeyException;
use App\Core\Security\Passkeys;
use App\Core\Security\PasswordConfirmation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The JSON endpoints the browser calls to create a passkey and to sign in with one. */
class PasskeyController extends Controller
{
    public function registrationOptions(Request $request): JsonResponse
    {
        abort_unless(Passkeys::enabled() && $request->user() instanceof User, 404);
        abort_if($request->user()->isDemoAccount() || ! PasswordConfirmation::confirmed(), 403);

        return response()->json(Passkeys::registrationOptions($request->user()));
    }

    public function register(Request $request): JsonResponse
    {
        abort_unless(Passkeys::enabled() && $request->user() instanceof User, 404);
        abort_if($request->user()->isDemoAccount() || ! PasswordConfirmation::confirmed(), 403);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'response' => ['required', 'array'],
            'response.clientDataJSON' => ['required', 'string', 'max:8192'],
            'response.attestationObject' => ['required', 'string', 'max:65536'],
            'response.transports' => ['nullable', 'array', 'max:10'],
        ]);

        try {
            $passkey = Passkeys::register($request->user(), (string) ($data['name'] ?? ''), $data['response']);
        } catch (PasskeyException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $codes = Passkeys::hasRecoveryCodes($request->user()) ? [] : Passkeys::newRecoveryCodes($request->user());

        return response()->json(['id' => $passkey->getKey(), 'name' => $passkey->name, 'recovery_codes' => $codes]);
    }

    public function loginOptions(): JsonResponse
    {
        abort_unless(Passkeys::enabled(), 404);

        return response()->json(Passkeys::loginOptions());
    }

    public function login(Request $request): JsonResponse
    {
        abort_unless(Passkeys::enabled(), 404);

        $data = $request->validate([
            'response' => ['required', 'array'],
            'response.id' => ['required', 'string', 'max:2048'],
            'response.clientDataJSON' => ['required', 'string', 'max:8192'],
            'response.authenticatorData' => ['required', 'string', 'max:8192'],
            'response.signature' => ['required', 'string', 'max:8192'],
        ]);

        if (LoginThrottle::lockedUntil('', $request->ip()) !== null) {
            return response()->json(['message' => __('security.passkeys.failed')], 429);
        }

        try {
            $user = Passkeys::verify($data['response']);
        } catch (PasskeyException $e) {
            Audit::record('auth.passkey_failed');

            return response()->json(['message' => $e->getMessage()], 422);
        }

        $panel = Filament::getPanel('admin');

        if (! $user->canAccessPanel($panel)) {
            return response()->json(['message' => __('security.passkeys.no_access')], 403);
        }

        Filament::auth()->login($user);
        $request->session()->regenerate();
        $request->session()->put('qalam.passkey_verified', true);

        return response()->json(['redirect' => $panel->getUrl()]);
    }
}
