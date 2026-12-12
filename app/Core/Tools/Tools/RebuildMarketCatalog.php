<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Tools\Tool;
use App\Marketplace\MarketCatalog;
use App\Models\ToolRun;
use RuntimeException;

/**
 * Clears and rebuilds the marketplace catalog cache through MarketCatalog::rebuild() (the same as the
 * Marketplace page's Refresh button), then warms the first catalog page of plugins and themes.
 */
class RebuildMarketCatalog extends Tool
{
    public function key(): string
    {
        return 'market_catalog';
    }

    public function prepare(ToolRun $run): void
    {
        $run->total = 1;
    }

    public function step(ToolRun $run): bool
    {
        if (! MarketCatalog::rebuild()) {
            throw new RuntimeException(__('tools.errors.market', ['error' => __('market.errors.unreachable')]));
        }

        $catalog = app(MarketCatalog::class);
        $items = 0;
        $errors = 0;

        foreach (['plugin', 'theme'] as $type) {
            $page = $catalog->items($type);
            $errors += $page['error'] !== null ? 1 : 0;
            $items += count((array) ($page['data'] ?? []));
        }

        if ($errors === 2) {
            throw new RuntimeException(__('tools.errors.market', ['error' => __('market.errors.unreachable')]));
        }

        $updates = count($catalog->updates(fetch: false)['updates']);

        $run->progress = 1;
        $run->affected = $items;
        $run->result = ['items' => $items, 'updates' => $updates];

        return true;
    }
}
