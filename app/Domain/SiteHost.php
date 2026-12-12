<?php

declare(strict_types=1);

namespace App\Domain;

class SiteHost
{
    public static function normalize(string $url): string
    {
        $url = trim($url);
        $host = parse_url(str_contains($url, '://') ? $url : 'http://'.$url, PHP_URL_HOST);
        $host = rtrim(mb_strtolower(is_string($host) ? $host : ''), '.');

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    public static function current(): string
    {
        return self::normalize((string) config('app.url'));
    }
}
