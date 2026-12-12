<?php

declare(strict_types=1);

use App\Core\Dates\QalamDate;
use App\Core\Settings\Settings;

if (! function_exists('qalam_date')) {
    function qalam_date(DateTimeInterface|string|int|null $date, bool $withTime = false, ?string $locale = null): string
    {
        return app(QalamDate::class)->format($date, $withTime, $locale);
    }
}

if (! function_exists('qalam_admin_date')) {
    function qalam_admin_date(DateTimeInterface|string|int|null $date, bool $withTime = true): string
    {
        return app(QalamDate::class)->format($date, $withTime);
    }
}

if (! function_exists('qalam_whitelabel_enabled')) {
    function qalam_whitelabel_enabled(): bool
    {
        return ! (bool) qalam_setting('general.show_badge', true);
    }
}

if (! function_exists('qalam_setting')) {
    function qalam_setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('qalam_plain_text')) {
    /**
     * HTML to one line of plain text. Block boundaries (paragraphs, headings, list items,
     * table cells...) become spaces so neighbouring words don't run together.
     */
    function qalam_plain_text(?string $html): string
    {
        $html = (string) preg_replace('/<(?:br|hr)\b[^>]*>|<\/(?:p|h[1-6]|li|td|th|tr|div|blockquote|pre|figcaption|figure|section|article|dt|dd|summary|details)>/i', ' ', (string) $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}

if (! function_exists('qalam_query_string')) {
    /** A query string value as a string; anything else (e.g. ?q[]=x arrays) counts as missing. */
    function qalam_query_string(string $key, string $default = ''): string
    {
        $value = request()->query($key, $default);

        return is_string($value) ? $value : $default;
    }
}

if (! function_exists('qalam_dir')) {
    function qalam_dir(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return config("qalam.locales.{$locale}.dir", 'ltr');
    }
}
