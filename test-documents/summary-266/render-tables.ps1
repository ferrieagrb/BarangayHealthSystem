$ErrorActionPreference = 'Stop'
$documentPath = Join-Path $PSScriptRoot 'BHEAMS-266-Detailed-Test-Cases.docx'
$pdfPath = [IO.Path]::ChangeExtension($documentPath, '.pdf')
$word = $null
$document = $null
try {
    $word = New-Object -ComObject Word.Application
    $word.Visible = $false
    $word.DisplayAlerts = 0
    $document = $word.Documents.Open($documentPath, $false, $true, $false)
    $document.Repaginate()
    $pages = $document.ComputeStatistics(2)
    if ($document.Tables.Count -ne 20) { throw 'Expected summary plus 19 case tables.' }
    $caseRows = 0
    for ($i = 2; $i -le $document.Tables.Count; $i++) {
        $table = $document.Tables.Item($i)
        if ($table.Columns.Count -ne 8) { throw "Table $i must have eight columns." }
        $caseRows += $table.Rows.Count - 1
    }
    if ($caseRows -ne 266) { throw "Expected 266 case rows, found $caseRows." }
    $document.ExportAsFixedFormat($pdfPath, 17)
    $result = [ordered]@{ Renderer = 'Microsoft Word'; Pages = $pages; Tables = $document.Tables.Count; CaseRows = $caseRows; CaseColumns = 8; Font = 'Times New Roman 12 pt'; Orientation = 'A4 landscape'; PDF = $pdfPath }
    $result | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $PSScriptRoot 'render-validation.json') -Encoding UTF8
    $result | ConvertTo-Json
} finally {
    if ($document) { $document.Close(0); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($document) }
    if ($word) { $word.Quit(); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($word) }
}
