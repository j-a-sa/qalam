<?php

namespace QalamCache;

/**
 * Lighter pages: collapses whitespace and comments in the HTML, minifies inline <style> blocks and,
 * when chosen, loads external scripts with "defer" so they no longer hold up the first paint.
 * <pre>, <textarea>, <script> and <style> contents are kept as written (styles are only minified).
 */
final class Optimizer
{
    public static function html(string $html, array $config): string
    {
        if (! $config['minify_html'] && ! $config['minify_css'] && ! $config['defer_js']) {
            return $html;
        }

        $kept = [];
        $defer = $config['defer_js'] && ! self::hasInlineScript($html);
        $original = $html;
        $html = preg_replace_callback('#<(pre|textarea|script|style)(?=[\s>])[^>]*>.*?</\1\s*>#is', function (array $m) use (&$kept, $config, $defer) {
            $block = $m[0];

            if ($config['minify_css'] && strtolower($m[1]) === 'style') {
                $block = self::css($block);
            }

            if ($defer && strtolower($m[1]) === 'script') {
                $block = self::defer($block);
            }

            $kept[] = $block;

            return "\x00".(count($kept) - 1)."\x00";
        }, $html);

        if ($html === null) {
            return $original;
        }

        if ($config['minify_html']) {
            foreach (['/<!--(?!\[if|<!|\s*qalam:).*?-->/s' => '', '/[ \t\r\n]{2,}/' => ' ', '/>[ \t\r\n]+</' => '> <'] as $pattern => $replacement) {
                $next = preg_replace($pattern, $replacement, $html);
                $html = $next ?? $html;
            }
        }

        $done = preg_replace_callback('/\x00(\d+)\x00/', fn (array $m) => $kept[(int) $m[1]] ?? '', trim($html));

        return $done ?? $original;
    }

    /** Inline classic scripts (not JSON data) may rely on external ones loading first, so deferring would break them. */
    private static function hasInlineScript(string $html): bool
    {
        preg_match_all('#<script(?=[\s>])([^>]*)>(.*?)</script\s*>#is', $html, $all, PREG_SET_ORDER);

        foreach ($all as $m) {
            if (! preg_match('/\bsrc\s*=/i', $m[1]) && trim($m[2]) !== '' && ! preg_match('/type\s*=\s*["\']?(application\/(ld\+)?json|text\/template)/i', $m[1])) {
                return true;
            }
        }

        return false;
    }

    public static function css(string $block): string
    {
        if (! preg_match('#^(<style\b[^>]*>)(.*)(</style\s*>)$#is', $block, $m)) {
            return $block;
        }

        $strings = [];
        $css = preg_replace_callback('/("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|url\([^)]*\))/i', function (array $s) use (&$strings) {
            $strings[] = $s[0];

            return "\x01".(count($strings) - 1)."\x01";
        }, $m[2]);

        if ($css === null) {
            return $block;
        }

        foreach (['#/\*.*?\*/#s' => '', '/[ \t\r\n]+/' => ' ', '/ ?([{};,]) ?/' => '$1', '/;}/' => '}'] as $pattern => $replacement) {
            $css = preg_replace($pattern, $replacement, $css) ?? $css;
        }

        $css = preg_replace_callback('/\x01(\d+)\x01/', fn (array $s) => $strings[(int) $s[1]] ?? '', $css) ?? $m[2];

        return $m[1].trim($css).$m[3];
    }

    /** External, classic scripts only: inline ones, modules, async scripts and data-no-defer are left alone. */
    public static function defer(string $block): string
    {
        if (! preg_match('#^<script([^>]*)>#i', $block, $m)) {
            return $block;
        }

        $attributes = $m[1];

        if (! preg_match('/\bsrc\s*=/i', $attributes) || preg_match('/(^|\s)(async|defer|nomodule|data-no-defer)(\s|=|$)|type\s*=\s*["\']?module/i', $attributes)) {
            return $block;
        }

        return '<script defer'.$attributes.'>'.substr($block, strlen($m[0]));
    }
}
