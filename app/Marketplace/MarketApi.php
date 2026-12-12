<?php

declare(strict_types=1);

namespace App\Marketplace;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class MarketApi
{
    public static function url(string $path): string
    {
        return rtrim((string) config('qalam.market_api'), '/').'/'.ltrim($path, '/');
    }

    public static function request(int $timeout = 8): PendingRequest
    {
        return Http::acceptJson()
            ->timeout($timeout)
            ->connectTimeout(min(3, $timeout))
            ->withUserAgent('Qalam/'.config('qalam.version'));
    }

    public static function trustedDownload(string $url, ?string $source = null): bool
    {
        $server = parse_url($source ?? (string) config('qalam.market_api'));
        $download = parse_url($url);
        $serverHost = strtolower((string) ($server['host'] ?? ''));
        $host = strtolower((string) ($download['host'] ?? ''));

        if ($serverHost === '' || $host === '' || ! is_array($download)) {
            return false;
        }

        if (! in_array($server['scheme'] ?? '', ['https', 'http'], true) || ($download['scheme'] ?? '') !== $server['scheme']) {
            return false;
        }

        if (isset($download['user']) || isset($download['pass']) || ($download['port'] ?? null) !== ($server['port'] ?? null)) {
            return false;
        }

        $labels = explode('.', $serverHost);
        $family = count($labels) > 2 && filter_var($serverHost, FILTER_VALIDATE_IP) === false ? implode('.', array_slice($labels, 1)) : $serverHost;

        return $host === $serverHost || $host === $family || str_ends_with($host, '.'.$family);
    }
}
