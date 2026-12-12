<?php

declare(strict_types=1);

namespace App\Themes;

class CreditBadge
{
    public const URL = 'https://qalamcms.com';

    private const LOCK = 'display:inline-flex!important;visibility:visible!important;opacity:1!important;position:static!important;transform:none!important;filter:none!important;clip-path:none!important;pointer-events:auto!important';

    private const WRAP_LOCK = 'display:block!important;visibility:visible!important;opacity:1!important;position:static!important;transform:none!important;filter:none!important;clip-path:none!important;height:auto!important;overflow:visible!important';

    private static ?string $marker = null;

    public function enabled(): bool
    {
        return ! qalam_whitelabel_enabled();
    }

    public function marker(): string
    {
        return self::$marker ??= bin2hex(random_bytes(8));
    }

    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'ar' ? 'مدعوم بقلم' : 'Powered by Qalam';
    }

    public function render(string $variant = 'auto', ?string $footerBackground = null, ?string $locale = null): string
    {
        if (! $this->enabled()) {
            return '';
        }

        $locale ??= app()->getLocale();
        $variant = $this->resolveVariant($variant, $footerBackground);
        $label = $this->label($locale);
        $dir = $locale === 'ar' ? 'rtl' : 'ltr';

        return $this->styles()
            .'<a class="qalam-credit qalam-credit--'.$variant.'" data-qalam-credit="'.$this->marker().'" href="'.self::URL.'" target="_blank" rel="noopener" aria-label="'.$label.'" dir="'.$dir.'" style="'.self::LOCK.'">'
            .'<span class="qalam-credit__label">'.$label.'</span>'
            .$this->logo()
            .'</a>';
    }

    public function wrapped(string $variant = 'auto', ?string $footerBackground = null, ?string $locale = null): string
    {
        $badge = $this->render($variant, $footerBackground, $locale);

        return $badge === '' ? '' : '<div class="qalam-credit-wrap" style="'.self::WRAP_LOCK.'">'.$badge.'</div>';
    }

    public function present(string $html): bool
    {
        return str_contains($html, 'data-qalam-credit="'.$this->marker().'"');
    }

    public function resolveVariant(string $variant, ?string $footerBackground): string
    {
        if (in_array($variant, ['light', 'dark'], true)) {
            return $variant;
        }

        return $this->luminance($footerBackground ?? '#ffffff') < 0.5 ? 'light' : 'dark';
    }

    public function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (! preg_match('/^[0-9a-fA-F]{6}/', $hex)) {
            return 1.0;
        }

        $channels = array_map(function (string $c) {
            $v = hexdec($c) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 0, 6), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private function logo(): string
    {
        static $svg = null;

        $svg ??= trim((string) file_get_contents(resource_path('brand/qalam-mark.svg')));

        return $svg;
    }

    private function styles(): string
    {
        return '<style>'
            .'.qalam-credit-wrap{all:initial;display:block;text-align:center;padding:16px 12px}'
            .'.qalam-credit{all:initial;box-sizing:border-box;display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;border:1px solid rgba(255,255,255,.15);background:transparent;text-decoration:none;cursor:pointer;font-family:"IBM Plex Sans Arabic","Segoe UI",Tahoma,system-ui,sans-serif;line-height:1.2;transition:border-color .2s ease;vertical-align:middle}'
            .'.qalam-credit>span,.qalam-credit>span>span{all:unset;box-sizing:border-box}'
            .'.qalam-credit--light{color:#fff;border-color:rgba(255,255,255,.15)}'
            .'.qalam-credit--light:hover,.qalam-credit--light:focus-visible{border-color:rgba(255,255,255,.4)}'
            .'.qalam-credit--dark{color:#141414;border-color:rgba(0,0,0,.15)}'
            .'.qalam-credit--dark:hover,.qalam-credit--dark:focus-visible{border-color:rgba(0,0,0,.4)}'
            .'.qalam-credit:focus-visible{outline:2px solid #F3A73A;outline-offset:2px}'
            .'.qalam-credit__label{display:inline-block;font-size:12px;opacity:.7;white-space:nowrap}'
            .'.qalam-credit>.qalam-credit-mark{display:inline-block;width:22px;height:28px;flex:none;color:inherit;margin:0;padding:0;border:0;vertical-align:middle;overflow:visible}'
            .'</style>';
    }
}
