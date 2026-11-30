param([int[]]$Pages = @(1,2))
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Runtime.WindowsRuntime
[void][Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime]
[void][Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime]
[void][Windows.Storage.Streams.InMemoryRandomAccessStream,Windows.Storage.Streams,ContentType=WindowsRuntime]
$asTask = [System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.IsGenericMethodDefinition -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' } | Select-Object -First 1
function Await($operation,$resultType) {
    $task = $asTask.MakeGenericMethod($resultType).Invoke($null, @($operation))
    return $task.GetAwaiter().GetResult()
}
$path = Join-Path $PSScriptRoot 'BHEAMS_CHECK INDENTIONS - FORMATTED.pdf'
$file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($path)) ([Windows.Storage.StorageFile])
$pdf = Await ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
$folder = Join-Path $PSScriptRoot 'layout-previews'
[void][IO.Directory]::CreateDirectory($folder)
foreach ($number in $Pages) {
    $page = $pdf.GetPage($number-1)
    $ras = [Windows.Storage.Streams.InMemoryRandomAccessStream]::new()
    try {
        $options = [Windows.Data.Pdf.PdfPageRenderOptions]::new()
        $options.DestinationWidth = 1400
        $action = $page.RenderToStreamAsync($ras,$options)
        [System.WindowsRuntimeSystemExtensions]::AsTask($action).GetAwaiter().GetResult()
        $inputStream = [System.IO.WindowsRuntimeStreamExtensions]::AsStreamForRead($ras)
        $out = [IO.File]::Create((Join-Path $folder "page-$number.png"))
        try { $inputStream.CopyTo($out) } finally { $out.Dispose() }
        Write-Output "Rendered page $number."
    } finally { $ras.Dispose(); $page.Dispose() }
}
