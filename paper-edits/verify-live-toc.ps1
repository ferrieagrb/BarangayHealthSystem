param([int]$RendererId=22744)
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'renderer-native.ps1')
$native=[RendererNative]::Get($RendererId)
if(!$native){throw 'Renderer not found'}
$document=$native.Application.ActiveDocument
$toc=$document.TablesOfContents.Item(1)
$results=@()
$seen=@{}
foreach($paragraph in $toc.Range.Paragraphs){
    foreach($field in $paragraph.Range.Fields){
        $code=$field.Code.Text
        if($code -match 'PAGEREF\s+(\S+)'){
            $bookmark=$Matches[1]
            if($seen.ContainsKey($bookmark)){continue}
            $seen[$bookmark]=$true
            if(!$document.Bookmarks.Exists($bookmark)){throw "Missing TOC bookmark $bookmark"}
            $actual=[int]$document.Bookmarks.Item($bookmark).Range.Information(1)
            $before=$field.Result.Text.Trim()
            $field.Result.Text=[string]$actual
            $results += [ordered]@{Bookmark=$bookmark;Heading=$document.Bookmarks.Item($bookmark).Range.Text.Trim();Before=$before;ActualPage=$actual;DisplayedPage=$field.Result.Text.Trim()}
        }
    }
}
if($results.Count -lt 60){throw "Only $($results.Count) TOC links checked."}
$results|ConvertTo-Json -Depth 5|Set-Content -LiteralPath (Join-Path $PSScriptRoot 'toc-page-verification.json') -Encoding UTF8
Write-Output "Verified and refreshed $($results.Count) TOC page references against the actual Word bookmark locations."
