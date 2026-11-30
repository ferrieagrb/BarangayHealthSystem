param([int]$RendererId = 22744)
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'renderer-native.ps1')
Add-Type -AssemblyName System.Drawing
$native = [RendererNative]::Get($RendererId)
if (!$native) { throw 'Renderer not found' }
$document = $native.Application.ActiveDocument
$window = $document.ActiveWindow
$window.View.Type = 3
$folder = Join-Path $PSScriptRoot 'layout-previews'
[void][IO.Directory]::CreateDirectory($folder)
$targets = @()
$toc = $document.TablesOfContents.Item(1).Range.Duplicate
$toc.Collapse(1)
$targets += [pscustomobject]@{ Name='toc'; Page=[int]$toc.Information(3) }
foreach ($entry in @(@('comparison',1),@('evaluation',4),@('thematic',13),@('test-cases',14),@('last-test',32))) {
    $range = $document.Tables.Item($entry[1]).Range.Duplicate
    $range.Collapse(1)
    $targets += [pscustomobject]@{ Name=$entry[0]; Page=[int]$range.Information(3) }
}
foreach ($target in $targets) {
    $page = $window.Panes.Item(1).Pages.Item($target.Page)
    $emf = Join-Path $folder ($target.Name+'.emf')
    [IO.File]::WriteAllBytes($emf,[byte[]]$page.EnhMetaFileBits)
    $im = [Drawing.Image]::FromFile($emf)
    try {
        $width=1400; $height=[int]($width*$im.Height/$im.Width)
        $bitmap=[Drawing.Bitmap]::new($width,$height)
        $g=[Drawing.Graphics]::FromImage($bitmap)
        try {
            $g.Clear([Drawing.Color]::White)
            $g.DrawImage($im,0,0,$width,$height)
            $bitmap.Save((Join-Path $folder ($target.Name+'.png')),[Drawing.Imaging.ImageFormat]::Png)
        } finally { $g.Dispose(); $bitmap.Dispose() }
    } finally { $im.Dispose() }
    Write-Output "Captured $($target.Name), physical page $($target.Page)."
}
$targets | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $folder 'page-map.json') -Encoding UTF8
[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'layout-work/live-formatted.xml'),$document.Content.WordOpenXML,[Text.UTF8Encoding]::new($false))
[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'layout-work/live-toc.txt'),$document.TablesOfContents.Item(1).Range.Text,[Text.UTF8Encoding]::new($false))
Write-Output 'Refreshed the live document snapshot.'
