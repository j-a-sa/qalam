<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Security\Csp;
use App\Core\Security\CspReports;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Receives the browser's Content Security Policy reports. */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $body = (string) $request->getContent();

        if (strlen($body) <= 16384 && Csp::mode() === 'report') {
            CspReports::record((array) json_decode($body, true));
        }

        return response()->noContent();
    }
}
