<?php

declare(strict_types=1);

namespace App\Content;

use App\Core\Settings\Settings;

/**
 * Site-wide values (a phone number, social links, a banner image...) from field groups placed on
 * "Site options". Staff edit them on one page; every theme template gets them as `options`.
 */
final class Options
{
    public const KEY = 'fields.options';

    private static ?array $theme = null;

    public static function raw(): array
    {
        return (array) app(Settings::class)->get(self::KEY, []);
    }

    public static function store(array $state): void
    {
        app(Settings::class)->set(self::KEY, Values::normalize(ContentTypes::fieldsFor(ContentTypes::OPTIONS), $state));
        self::$theme = null;
    }

    public static function forTheme(): array
    {
        $fields = ContentTypes::fieldsFor(ContentTypes::OPTIONS);

        return $fields === [] ? [] : self::$theme ??= Values::present($fields, self::raw(), app()->getLocale());
    }

    public static function forget(): void
    {
        self::$theme = null;
    }
}
