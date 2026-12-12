<?php

declare(strict_types=1);

namespace App\Api;

use App\Api\Webhooks\Webhooks;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Scramble::ignoreDefaultRoutes();
    }

    public function boot(): void
    {
        RateLimiter::for('qalam-api', function (Request $request) {
            $user = $request->user('sanctum');
            $token = $user?->currentAccessToken();

            return $token !== null && isset($token->id)
                ? Limit::perMinute(ApiSettings::tokenLimit())->by('api-token:'.$token->id)
                : Limit::perMinute(ApiSettings::ipLimit())->by('api-ip:'.$request->ip());
        });

        Gate::define('viewApiDocs', fn (User $user) => $user->can('settings.manage'));

        Scramble::configure()
            ->routes(fn (Route $route) => str_starts_with($route->uri(), 'api/v1') && ! $route->isFallback)
            ->withDocumentTransformers(fn (OpenApi $openApi) => $openApi->secure(SecurityScheme::http('bearer')));

        Webhooks::register();
    }
}
