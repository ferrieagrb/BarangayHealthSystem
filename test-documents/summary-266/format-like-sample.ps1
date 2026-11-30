$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
$source = Join-Path $PSScriptRoot 'BHEAMS-266-Detailed-Test-Cases.docx'
$target = Join-Path $PSScriptRoot 'BHEAMS-266-Test-Cases-Sample-Format.docx'
# Read the saved document even when it is open in Word, preserving existing edits.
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
    $tables = @($xml.SelectNodes('//w:body/w:tbl', $ns))
    $caseRows = 0
    foreach ($table in $tables) {
        $description = $table.PreviousSibling
        while ($description -and $description.LocalName -ne 'p') { $description = $description.PreviousSibling }
        if (!$description -or $description.InnerText -notlike 'Test Case Description:*') { throw 'Missing description before case table.' }
        $title = $description.PreviousSibling
        if (!$title -or $title.InnerText -notmatch '^Test \d+:') { throw 'Missing numbered title.' }
        $rows = @($table.SelectNodes('w:tr', $ns))
        $caseRows += $rows.Count - 1
        $firstRow = $rows[0]
        $widths = @($table.SelectNodes('w:tblGrid/w:gridCol', $ns))
        $totalWidth = 0
        foreach ($width in $widths) { $totalWidth += [int]$width.GetAttribute('w', $wordNs) }
        foreach ($paragraph in @($title, $description)) {
            $row = Element 'tr'
            $rowPr = Element 'trPr'
            [void]$rowPr.AppendChild((Element 'cantSplit'))
            [void]$rowPr.AppendChild((Element 'tblHeader'))
            [void]$row.AppendChild($rowPr)
            $cell = Element 'tc'
            $cellPr = Element 'tcPr'
            $cellWidth = Element 'tcW'
            Attribute $cellWidth 'w' $totalWidth
            Attribute $cellWidth 'type' 'dxa'
            [void]$cellPr.AppendChild($cellWidth)
            $span = Element 'gridSpan'
            Attribute $span 'val' 8
            [void]$cellPr.AppendChild($span)
            [void]$cell.AppendChild($cellPr)
            foreach ($run in $paragraph.SelectNodes('.//w:r', $ns)) {
                $runPr = $run.SelectSingleNode('w:rPr', $ns)
                if (!$runPr) { $runPr = Element 'rPr'; [void]$run.PrependChild($runPr) }
                $bold = $runPr.SelectSingleNode('w:b', $ns)
                if (!$bold) { $bold = Element 'b'; [void]$runPr.AppendChild($bold) }
                Attribute $bold 'val' 1
            }
            [void]$cell.AppendChild($paragraph)
            [void]$row.AppendChild($cell)
            [void]$table.InsertBefore($row, $firstRow)
        }
        # The sample uses white cells with a visible border around every cell.
        foreach ($shade in @($table.SelectNodes('.//w:shd', $ns))) { Attribute $shade 'fill' 'FFFFFF' }
        foreach ($border in $table.SelectNodes('w:tblPr/w:tblBorders/*', $ns)) {
            Attribute $border 'val' 'single'
            Attribute $border 'color' '000000'
            Attribute $border 'sz' 4
        }
        $headerPr = $firstRow.SelectSingleNode('w:trPr', $ns)
        if (!$headerPr) { $headerPr = Element 'trPr'; [void]$firstRow.PrependChild($headerPr) }
        if (!$headerPr.SelectSingleNode('w:tblHeader', $ns)) { [void]$headerPr.AppendChild((Element 'tblHeader')) }
    }
    if ($tables.Count -ne 19 -or $caseRows -ne 266) { throw "Unexpected content: $($tables.Count) tables, $caseRows cases." }
    $entry.Delete()
    $newEntry = $archive.CreateEntry('word/document.xml')
    $writer = [IO.StreamWriter]::new($newEntry.Open(), [Text.UTF8Encoding]::new($false))
    try { $xml.Save($writer) } finally { $writer.Dispose() }
} finally { $archive.Dispose(); $stream.Dispose() }
Write-Output "Formatted 19 module tables and preserved all 266 case rows: $target"
