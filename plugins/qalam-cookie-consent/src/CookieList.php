<?php

namespace QalamCookieConsent;

final class CookieList
{
    public const PLACEHOLDER = '{{cookie-list}}';

    /** Replaces a paragraph that holds only {{cookie-list}} with the cookie table of the latest scan. */
    public static function expand(string $html): string
    {
        if (! str_contains($html, self::PLACEHOLDER)) {
            return $html;
        }

        return (string) preg_replace_callback('~<p(?:\s[^>]*)?>\s*\{\{cookie-list\}\}\s*</p>~i', fn () => self::render(), $html);
    }

    public static function render(?string $locale = null): string
    {
        $locale = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
        $t = fn (string $key) => e(__('qalam-cookie-consent::messages.'.$key, [], $locale));
        $html = '<div class="qalam-cookie-list">';

        foreach (Store::byCategory() as $category => $rows) {
            $html .= '<h3>'.$t($category).'</h3><table><thead><tr><th>'.$t('col_name').'</th><th>'.$t('col_provider').'</th><th>'.$t('col_purpose').'</th><th>'.$t('col_duration').'</th></tr></thead><tbody>';

            foreach ($rows as $row) {
                $html .= '<tr><td dir="ltr"><code>'.e($row['name']).'</code></td><td>'.e($row['provider']).'</td><td>'.e(Store::text($row['purpose'], $locale)).'</td><td>'.e(Store::text($row['duration'], $locale)).'</td></tr>';
            }

            $html .= '</tbody></table>';
        }

        $scanned = Store::get()['result']['scanned_at'] ?? null;

        if (is_string($scanned) && strtotime($scanned)) {
            $html .= '<p><small>'.e(__('qalam-cookie-consent::messages.list_updated', ['date' => date('Y-m-d', strtotime($scanned))], $locale)).'</small></p>';
        }

        return $html.'</div>';
    }
}
