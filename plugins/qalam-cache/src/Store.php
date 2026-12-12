<?php

namespace QalamCache;

use App\Core\Cache\PageCache;
use App\Core\Cache\PageCacheServer;
use Illuminate\Support\Facades\File;

final class Store
{
    public static function stats(): array
    {
        $dir = PageCacheServer::directory(base_path());
        $count = 0;
        $bytes = 0;
        $fresh = 0;
        $oldest = null;

        if (is_dir($dir)) {
            foreach (File::allFiles($dir) as $file) {
                if ($file->getExtension() !== 'html') {
                    continue;
                }

                $count++;
                $bytes += $file->getSize();
                $mtime = $file->getMTime();
                $fresh += $mtime >= time() - PageCacheServer::TTL ? 1 : 0;
                $oldest = $oldest === null ? $mtime : min($oldest, $mtime);
            }
        }

        return ['count' => $count, 'fresh' => $fresh, 'bytes' => $bytes, 'oldest' => $oldest];
    }

    public static function purgeAll(): void
    {
        app(PageCache::class)->flush();
    }

    public static function purgeUrl(string $url): bool
    {
        return app(PageCache::class)->forgetUrl($url);
    }

    public static function isCached(string $url): bool
    {
        return app(PageCache::class)->has($url, 300);
    }
}
