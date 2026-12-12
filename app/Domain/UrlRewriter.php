<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Replaces one site address with another inside stored content.
 *
 * Matching is host-boundary aware: "https://example.com" matches http and https, with or without
 * "www.", the default port, and is never matched inside "https://example.com.evil.org" or
 * "https://myexample.com". Shared by ChangeDomain and the "Replace URL" maintenance tool.
 */
final class UrlRewriter
{
    /** Anchored: the old address at the start of a URL (link, image, menu item, redirect target). */
    private readonly ?string $anchored;

    /** Unanchored: the old address anywhere in a text (HTML, settings values). */
    private readonly ?string $anywhere;

    private readonly string $newUrl;

    public function __construct(string $oldUrl, string $newUrl)
    {
        $this->newUrl = rtrim($newUrl, '/');
        $core = self::core($oldUrl);
        $this->anchored = $core === null ? null : '#^'.$core.'#i';
        $this->anywhere = $core === null ? null : '#(?<![A-Za-z0-9+.\-])'.$core.'#i';
    }

    public function newUrl(): string
    {
        return $this->newUrl;
    }

    public function isValid(): bool
    {
        return $this->anchored !== null;
    }

    /** The anchored pattern for $oldUrl (kept for callers that only need the regex). */
    public static function pattern(string $oldUrl): ?string
    {
        $core = self::core($oldUrl);

        return $core === null ? null : '#^'.$core.'#i';
    }

    /** Replaces the old address when the URL starts with it. */
    public function replaceUrl(string $url): string
    {
        if ($this->anchored === null) {
            return $url;
        }

        return (string) preg_replace_callback($this->anchored, fn () => $this->newUrl, $url, 1);
    }

    /** Replaces every occurrence of the old address inside a text; $count receives the number of replacements. */
    public function replaceInText(string $text, ?int &$count = 0): string
    {
        $count = 0;

        if ($this->anywhere === null || $text === '') {
            return $text;
        }

        return (string) preg_replace_callback($this->anywhere, fn () => $this->newUrl, $text, -1, $count);
    }

    /**
     * Walks a decoded JSON value (settings, media variants) and replaces the old address in every string.
     */
    public function rewriteValue(mixed $value, bool &$changed): mixed
    {
        if (is_string($value)) {
            $new = $this->replaceInText($value, $n);

            if ($n > 0) {
                $changed = true;
            }

            return $new;
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->rewriteValue($item, $changed);
            }
        }

        return $value;
    }

    /**
     * Rewrites a TipTap document: image sources and link marks. Upload images on the new address also get
     * an attachment id, so they are resolved from the disk at render time from then on.
     */
    public function rewriteNode(array $node, bool &$changed): array
    {
        if (($node['type'] ?? null) === 'image' && is_string($node['attrs']['src'] ?? null)) {
            $src = $this->replaceUrl($node['attrs']['src']);

            if ($src !== $node['attrs']['src']) {
                $node['attrs']['src'] = $src;
                $changed = true;
            }

            $prefix = '#^'.preg_quote($this->newUrl, '#').'/uploads/([^?\#]+)#';

            if (blank($node['attrs']['id'] ?? null) && preg_match($prefix, $src, $m)) {
                $node['attrs']['id'] = rawurldecode($m[1]);
                $changed = true;
            }
        }

        if (isset($node['marks']) && is_array($node['marks'])) {
            foreach ($node['marks'] as $i => $mark) {
                if (is_array($mark) && ($mark['type'] ?? null) === 'link' && is_string($mark['attrs']['href'] ?? null)) {
                    $href = $this->replaceUrl($mark['attrs']['href']);

                    if ($href !== $mark['attrs']['href']) {
                        $node['marks'][$i]['attrs']['href'] = $href;
                        $changed = true;
                    }
                }
            }
        }

        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $i => $child) {
                if (is_array($child)) {
                    $node['content'][$i] = $this->rewriteNode($child, $changed);
                }
            }
        }

        return $node;
    }

    /** The regex body (no delimiters/anchor) matching the old address up to a URL boundary. */
    private static function core(string $oldUrl): ?string
    {
        $parts = parse_url(trim($oldUrl));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host === '') {
            return null;
        }

        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        $port = isset($parts['port']) ? ':'.$parts['port'] : '(?::(?:80|443))?';
        $path = rtrim($parts['path'] ?? '', '/');

        return 'https?://(?:www\.)?'.preg_quote($host, '#').$port.preg_quote($path, '#').'(?=[/?\#"\'\s<>)\\\\]|$)';
    }
}
