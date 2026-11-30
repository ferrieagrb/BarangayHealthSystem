$ErrorActionPreference = 'Stop'
$path = Join-Path $PSScriptRoot 'BHEAMS-266-Test-Cases-Sample-Format.docx'
$pdf = [IO.Path]::ChangeExtension($path, '.pdf')
$word = $null
$document = $null
try {
    $word = New-Object -ComObject Word.Application
    $word.Visible = $false
    $word.DisplayAlerts = 0
    $document = $word.Documents.Open($path, $false, $true, $false)
    $document.Repaginate()
    if ($document.Tables.Count -ne 19) { throw 'Expected 19 tables.' }
    $pages = $document.ComputeStatistics(2)
    $document.ExportAsFixedFormat($pdf, 17)
    [ordered]@{ Tables = 19; Cases = 266; Pages = $pages; PDF = $pdf } | ConvertTo-Json
} finally {
    if ($document) { $document.Close(0); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($document) }
    if ($word) { $word.Quit(); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($word) }
}
