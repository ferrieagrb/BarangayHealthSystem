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
        $this->optimizeLetterheadImages($xpath);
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

    private function optimizeLetterheadImages(DOMXPath $xpath): void
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagepng')) {
            return;
        }

        $prepared = [];
        foreach ($xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " report-letterhead ")]//img') as $image) {
            $uri = $image->getAttribute('src');
            if (isset($prepared[$uri])) {
                $image->setAttribute('src', $prepared[$uri]);

                continue;
            }
            if (! preg_match('~^data:image/(?:png|jpeg|gif|webp);base64,(.+)$~sD', $uri, $matches)) {
                continue;
            }
            $bytes = base64_decode($matches[1], true);
            $size = $bytes !== false ? @getimagesizefromstring($bytes) : false;
            if (! $size) {
                continue;
            }
            $source = @imagecreatefromstring($bytes);
            if ($source === false) {
                continue;
            }

            // The logos display at 70 CSS pixels. A 280px copy preserves print
            // detail without making Dompdf process million-pixel alpha masks.
            $scale = min(1, 280 / max($size[0], $size[1]));
            $width = max(1, (int) round($size[0] * $scale));
            $height = max(1, (int) round($size[1] * $scale));
            $thumbnail = imagecreatetruecolor($width, $height);
            // Letterhead paper is white; flatten transparency only in this PDF copy.
            imagefill($thumbnail, 0, 0, imagecolorallocate($thumbnail, 255, 255, 255));
            imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
            ob_start();
            try {
                if (imagepng($thumbnail)) {
                    $prepared[$uri] = 'data:image/png;base64,'.base64_encode(ob_get_contents());
                    $image->setAttribute('src', $prepared[$uri]);
                }
            } finally {
                ob_end_clean();
                imagedestroy($thumbnail);
                imagedestroy($source);
            }
        }
    }
}
