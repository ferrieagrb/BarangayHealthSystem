<?php

namespace Tests\Unit;

use App\Services\ReportPdfDocument;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

class ReportPdfDocumentTest extends TestCase
{
    public function test_long_tables_preserve_rows_without_artificial_page_breaks(): void
    {
        $rows = '';
        for ($i = 1; $i <= 125; $i++) {
            $rows .= '<tr><td>Peña '.$i.'</td><td>'.$i.'</td></tr>';
        }
        $html = '<html><head><meta charset="UTF-8"></head><body><table class="report-table"><thead><tr><th>Name</th><th>Count</th></tr></thead><tbody>'.$rows.'</tbody><tfoot><tr><td>Total</td><td>125</td></tr></tfoot></table></body></html>';

        $result = (new ReportPdfDocument)->prepare($html);
        $xpath = $this->xpath($result['html']);
        $this->assertSame('portrait', $result['orientation']);
        $this->assertSame(1, $xpath->query('//table')->length);
        $this->assertSame(1, $xpath->query('//table/thead')->length);
        $this->assertSame(125, $xpath->query('//table/tbody/tr')->length);
        $this->assertSame(1, $xpath->query('//table/tfoot')->length);
        $this->assertSame(1, $xpath->query('//table[@class="report-table"]')->length);
        foreach ($xpath->query('//table') as $index => $table) {
            $this->assertStringContainsString('table-layout: fixed;', $table->getAttribute('style'));
            $this->assertStringNotContainsString('page-break-before: always;', $table->getAttribute('style'));
        }
        $this->assertSame('Peña 125', $xpath->query('(//tbody/tr)[last()]/td[1]')->item(0)->textContent);
        $this->assertStringNotContainsString('<?xml', $result['html']);
        $this->assertSame(range(1, 125), array_map(
            fn ($cell) => (int) $cell->textContent,
            iterator_to_array($xpath->query('//tbody/tr/td[2]'))
        ));
    }

    public function test_household_rowspans_are_preserved_in_one_continuous_table(): void
    {
        $rows = str_repeat('<tr><td>Single member</td></tr>', 39);
        $rows .= '<tr><td rowspan="3">Family</td><td>Head</td></tr><tr><td>Member 2</td></tr><tr><td>Member 3</td></tr>';
        $rows .= str_repeat('<tr><td>Next family</td></tr>', 5);
        $result = (new ReportPdfDocument)->prepare('<html><head></head><body><table><thead><tr><th colspan="10">Households</th></tr></thead><tbody>'.$rows.'</tbody></table></body></html>');
        $xpath = $this->xpath($result['html']);

        $this->assertSame('landscape', $result['orientation']);
        $this->assertSame(1, $xpath->query('//table')->length);
        $this->assertSame(47, $xpath->query('//table/tbody/tr')->length);
        $this->assertSame(1, $xpath->query('//td[@rowspan="3"]')->length);
        $this->assertStringContainsString('@page { size: A4 landscape; }', $result['html']);
    }

    public function test_only_letterhead_images_are_resized_and_flattened_without_changing_the_source(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is required for PDF image optimization.');
        }
        $source = imagecreatetruecolor(1200, 600);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
        imagefilledrectangle($source, 100, 100, 1100, 500, imagecolorallocate($source, 255, 0, 0));
        ob_start();
        imagepng($source);
        $original = ob_get_clean();
        imagedestroy($source);
        $uri = 'data:image/png;base64,'.base64_encode($original);

        $html = '<html><head></head><body><table class="report-letterhead"><tr><td><img width="70" height="35" src="'.$uri.'"></td></tr></table><img id="other-image" src="'.$uri.'"></body></html>';
        $document = (new ReportPdfDocument)->prepare($html);
        $xpath = $this->xpath($document['html']);
        $header = $xpath->query('//table//img')->item(0);
        $bytes = base64_decode(explode(',', $header->getAttribute('src'), 2)[1], true);
        $size = getimagesizefromstring($bytes);
        $this->assertSame([280, 140], [$size[0], $size[1]]);
        $this->assertSame('70', $header->getAttribute('width'));
        $this->assertSame('35', $header->getAttribute('height'));
        $this->assertSame($uri, $xpath->query('//img[@id="other-image"]')->item(0)->getAttribute('src'));
        $decoded = imagecreatefromstring($bytes);
        $this->assertSame(0xFFFFFF, imagecolorat($decoded, 0, 0));
        $this->assertSame(0xFF0000, imagecolorat($decoded, 140, 70));
        imagedestroy($decoded);
        $this->assertStringContainsString($uri, $html, 'The original HTML image must remain available unchanged.');
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html);

        return new DOMXPath($document);
    }
}
