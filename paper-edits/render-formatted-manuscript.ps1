$ErrorActionPreference = 'Stop'
$path = Join-Path $PSScriptRoot 'BHEAMS_CHECK INDENTIONS - FORMATTED.docx'
$pdf = [IO.Path]::ChangeExtension($path, '.pdf')
$log = Join-Path $PSScriptRoot 'word-render-progress.txt'
function Progress($message) { $message | Add-Content -LiteralPath $log -Encoding UTF8; Write-Output $message }
$word = $null
$document = $null
try {
    Progress 'Starting a dedicated hidden Word renderer.'
    $word = New-Object -ComObject Word.Application
    $word.Visible = $false
    $word.DisplayAlerts = 0
    $word.AutomationSecurity = 3
    $word.ScreenUpdating = $false
    $word.Options.UpdateLinksAtOpen = $false
    $word.Options.PrintBackground = $false
    Progress 'Opening the formatted copy.'
    $document = $word.Documents.Open($path, $false, $false, $false)
    Progress "Opened. Tables: $($document.Tables.Count); TOCs: $($document.TablesOfContents.Count)."
    if ($document.Tables.Count -ne 32) { throw 'Unexpected table count.' }
    if ($document.TablesOfContents.Count -ne 1) { throw 'Expected one automatic TOC.' }
    $toc = $document.TablesOfContents.Item(1)
    $toc.UpperHeadingLevel = 1
    $toc.LowerHeadingLevel = 3
    $toc.RightAlignPageNumbers = $true
    $toc.TabLeader = 1
    Progress 'Updating the automatic table of contents.'
    $toc.Update()
    Progress 'Repaginating the manuscript.'
    $document.Repaginate()
    $toc.UpdatePageNumbers()
    $document.SaveAs2($path, 12)
    Progress 'Saved updated headings, TOC, and page numbers.'
    $pages = $document.ComputeStatistics(2)
    Progress "Exporting $pages pages as PDF."
    $document.ExportAsFixedFormat($pdf, 17)
    $tablePages = @()
    for ($i = 1; $i -le 32; $i++) {
        $table = $document.Tables.Item($i)
        $range = $table.Range.Duplicate
        $range.Collapse(1)
        $tablePages += [ordered]@{ Table = $i; Page = $range.Information(3); AdjustedPage = $range.Information(1); Columns = $table.Range.Cells.Count }
    }
    [ordered]@{ Pages = $pages; Tables = 32; TOCs = 1; TablePages = $tablePages; TOCText = $toc.Range.Text; PDF = $pdf } | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath (Join-Path $PSScriptRoot 'word-render-validation.json') -Encoding UTF8
    Progress 'Word render and pagination finished.'
} finally {
    if ($document) { $document.Close(0); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($document) }
    if ($word) { $word.Quit(); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($word) }
}
