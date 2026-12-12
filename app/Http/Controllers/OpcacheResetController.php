<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Updater\WebOpcache;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** See WebOpcache: lets a console update clear the web server's opcache with its one-time token. */
class OpcacheResetController
{
    public function __invoke(Request $request): Response
    {
        return response()->noContent(WebOpcache::accept((string) $request->input('token')) ? 204 : 404);
    }
}
