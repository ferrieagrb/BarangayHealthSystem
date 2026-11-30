$ErrorActionPreference = 'Stop'
$folder = $PSScriptRoot
$path = Join-Path $folder 'BHEAMS-266-Detailed-Test-Cases.docx'
$document = [Runtime.InteropServices.Marshal]::BindToMoniker($path)
# Read the live content so any edits in the open Word document are retained.
[xml]$xml = $document.Content.WordOpenXML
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
# Use the established widths from Tests 3-18 for every corresponding column.
$widths = @(583, 1565, 1074, 1958, 1598, 1009, 1205, 557)
$total = ($widths | Measure-Object -Sum).Sum
$tables = @($xml.SelectNodes('//w:body/w:tbl', $ns))
if ($tables.Count -ne 19) { throw 'Expected 19 test tables.' }
$before = @($tables | ForEach-Object { $_.InnerText })
$cases = 0
foreach ($table in $tables) {
    $properties = $table.SelectSingleNode('w:tblPr', $ns)
    $layout = Child $properties 'tblLayout'
    Attribute $layout 'type' 'fixed'
    $tableWidth = Child $properties 'tblW'
    Attribute $tableWidth 'type' 'dxa'
    Attribute $tableWidth 'w' $total
    $indent = Child $properties 'tblInd'
    Attribute $indent 'type' 'dxa'
    Attribute $indent 'w' 0
    $grid = @($table.SelectNodes('w:tblGrid/w:gridCol', $ns))
    if ($grid.Count -ne 8) { throw 'Expected eight grid columns.' }
    for ($i = 0; $i -lt 8; $i++) { Attribute $grid[$i] 'w' $widths[$i] }
    $rows = @($table.SelectNodes('w:tr', $ns))
    $cases += $rows.Count - 3
    foreach ($row in $rows) {
        $column = 0
        foreach ($cell in $row.SelectNodes('w:tc', $ns)) {
            $cellProperties = $cell.SelectSingleNode('w:tcPr', $ns)
            $span = $cellProperties.SelectSingleNode('w:gridSpan', $ns)
            $spanCount = if ($span) { [int]$span.GetAttribute('val', $wordNs) } else { 1 }
            $cellWidth = 0
            for ($i = $column; $i -lt $column + $spanCount; $i++) { $cellWidth += $widths[$i] }
            $width = Child $cellProperties 'tcW'
            Attribute $width 'type' 'dxa'
            Attribute $width 'w' $cellWidth
            $column += $spanCount
        }
        if ($column -ne 8) { throw 'Unexpected row structure.' }
    }
}
if ($cases -ne 266) { throw 'Expected 266 cases.' }
for ($i = 0; $i -lt 19; $i++) {
    if ($before[$i] -cne $tables[$i].InnerText) { throw 'Table content changed.' }
}
$document.Content.InsertXML($xml.OuterXml)
$document.Save()
Write-Output 'Saved Detailed Test Cases: all 19 tables use identical column widths; 266 cases retained.'
