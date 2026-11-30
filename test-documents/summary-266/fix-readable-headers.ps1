$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
$source = Join-Path $PSScriptRoot 'BHEAMS-266-Detailed-Test-Cases-Uniform-Table-Margins.docx'
$target = Join-Path $PSScriptRoot 'BHEAMS-266-Detailed-Test-Cases-Fixed-Headers.docx'
if (Test-Path -LiteralPath $target) { throw 'Output already exists.' }
$inputStream = [IO.File]::Open($source, 'Open', 'Read', 'ReadWrite')
try {
    $outputStream = [IO.File]::Create($target)
    try { $inputStream.CopyTo($outputStream) } finally { $outputStream.Dispose() }
} finally { $inputStream.Dispose() }
$stream = [IO.File]::Open($target, 'Open', 'ReadWrite', 'None')
$archive = [IO.Compression.ZipArchive]::new($stream, [IO.Compression.ZipArchiveMode]::Update)
try {
    $entry = $archive.GetEntry('word/document.xml')
    $reader = [IO.StreamReader]::new($entry.Open())
    try { [xml]$xml = $reader.ReadToEnd() } finally { $reader.Dispose() }
    $wordNs = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'
    $ns = [Xml.XmlNamespaceManager]::new($xml.NameTable)
    $ns.AddNamespace('w', $wordNs)
    function Element($name) { return $xml.CreateElement('w', $name, $wordNs) }
    function Attribute($node, $name, $value) { [void]$node.SetAttribute($name, $wordNs, [string]$value) }
    function Child($node, $name) {
        $child = $node.SelectSingleNode("w:$name", $ns)
        if (!$child) { $child = Element $name; [void]$node.AppendChild($child) }
        return $child
    }
    $before = @($xml.SelectNodes('//w:t', $ns) | ForEach-Object { $_.InnerText })
    # 10460 twips = full portrait-page text width, retaining the existing half-inch margins.
    $widths = @(900,1450,1450,1730,1450,1250,1300,930)
    $tables = @($xml.SelectNodes('//w:body/w:tbl', $ns))
    $caseCount = 0
    foreach ($table in $tables) {
        $properties = $table.SelectSingleNode('w:tblPr', $ns)
        $width = Child $properties 'tblW'
        Attribute $width 'type' 'dxa'; Attribute $width 'w' 10460
        Attribute (Child $properties 'jc') 'val' 'center'
        Attribute (Child $properties 'tblLayout') 'type' 'fixed'
        foreach ($name in @('tblInd','tblpPr')) {
            foreach ($node in @($properties.SelectNodes("w:$name", $ns))) { [void]$properties.RemoveChild($node) }
        }
        $margins = Child $properties 'tblCellMar'
        foreach ($side in @('top','bottom','left','right')) {
            $margin = Child $margins $side
            Attribute $margin 'type' 'dxa'; Attribute $margin 'w' 75
        }
        $grid = @($table.SelectNodes('w:tblGrid/w:gridCol', $ns))
        if ($grid.Count -ne 8) { throw 'Unexpected column grid.' }
        for ($i=0; $i -lt 8; $i++) { Attribute $grid[$i] 'w' $widths[$i] }
        $rows = @($table.SelectNodes('w:tr', $ns))
        $caseCount += $rows.Count - 3
        for ($rowIndex=0; $rowIndex -lt $rows.Count; $rowIndex++) {
            $row = $rows[$rowIndex]
            foreach ($node in @($row.SelectNodes('w:trPr/w:jc | w:trPr/w:trHeight', $ns))) { [void]$node.ParentNode.RemoveChild($node) }
            $column = 0
            foreach ($cell in $row.SelectNodes('w:tc', $ns)) {
                $cellPr = $cell.SelectSingleNode('w:tcPr', $ns)
                $span = $cellPr.SelectSingleNode('w:gridSpan', $ns)
                $spanCount = if ($span) { [int]$span.GetAttribute('val', $wordNs) } else { 1 }
                $cellWidth = 0
                for ($i=$column; $i -lt $column+$spanCount; $i++) { $cellWidth += $widths[$i] }
                $width = Child $cellPr 'tcW'
                Attribute $width 'type' 'dxa'; Attribute $width 'w' $cellWidth
                foreach ($override in @($cellPr.SelectNodes('w:tcMar | w:noWrap | w:tcFitText', $ns))) { [void]$cellPr.RemoveChild($override) }
                $column += $spanCount
                if ($rowIndex -eq 2) {
                    foreach ($paragraph in $cell.SelectNodes('w:p', $ns)) {
                        $pPr = $paragraph.SelectSingleNode('w:pPr', $ns)
                        if (!$pPr) { $pPr=Element 'pPr'; [void]$paragraph.PrependChild($pPr) }
                        Attribute (Child $pPr 'wordWrap') 'val' 0
                        foreach ($indent in @($pPr.SelectNodes('w:ind', $ns))) { [void]$pPr.RemoveChild($indent) }
                        foreach ($run in $paragraph.SelectNodes('w:r', $ns)) {
                            $rPr = $run.SelectSingleNode('w:rPr', $ns)
                            if (!$rPr) { $rPr=Element 'rPr'; [void]$run.PrependChild($rPr) }
                            Attribute (Child $rPr 'sz') 'val' 20
                            Attribute (Child $rPr 'szCs') 'val' 20
                            $font = Child $rPr 'rFonts'
                            foreach ($attribute in @($font.Attributes)) { [void]$font.RemoveAttributeNode($attribute) }
                            Attribute $font 'ascii' 'Arial'; Attribute $font 'hAnsi' 'Arial'
                        }
                    }
                }
            }
            if ($column -ne 8) { throw 'Unexpected row spans.' }
        }
    }
    $after = @($xml.SelectNodes('//w:t', $ns) | ForEach-Object { $_.InnerText })
    if ($before.Count -ne $after.Count) { throw 'Text count changed.' }
    for ($i=0; $i -lt $before.Count; $i++) { if ($before[$i] -cne $after[$i]) { throw 'Text changed.' } }
    if ($tables.Count -ne 19 -or $caseCount -ne 266) { throw 'Unexpected test count.' }
    $entry.Delete()
    $writer = [IO.StreamWriter]::new($archive.CreateEntry('word/document.xml').Open(), [Text.UTF8Encoding]::new($false))
    try { $xml.Save($writer) } finally { $writer.Dispose() }
    Write-Output "Created $target; all text unchanged; 19 tables, 266 cases."
} finally { $archive.Dispose(); $stream.Dispose() }
