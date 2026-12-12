<?php

namespace QalamSeo\Ai;

use DOMDocument;
use DOMElement;
use DOMNode;

final class Markdown
{
    public static function fromHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NONET | LIBXML_NOERROR);
        libxml_use_internal_errors($previous);
        $body = $doc->getElementsByTagName('body')->item(0);
        $md = $body ? self::children($body) : strip_tags($html);

        $md = preg_replace('/^[ \t]+$/mu', '', $md) ?? $md;

        return trim(preg_replace("/\n{3,}/", "\n\n", $md) ?? $md)."\n";
    }

    private static function children(DOMNode $node, int $depth = 0): string
    {
        $out = '';
        $previousElement = false;

        foreach ($node->childNodes as $child) {
            $part = self::node($child, $depth);
            $isElement = $child instanceof DOMElement;

            if ($isElement && $previousElement && $part !== '' && $out !== '' && ! preg_match('/\s$/u', $out) && ! preg_match('/^\s/u', $part)) {
                $out .= ' ';
            }

            $out .= $part;

            if ($part !== '' || ! $child instanceof \DOMText) {
                $previousElement = $isElement;
            }
        }

        return $out;
    }

    private static function node(DOMNode $node, int $depth): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return preg_replace('/\s+/u', ' ', $node->textContent) ?? '';
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);
        $inner = fn () => trim(self::children($node, $depth));

        return match ($tag) {
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => "\n\n".str_repeat('#', (int) $tag[1]).' '.$inner()."\n\n",
            'p', 'div', 'section', 'article', 'figure' => "\n\n".$inner()."\n\n",
            'br' => "  \n",
            'hr' => "\n\n---\n\n",
            'strong', 'b' => ($t = $inner()) !== '' ? '**'.$t.'**' : '',
            'em', 'i' => ($t = $inner()) !== '' ? '*'.$t.'*' : '',
            'code' => $node->parentNode && strtolower($node->parentNode->nodeName) === 'pre' ? $node->textContent : '`'.$node->textContent.'`',
            'pre' => "\n\n```\n".rtrim($node->textContent)."\n```\n\n",
            'a' => ($href = $node->getAttribute('href')) !== '' && ! str_starts_with($href, 'javascript:') ? '['.$inner().']('.$href.')' : $inner(),
            'img' => '!['.$node->getAttribute('alt').']('.$node->getAttribute('src').')',
            'blockquote' => "\n\n".implode("\n", array_map(fn ($l) => '> '.$l, explode("\n", $inner())))."\n\n",
            'ul', 'ol' => "\n".self::list($node, $tag === 'ol', $depth)."\n",
            'table' => "\n\n".self::table($node)."\n\n",
            'script', 'style', 'noscript', 'iframe', 'svg', 'button', 'form' => '',
            default => self::children($node, $depth),
        };
    }

    private static function list(DOMElement $list, bool $ordered, int $depth): string
    {
        $out = '';
        $i = 1;

        foreach ($list->childNodes as $item) {
            if ($item instanceof DOMElement && strtolower($item->tagName) === 'li') {
                $text = trim(preg_replace("/\n{2,}/", "\n", self::children($item, $depth + 1)) ?? '');
                $out .= str_repeat('  ', $depth).($ordered ? ($i++).'. ' : '- ').str_replace("\n", "\n".str_repeat('  ', $depth + 1), $text)."\n";
            }
        }

        return $out;
    }

    private static function table(DOMElement $table): string
    {
        $rows = [];

        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];

            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                    $cells[] = str_replace('|', '\|', trim(preg_replace('/\s+/u', ' ', $cell->textContent) ?? ''));
                }
            }

            if ($cells !== []) {
                $rows[] = '| '.implode(' | ', $cells).' |';
            }
        }

        if ($rows === []) {
            return '';
        }

        $columns = substr_count($rows[0], '|') - 1;
        array_splice($rows, 1, 0, ['|'.str_repeat(' --- |', max(1, $columns))]);

        return implode("\n", $rows);
    }
}
