<?php

declare(strict_types=1);

namespace App\Core\Business;

use App\Plugins\Hooks;

/**
 * The business's VAT settings, shared by the store, invoices and quotations: whether it is registered
 * for VAT, the standard rate, and whether entered prices already include VAT. Qalam Business sets them
 * through the "business.vat" filter; without it a Saudi VAT-registered business at 15% with prices
 * that include VAT is assumed.
 */
final class Vat
{
    public const DEFAULTS = ['registered' => true, 'rate' => 15.0, 'inclusive' => true];

    /** @return array{registered: bool, rate: float, inclusive: bool} */
    public static function settings(): array
    {
        $value = Hooks::applyFilters('business.vat', self::DEFAULTS);
        $value = is_array($value) ? $value + self::DEFAULTS : self::DEFAULTS;

        return [
            'registered' => (bool) $value['registered'],
            'rate' => max(0.0, min(100.0, round((float) $value['rate'], 2))),
            'inclusive' => (bool) $value['inclusive'],
        ];
    }

    public static function registered(): bool
    {
        return self::settings()['registered'];
    }

    /** The standard rate to charge: 0 when the business is not registered for VAT. */
    public static function rate(): float
    {
        $settings = self::settings();

        return $settings['registered'] ? $settings['rate'] : 0.0;
    }

    public static function inclusive(): bool
    {
        return self::settings()['inclusive'];
    }
}
