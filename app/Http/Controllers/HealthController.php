<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Installer\Installer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * GET /qalam-health: whether the database, the cache and storage work. Used by the Docker HEALTHCHECK and by
 * uptime monitors. It runs outside the web middleware (no session, no maintenance page) and names only which
 * check failed, never why. Before installation the database and cache are not checked, so a new container is healthy.
 */
class HealthController
{
    public function __invoke(): JsonResponse
    {
        $installed = Installer::isInstalled();
        $checks = [
            'database' => ! $installed || self::passes(fn () => DB::select('select 1') !== []),
            'cache' => ! $installed || self::passes(function () {
                $key = 'qalam.health_probe.'.Str::random(12);
                Cache::put($key, '1', 60);
                $found = Cache::get($key) === '1';
                Cache::forget($key);

                return $found;
            }),
            'storage' => self::passes(function () {
                $file = storage_path('framework/qalam-health-'.Str::random(12));

                return @file_put_contents($file, (string) time()) !== false && @unlink($file);
            }),
        ];

        $ok = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $ok ? ($installed ? 'ok' : 'not_installed') : 'fail',
            'checks' => array_map(fn (bool $passed) => $passed ? 'ok' : 'fail', $checks),
        ], $ok ? 200 : 503, ['Cache-Control' => 'no-store']);
    }

    private static function passes(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (Throwable) {
            return false;
        }
    }
}
