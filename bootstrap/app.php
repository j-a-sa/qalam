<?php

use App\Api\Middleware\ApplyCorsSettings;
use App\Api\Middleware\HeadlessMode;
use App\Api\Middleware\PrepareApiRequest;
use App\Api\Middleware\RequireAbility;
use App\Api\ProblemDetails;
use App\Http\Middleware\CachePage;
use App\Http\Middleware\RedirectIfNotInstalled;
use App\Http\Middleware\SecurityHeaders;
use App\Installer\EnvironmentBootstrapper;
use Dedoc\Scramble\Scramble;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/../app/Installer/EnvironmentBootstrapper.php';

EnvironmentBootstrapper::ensureEnvFile(dirname(__DIR__));

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::get('/qalam-health', \App\Http\Controllers\HealthController::class)->name('qalam.health');
            Scramble::registerUiRoute('api/docs');
            Scramble::registerJsonSpecificationRoute('api/docs.json');
            Route::middleware('web')->group(__DIR__.'/../routes/installer.php');
            Route::middleware('web')->group(__DIR__.'/../routes/admin-update.php');
            Route::middleware('frontend')->group(__DIR__.'/../routes/web.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\AuditContext::class);
        $middleware->prepend(RedirectIfNotInstalled::class);
        $middleware->prepend(ApplyCorsSettings::class);
        $middleware->group('api', [PrepareApiRequest::class, 'throttle:qalam-api', SubstituteBindings::class]);
        $middleware->alias(['ability' => RequireAbility::class]);
        // Global (front end, admin, Livewire): nothing renders while an upgraded plugin could not be booted.
        $middleware->append(\App\Http\Middleware\PluginUpgradeGuard::class);
        $middleware->append(\App\Http\Middleware\CacheBypassCookies::class);
        $middleware->encryptCookies(except: [\App\Http\Middleware\CacheBypassCookies::SIGNED_IN, \App\Http\Middleware\CacheBypassCookies::MESSAGE]);
        $middleware->group('frontend', [
            HeadlessMode::class,
            \App\Http\Middleware\PublishDuePosts::class, // terminate(): scheduled posts without cron
            CachePage::class,
            \App\Themes\ThemePreview::class,
            \App\Http\Middleware\StartSessionWhenPresent::class,
            \App\Http\Middleware\InjectHookDebugToolbar::class,
            \App\Http\Middleware\CheckMaintenanceMode::class,
            \App\Http\Middleware\FrontendHooks::class,
            SubstituteBindings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (Throwable $e, Request $request) => ProblemDetails::applies($request) ? ProblemDetails::render($e, $request) : null);
    })
    ->create();
