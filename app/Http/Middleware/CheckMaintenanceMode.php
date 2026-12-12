<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Maintenance\MaintenanceMode;
use App\Core\Maintenance\MaintenancePage;
use App\Http\Controllers\FrontendController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Core maintenance / coming-soon mode for the public site: the `frontend` route group and every plugin
 * routes.php (PluginManager). The admin panel, login, installer, Livewire, /up and static files are
 * never blocked.
 */
class CheckMaintenanceMode
{
    public function __construct(private readonly MaintenanceMode $maintenance) {}

    public function handle(Request $request, Closure $next): Response
    {
        $mode = $this->maintenance->mode();

        if ($mode === 'off' || MaintenanceMode::alwaysPasses($request)) {
            return $next($request);
        }

        // While a mode is on, nothing may land in the page cache: not even pages rendered for an
        // allowed IP or a previewer, which the static cache would then serve to everyone.
        $request->attributes->set('qalam.no_cache', true);

        if ($this->maintenance->tokenMatches(qalam_query_string(MaintenanceMode::QUERY))) {
            $response = new RedirectResponse($request->url());
            $response->headers->setCookie(Cookie::create(
                MaintenanceMode::COOKIE, $this->maintenance->cookieValue(), now()->addDays(7), '/', null, $request->isSecure(), true, false, 'Lax',
            ));
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }

        if ($this->maintenance->userBypasses($request->user())
            || $this->maintenance->healthCheck($request)
            || $this->maintenance->hasValidCookie($request)
            || $this->maintenance->ipAllowed($request->ip())) {
            $response = $next($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        }

        $page = app(MaintenancePage::class);

        if ($request->is('robots.txt')) {
            return $page->robots($mode);
        }

        FrontendController::bootLocale();

        return $page->response($mode);
    }

    /**
     * Core owns maintenance mode now. If the old qalam-redirect-maintenance plugin is still active
     * (re-activated, or an old version), drop its frontend hooks so it can never render a second page.
     */
}
