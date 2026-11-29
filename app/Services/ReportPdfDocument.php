<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMProcessingInstruction;
use DOMXPath;

class ReportPdfDocument
{
    /** @return array{html: string, orientation: string} */
    public function prepare(string $html): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        // Dompdf's HTML5 parser must not receive the encoding processing instruction.
        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node instanceof DOMProcessingInstruction) {
                $document->removeChild($node);
            }
        }

        $xpath = new DOMXPath($document);
        $maxColumns = 0;
        foreach ($xpath->query('//table/thead/tr') as $row) {
            $columns = 0;
            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->tagName, ['th', 'td'], true)) {
                    $columns += max(1, (int) $cell->getAttribute('colspan'));
                }
            }
            $maxColumns = max($maxColumns, $columns);
        }

        foreach ($xpath->query('//table') as $table) {
            if ($xpath->query('./thead', $table)->length === 0) {
                continue;
            }

            // Keep one table so Dompdf paginates by rendered row height and repeats
            // the heading only at actual page boundaries. Fixed row-count chunks
            // caused partially filled pages whenever a chunk spanned two pages.
            $table->setAttribute('style', rtrim($table->getAttribute('style'), ';')
                .'; width: 100%; table-layout: fixed; page-break-inside: auto;');
        }

        $orientation = $maxColumns > 6 ? 'landscape' : 'portrait';
        $style = $document->createElement('style', '@page { size: A4 '.$orientation.'; }');
        $document->getElementsByTagName('head')->item(0)->appendChild($style);

        return ['html' => $document->saveHTML(), 'orientation' => $orientation];
    }
}
