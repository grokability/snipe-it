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
    public static function cleanForStorage(string $svg): string
    {
        $sanitized = (new Sanitizer)->sanitize($svg);

        if ($sanitized === false) {
            return $svg;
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
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = @$dom->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($loaded === false || $dom->documentElement === null) {
            return $svg;
        }

        $xpath = new DOMXPath($dom);

        $definedIds = [];
        foreach ($xpath->query('//*[@id]') as $node) {
            if ($node instanceof DOMElement) {
                $definedIds[$node->getAttribute('id')] = true;
            }
        }

        // SVG presentation attributes that can carry a `url(#id)` ref.
        $refAttributes = [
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

        $stripped = 0;
        foreach ($xpath->query('//*') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            foreach ($refAttributes as $attr) {
                if (! $node->hasAttribute($attr)) {
                    continue;
                }
                $value = $node->getAttribute($attr);
                if (preg_match('/url\(\s*#([^)\s]+)\s*\)/', $value, $m) === 1
                    && ! isset($definedIds[$m[1]])) {
                    $node->removeAttribute($attr);
                    $stripped++;
                }
            }
        }

        if ($stripped === 0) {
            return $svg;
        }

        $out = $dom->saveXML();

        return $out === false ? $svg : $out;
    }
}
