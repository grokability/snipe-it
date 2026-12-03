<?php

namespace App\Helpers;

use DOMDocument;
use DOMElement;
use DOMXPath;
use enshrined\svgSanitize\Sanitizer;

class SvgHelper
{
    /**
     * Clean an SVG blob for long-term storage. Combines:
     *
     *  - enshrined/svg-sanitize: strips <script>, event handlers,
     *    external entity references, javascript: URIs, etc. This is the
     *    XSS guard Snipe-IT has been running since the SVG upload branch
     *    landed.
     *
     *  - Dangling-reference pruning: removes SVG presentation attributes
     *    that point at an `url(#id)` whose definition is missing from
     *    the same document. Figma / Sketch exports commonly leave
     *    `clip-path="url(#clipN)"` attributes after optimizing away the
     *    matching `<clipPath id="clipN">` block as "unused". TCPDF's
     *    SVG renderer donks that up in the acceptance PDFs, so we pull them here.
     */
    /**
     * Returns the cleaned SVG string, OR false when the sanitizer could
     * not safely process the input (libxml parse failure: deeply nested
     * nodes, DOCTYPE entities, undeclared HTML entities, content after
     * `</svg>`, etc.).
     */
    public static function cleanForStorage(string $svg): string|false
    {
        $sanitized = (new Sanitizer)->sanitize($svg);

        if ($sanitized === false) {
            return false;
        }

        return self::stripDanglingReferences($sanitized);
    }

    /**
     * Walk the SVG and remove presentation attributes whose `url(#id)`
     * payload references an id that is not defined elsewhere in the
     * document.
     */
    private static function stripDanglingReferences(string $svg): string
    {
        $dom = self::parseSvg($svg);
        if ($dom === null) {
            return $svg;
        }

        $xpath = new DOMXPath($dom);
        $definedIds = self::collectDefinedIds($xpath);
        $stripped = self::removeDanglingRefAttributes($xpath, $definedIds);

        if ($stripped === 0) {
            return $svg;
        }

        $out = $dom->saveXML();

        return $out === false ? $svg : $out;
    }

    /**
     * Parse an SVG blob into a DOMDocument with libxml errors suppressed.
     * Returns null on parse failure so the caller can short-circuit
     * cleanly without triggering further DOM operations on an empty tree.
     */
    private static function parseSvg(string $svg): ?DOMDocument
    {
        if ($svg === '') {
            // PHP 8+ DOMDocument::loadXML('') throws a ValueError. Guard
            // here so an empty / missing upload returns null and the
            // caller short-circuits without triggering an uncatchable
            // fatal elsewhere.
            return null;
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = @$dom->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($loaded === false || $dom->documentElement === null) {
            return null;
        }

        return $dom;
    }

    /**
     * Gather every id attribute defined in the document into a map
     * keyed by id value for O(1) membership checks when scanning refs.
     *
     * @return array<string, true>
     */
    private static function collectDefinedIds(DOMXPath $xpath): array
    {
        $definedIds = [];
        foreach ($xpath->query('//*[@id]') as $node) {
            if ($node instanceof DOMElement) {
                $definedIds[$node->getAttribute('id')] = true;
            }
        }

        return $definedIds;
    }

    /**
     * Walk every element and drop any presentation attribute whose
     * `url(#id)` payload points at an id missing from $definedIds.
     * Returns the count of attributes stripped so the caller can skip
     * the DOMDocument round-trip when nothing changed.
     *
     * @param  array<string, true>  $definedIds
     */
    private static function removeDanglingRefAttributes(DOMXPath $xpath, array $definedIds): int
    {
        $stripped = 0;
        foreach ($xpath->query('//*') as $node) {
            if ($node instanceof DOMElement) {
                $stripped += self::stripDanglingOn($node, $definedIds);
            }
        }

        return $stripped;
    }

    /**
     * SVG presentation attributes that can carry a `url(#id)` reference.
     */
    private const URL_REF_ATTRIBUTES = [
        'clip-path',
        'mask',
        'filter',
        'fill',
        'stroke',
        'marker',
        'marker-start',
        'marker-mid',
        'marker-end',
    ];

    /**
     * Remove any `url(#id)` attributes on a single element whose id is
     * not defined in the document. Returns how many were removed.
     *
     * @param  array<string, true>  $definedIds
     */
    private static function stripDanglingOn(DOMElement $node, array $definedIds): int
    {
        $removed = 0;
        foreach (self::URL_REF_ATTRIBUTES as $attr) {
            if (self::attributeHasDanglingUrlRef($node, $attr, $definedIds)) {
                $node->removeAttribute($attr);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * True when an element has the given attribute AND the attribute's
     * value is a `url(#id)` reference to an id that is not in the
     * provided defined-ids map.
     *
     * @param  array<string, true>  $definedIds
     */
    private static function attributeHasDanglingUrlRef(DOMElement $node, string $attr, array $definedIds): bool
    {
        if (! $node->hasAttribute($attr)) {
            return false;
        }

        if (preg_match('/url\(\s*#([^)\s]+)\s*\)/', $node->getAttribute($attr), $m) !== 1) {
            return false;
        }

        return ! isset($definedIds[$m[1]]);
    }
}
