<?php

declare(strict_types=1);

namespace App\Core\Media;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Cleans an uploaded SVG down to drawing elements and attributes: no scripts, event handlers, external
 * links, embedded HTML, entities or style rules that load anything. Anything not on the list is removed.
 */
final class SvgSanitizer
{
    private const ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'metadata', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textpath', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'marker', 'filter',
        'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feflood', 'fegaussianblur', 'femerge', 'femergenode', 'feoffset',
        'fefunca', 'fefuncb', 'fefuncg', 'fefuncr', 'fedropshadow', 'femorphology', 'feturbulence', 'fedisplacementmap', 'image', 'style', 'switch',
    ];

    private const ATTRIBUTES = [
        'id', 'class', 'style', 'transform', 'viewbox', 'preserveaspectratio', 'width', 'height', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'rx', 'ry',
        'd', 'points', 'pathlength', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin',
        'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'opacity', 'color', 'display', 'visibility', 'overflow', 'clip-path', 'clip-rule',
        'clippathunits', 'mask', 'maskunits', 'maskcontentunits', 'filter', 'filterunits', 'primitiveunits', 'gradientunits', 'gradienttransform',
        'spreadmethod', 'offset', 'stop-color', 'stop-opacity', 'fx', 'fy', 'fr', 'patternunits', 'patterncontentunits', 'patterntransform',
        'markerwidth', 'markerheight', 'markerunits', 'refx', 'refy', 'orient', 'marker-start', 'marker-mid', 'marker-end', 'font-family', 'font-size',
        'font-weight', 'font-style', 'text-anchor', 'dominant-baseline', 'alignment-baseline', 'letter-spacing', 'word-spacing', 'dx', 'dy', 'rotate',
        'textlength', 'lengthadjust', 'startoffset', 'in', 'in2', 'result', 'stddeviation', 'values', 'type', 'mode', 'operator', 'k1', 'k2', 'k3', 'k4',
        'flood-color', 'flood-opacity', 'tablevalues', 'slope', 'intercept', 'amplitude', 'exponent', 'radius', 'basefrequency', 'numoctaves', 'seed',
        'stitchtiles', 'scale', 'xchannelselector', 'ychannelselector', 'href', 'xlink:href', 'xmlns', 'xmlns:xlink', 'version', 'xml:space', 'lang',
        'direction', 'unicode-bidi', 'vector-effect', 'shape-rendering', 'text-rendering', 'image-rendering', 'color-interpolation-filters', 'mix-blend-mode',
        'isolation', 'paint-order', 'aria-label', 'aria-hidden', 'role', 'focusable', 'requiredfeatures', 'systemlanguage',
    ];

    private const UNSAFE_STYLE = '/(url\s*\(\s*["\']?\s*(?!#)|@import|expression\s*\(|javascript:|behavior\s*:|-moz-binding)/i';

    /** The cleaned SVG, or null when the file is not an SVG that can be read safely. */
    public static function sanitize(string $svg): ?string
    {
        if ($svg === '' || strlen($svg) > 5 * 1024 * 1024 || preg_match('/<!ENTITY|<!DOCTYPE[^>]*\[/i', $svg)) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || ! $document->documentElement || strtolower($document->documentElement->localName) !== 'svg') {
            return null;
        }

        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                $document->removeChild($node);
            }
        }

        self::attributes($document->documentElement);
        self::clean($document->documentElement);

        $clean = $document->saveXML($document->documentElement);

        return is_string($clean) && $clean !== '' ? '<?xml version="1.0" encoding="UTF-8"?>'."\n".$clean."\n" : null;
    }

    private static function clean(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                if (! in_array(strtolower($child->localName), self::ELEMENTS, true)) {
                    $node->removeChild($child);

                    continue;
                }

                self::attributes($child);

                if (strtolower($child->localName) === 'style' && preg_match(self::UNSAFE_STYLE, (string) $child->textContent)) {
                    $node->removeChild($child);

                    continue;
                }

                self::clean($child);
            } elseif ($child->nodeType === XML_PI_NODE || $child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
            } elseif ($child->nodeType === XML_CDATA_SECTION_NODE && strtolower((string) $node->localName) !== 'style') {
                $node->removeChild($child);
            }
        }
    }

    private static function attributes(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = trim((string) $attribute->nodeValue);

            $unsafe = ! in_array($name, self::ATTRIBUTES, true)
                || str_starts_with($name, 'on')
                || (in_array($name, ['href', 'xlink:href'], true) && ! self::safeReference($value, strtolower($element->localName)))
                || ($name === 'style' && preg_match(self::UNSAFE_STYLE, $value))
                || preg_match('/(javascript|vbscript|livescript):|data:text\/html/i', preg_replace('/\s+/', '', $value) ?? '');

            if ($unsafe) {
                $element->removeAttributeNode($attribute);
            }
        }
    }

    private static function safeReference(string $value, string $element): bool
    {
        if (str_starts_with($value, '#')) {
            return true;
        }

        return $element === 'image' && (bool) preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$#i', $value);
    }
}
