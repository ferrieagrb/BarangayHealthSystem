<?php
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$source = $root . '/test-documents/BHEAMS-Functional-Testing-Summary.docx';
$zip = new ZipArchive();
if ($zip->open($source) !== true) {
    throw new RuntimeException('Cannot open Word document.');
}
$xml = new DOMDocument();
$xml->loadXML($zip->getFromName('word/document.xml'));
$xpath = new DOMXPath($xml);
$xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
$escape = fn ($text) => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$paragraph = function (DOMNode $node) use ($xpath, $escape): string {
    $text = '';
    foreach ($xpath->query('.//w:t', $node) as $part) {
        $text .= $part->textContent;
    }
    $align = $xpath->evaluate('string(w:pPr/w:jc/@w:val)', $node) ?: 'left';
    $align = $align === 'both' ? 'justify' : $align;
    $size = (int) $xpath->evaluate('string(w:r/w:rPr/w:sz/@w:val)', $node) / 2;
    $after = (int) $xpath->evaluate('string(w:pPr/w:spacing/@w:after)', $node) / 20;
    $bold = $xpath->query('w:r/w:rPr/w:b', $node)->length ? 'bold' : 'normal';
    return '<p style="text-align:' . $align . ';font-size:' . ($size ?: 11) . 'pt;font-weight:' . $bold . ';margin:0 0 ' . $after . 'pt">' . $escape($text) . '</p>';
};
$body = '';
foreach ($xpath->query('/w:document/w:body/*') as $node) {
    if ($node->localName === 'p') {
        $body .= $paragraph($node);
    } elseif ($node->localName === 'tbl') {
        $body .= '<table><colgroup><col style="width:50%"><col style="width:16.67%"><col style="width:15.55%"><col style="width:17.78%"></colgroup>';
        $rows = $xpath->query('w:tr', $node);
        foreach ($rows as $index => $row) {
            if ($index === 0) $body .= '<thead>';
            if ($index === 1) $body .= '<tbody>';
            $body .= '<tr' . ($index === 0 || $index === $rows->length - 1 ? ' class="emphasis"' : '') . '>';
            foreach ($xpath->query('w:tc', $row) as $cell) {
                $body .= '<td>';
                foreach ($xpath->query('w:p', $cell) as $p) $body .= $paragraph($p);
                $body .= '</td>';
            }
            $body .= '</tr>';
            if ($index === 0) $body .= '</thead>';
        }
        $body .= '</tbody></table>';
    }
}
$zip->close();
$html = '<!doctype html><html><head><meta charset="UTF-8"><style>
@page { margin:65pt 72pt 55pt; }
body { font-family:"Times-Roman",serif; color:#111; line-height:1.08; }
header { position:fixed; top:-44pt; left:0; right:0; text-align:center; }
header strong { font-size:12pt; } header div { font-size:9.5pt; margin-top:2pt; }
table { width:100%; border-collapse:collapse; border-top:.6pt solid #777; border-bottom:.6pt solid #777; table-layout:fixed; }
td { padding:3.7pt 5pt; vertical-align:middle; } tr { page-break-inside:avoid; }
tr.emphasis td { background:#f2f2f2; }
</style></head><body><header><strong>B H E A M S</strong><div>Barangay Health and Emergency Management System</div><div>Functional Testing Summary</div></header>' . $body . '</body></html>';
$options = new Dompdf\Options();
$options->set('isRemoteEnabled', false);
$pdf = new Dompdf\Dompdf($options);
$pdf->setPaper('A4', 'portrait');
$pdf->loadHtml($html);
$pdf->render();
$canvas = $pdf->getCanvas();
$font = $pdf->getFontMetrics()->getFont('Times-Roman');
$canvas->page_text(292, 810, '{PAGE_NUM}', $font, 10);
$destination = $root . '/test-documents/BHEAMS-Functional-Testing-Summary.pdf';
file_put_contents($destination, $pdf->output());
file_put_contents(__DIR__ . '/summary-preview.html', $html);
echo json_encode(['pages' => $canvas->get_page_count(), 'pdf' => $destination], JSON_PRETTY_PRINT) . PHP_EOL;
