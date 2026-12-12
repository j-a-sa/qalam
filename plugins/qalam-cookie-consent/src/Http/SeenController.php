<?php

namespace QalamCookieConsent\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use QalamCookieConsent\Plugin;
use QalamCookieConsent\Store;

class SeenController
{
    /**
     * Cookie names (never values) the banner script read from an administrator's browser. The route
     * sits in the "web" group, so the session and its CSRF token protect it like any admin form.
     */
    public function __invoke(Request $request): Response
    {
        abort_unless(Plugin::canReport($request->user()), 403);

        $names = $request->input('names');
        abort_unless(is_array($names) && count($names) <= 100, 422);

        Store::seen(array_values(array_filter($names, 'is_string')));

        return response()->noContent();
    }
}
