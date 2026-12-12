<?php

namespace QalamSecurity\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use QalamSecurity\Traffic;

class TrafficController
{
    public function __invoke(Request $request): Response
    {
        $done = response('', 204, ['Cache-Control' => 'no-store']);

        if (! Traffic::enabled() || Traffic::bot((string) $request->userAgent())) {
            return $done;
        }

        $payload = json_decode(mb_substr((string) $request->getContent(), 0, 4096), true);
        $path = is_array($payload) && is_string($payload['p'] ?? null) ? $payload['p'] : '';
        $referrer = is_array($payload) && is_string($payload['r'] ?? null) ? $payload['r'] : '';

        if (! str_starts_with($path, '/') || str_starts_with($path, '//') || strlen($path) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $path)) {
            return $done;
        }

        if ($referrer !== '' && (! preg_match('#^https?://#i', $referrer) || filter_var($referrer, FILTER_VALIDATE_URL) === false)) {
            $referrer = '';
        }

        Traffic::record('view', $request, 200, $path, $referrer);

        return $done;
    }
}
