<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Plugins\Hooks;

/**
 * Lets plugins with public pages (store products, portfolio projects) say that a page's address moved,
 * appeared or went away, so an SEO plugin can redirect the old address. Addresses are site paths such
 * as "/store/mug"; null means the page is not public.
 */
final class Addresses
{
    public static function changed(?string $before, ?string $after): void
    {
        if ($before === $after) {
            return;
        }

        try {
            if ($before !== null && $after !== null) {
                Hooks::doAction('url.moved', $before, $after);
            } elseif ($after !== null) {
                Hooks::doAction('url.arrived', $after);
            } else {
                Hooks::doAction('url.gone', $before);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
