<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Cache\PageCache;
use App\Core\Tools\Tool;
use App\Http\Controllers\SeoController;
use App\Models\ToolRun;
use App\Plugins\Hooks;
use RuntimeException;

/**
 * The core sitemap (/sitemap.xml) is built on request, so "rebuilding" it means: let plugins that keep
 * their own sitemap data refresh it (action "sitemap.rebuild"), then generate the sitemap now to check
 * it builds and to report how many addresses it lists.
 */
class RebuildSitemap extends Tool
{
    public function key(): string
    {
        return 'sitemap';
    }

    public function prepare(ToolRun $run): void
    {
        $run->total = 1;
    }

    public function step(ToolRun $run): bool
    {
        Hooks::doAction('sitemap.rebuild');

        $files = app(SeoController::class)->sitemapFiles();
        $xml = implode('', $files);
        app(PageCache::class)->renew();

        if ($files === [] || ! str_contains($xml, '<urlset')) {
            throw new RuntimeException(__('tools.errors.sitemap'));
        }

        $run->progress = 1;
        $run->affected = substr_count($xml, '<url>');
        $run->result = ['urls' => $run->affected, 'url' => url('/sitemap.xml')];

        return true;
    }
}
