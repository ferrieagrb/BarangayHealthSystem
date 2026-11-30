$ErrorActionPreference = 'Stop'
$workspace = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
[xml]$results = Get-Content -Raw -LiteralPath (Join-Path $PSScriptRoot 'results.xml')
$groups = [ordered]@{
    'Authentication and Password Recovery' = @('LoginConfirmationTest', 'PasswordResetFlowTest')
    'Security and Role-Based Access' = @('SecurityControlsTest', 'SecurityHeadersTest', 'CitizenInventoryAccessTest')
    'Citizen Profiles and Record Review' = @('CitizenBirthDateMigrationTest', 'CitizenPhotoTest', 'CitizenRecordReviewTest', 'CitizenFamilyPlanningEligibilityTest', 'InputCapitalizationTest')
    'Family and Household Management' = @('FamilyRegistrationTest', 'FamilyCodeGeneratorTest')
    'Citizen Import and Data Validation' = @('CitizensImportFormattingTest', 'CitizensImportSubgroupTest', 'ImportHeadingPreviewTest')
    'BHW Assignments and Route Access' = @('BhwAssignmentsTest', 'BhwRouteConnectionsTest')
    'Disease Monitoring and BHW Reports' = @('BhwDiseaseMonitoringTest', 'DiagnosisRecordWorkloadForecasterTest')
    'Vaccination Records and Eligibility' = @('VaccinationEligibilityTest')
    'Referral Management' = @('ReferralCreationTest')
    'Medical Terminology Search' = @('MedicalTerminologySearchTest')
    'Supply Inventory and Stock Movements' = @('SupplyStockMovementTest', 'SupplyArchiveTest')
    'Administrative Records and Area Management' = @('AdminCitizenPurgeTest')
    'Super Administrator Modules' = @('SuperAdminModulesTest')
    'Reports, Exports, and Document Rendering' = @('ReportPdfDocumentTest', 'ReportPdfRenderingTest', 'ReportLetterheadTest', 'ReportExportEfficiencyTest')
    'Public Health Card and Privacy Controls' = @('PublicHealthIdSummaryTest')
    'Citizen Announcement Navigation' = @('CitizenAnnouncementReturnNavigationTest')
    'Appearance, Branding, and Pagination' = @('AppearancePreferencesTest', 'SiteLogoTest', 'PaginationUiTest')
    'Audit Log Filtering' = @('AuditActionLevelFilterTest')
    'Web Push Notifications and Keys' = @('WebPushNotificationsTest', 'GenerateWebPushKeysTest')
}
$allCases = @($results.SelectNodes('//testcase'))
$excluded = @($allCases | Where-Object { $_.class -match '\\ExampleTest$' })
$cases = @($allCases | Where-Object { $_.class -notmatch '\\ExampleTest$' })
$assigned = @{}
$rows = @()
foreach ($entry in $groups.GetEnumerator()) {
    $moduleCases = @($cases | Where-Object { ($_.class -split '\\')[-1] -in $entry.Value })
    if (!$moduleCases.Count) { continue }
    foreach ($case in $moduleCases) {
        $key = $case.class + '::' + $case.name
        if ($assigned.ContainsKey($key)) { throw "Duplicate grouping: $key" }
        $assigned[$key] = $true
    }
    $failed = @($moduleCases | Where-Object { $_.SelectSingleNode('failure|error') }).Count
    $skipped = @($moduleCases | Where-Object { $_.SelectSingleNode('skipped') }).Count
    $passed = $moduleCases.Count - $failed - $skipped
    $status = if ($failed) { 'Needs review' } elseif ($skipped) { 'Incomplete' } else { 'Passed' }
    $rows += [pscustomobject]@{ Module = $entry.Key; Tests = $moduleCases.Count; Passed = $passed; Failed = $failed; Skipped = $skipped; Status = $status }
}
if ($assigned.Count -ne $cases.Count) {
    $unmapped = $cases | Where-Object { !$assigned.ContainsKey($_.class + '::' + $_.name) }
    throw ('Unmapped tests: ' + ($unmapped.class -join ', '))
}
$total = ($rows | Measure-Object Tests -Sum).Sum
$passedTotal = ($rows | Measure-Object Passed -Sum).Sum
$failedTotal = ($rows | Measure-Object Failed -Sum).Sum
$skippedTotal = ($rows | Measure-Object Skipped -Sum).Sum
$overallStatus = if ($failedTotal) { 'Needs review' } elseif ($skippedTotal) { 'Incomplete' } else { 'Passed' }
$rows | Export-Csv -NoTypeInformation -Encoding UTF8 -LiteralPath (Join-Path $workspace 'test-documents/BHEAMS-Functional-Testing-Summary.csv')
function Escape-Xml([string]$value) { [System.Security.SecurityElement]::Escape($value) }
function Paragraph([string]$text, [bool]$bold = $false, [string]$align = 'left', [int]$size = 22, [int]$after = 120) {
    $weight = if ($bold) { '<w:b/>' } else { '' }
    '<w:p><w:pPr><w:jc w:val="' + $align + '"/><w:spacing w:after="' + $after + '" w:line="240" w:lineRule="auto"/></w:pPr><w:r><w:rPr>' + $weight + '<w:sz w:val="' + $size + '"/></w:rPr><w:t xml:space="preserve">' + (Escape-Xml $text) + '</w:t></w:r></w:p>'
}
function Cell([string]$text, [int]$width, [bool]$bold = $false, [string]$align = 'center', [bool]$shade = $false) {
    $fill = if ($shade) { '<w:shd w:fill="F2F2F2"/>' } else { '' }
    '<w:tc><w:tcPr><w:tcW w:w="' + $width + '" w:type="dxa"/><w:vAlign w:val="center"/>' + $fill + '</w:tcPr>' + (Paragraph $text $bold $align 19 0) + '</w:tc>'
}
$table = '<w:tbl><w:tblPr><w:tblW w:w="9000" w:type="dxa"/><w:jc w:val="center"/><w:tblLayout w:type="fixed"/><w:tblBorders><w:top w:val="single" w:sz="8" w:color="777777"/><w:bottom w:val="single" w:sz="8" w:color="777777"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders><w:tblCellMar><w:top w:w="74" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="74" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid><w:gridCol w:w="4500"/><w:gridCol w:w="1500"/><w:gridCol w:w="1400"/><w:gridCol w:w="1600"/></w:tblGrid>'
$table += '<w:tr><w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>' + (Cell 'MODULE' 4500 $true 'center' $true) + (Cell 'TOTAL TEST CASES' 1500 $true 'center' $true) + (Cell 'PASSED' 1400 $true 'center' $true) + (Cell 'STATUS' 1600 $true 'center' $true) + '</w:tr>'
foreach ($row in $rows) {
    $table += '<w:tr><w:trPr><w:cantSplit/></w:trPr>' + (Cell $row.Module 4500 $false 'left') + (Cell $row.Tests 1500) + (Cell $row.Passed 1400) + (Cell $row.Status 1600) + '</w:tr>'
}
$table += '<w:tr><w:trPr><w:cantSplit/></w:trPr>' + (Cell 'TOTAL' 4500 $true 'left' $true) + (Cell $total 1500 $true 'center' $true) + (Cell $passedTotal 1400 $true 'center' $true) + (Cell $overallStatus 1600 $true 'center' $true) + '</w:tr></w:tbl>'
$body = (Paragraph '3. Assess the system through systematic test execution to verify functional correctness, operational reliability, and security safeguards.' $true 'both' 23 180)
$body += (Paragraph 'Test execution date: November 30, 2026 | Environment: Local automated testing (PHPUnit / Laravel, SQLite in memory).' $false 'left' 19 160)
$body += $table
$body += (Paragraph '' $false 'left' 10 0)
$body += (Paragraph 'Table 11. Overall Summary of Functional Testing' $true 'center' 22 180)
$rate = if ($total) { [math]::Round(100 * $passedTotal / $total, 2) } else { 0 }
$body += (Paragraph "The system completed $total automated test cases across $($rows.Count) module groups. Of these, $passedTotal passed, $failedTotal failed or encountered errors, and $skippedTotal were skipped. The recorded pass rate was $rate%." $false 'both' 21 140)
$body += (Paragraph "Scope: Counts include automated feature tests and supporting unit checks; parameterized executions are counted separately. The $($excluded.Count) framework example tests are excluded. Module groups summarize related test suites rather than individual website pages. These results do not constitute a manual usability or production acceptance evaluation." $false 'both' 18 100)
$body += (Paragraph 'Source: artifacts/functional-testing/results.xml. Functional-requirement totals are omitted because a verified requirement-to-test traceability matrix was not supplied.' $false 'both' 18 0)
if ($failedTotal -or $skippedTotal) {
    $body += '<w:p><w:r><w:br w:type="page"/></w:r></w:p>'
    $body += Paragraph 'Execution Exceptions' $true 'left' 26 180
    foreach ($case in $cases) {
        $issue = $case.SelectSingleNode('failure|error|skipped')
        if ($issue) { $body += Paragraph ($case.class + '::' + $case.name + ' - ' + $issue.message) $false 'left' 20 120 }
    }
}
$ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
$section = '<w:sectPr><w:headerReference w:type="default" r:id="rId1"/><w:footerReference w:type="default" r:id="rId2"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1300" w:right="1440" w:bottom="1100" w:left="1440" w:header="480" w:footer="480"/></w:sectPr>'
$documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' + $ns + '><w:body>' + $body + $section + '</w:body></w:document>'
$header = '<?xml version="1.0" encoding="UTF-8"?><w:hdr ' + $ns + '>' + (Paragraph 'B H E A M S' $true 'center' 24 20) + (Paragraph 'Barangay Health and Emergency Management System' $false 'center' 19 20) + (Paragraph 'Functional Testing Summary' $false 'center' 18 0) + '</w:hdr>'
$footer = '<?xml version="1.0" encoding="UTF-8"?><w:ftr ' + $ns + '><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:sz w:val="20"/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:ftr>'
$parts = @{
    '[Content_Types].xml' = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>'
    '_rels/.rels' = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>'
    'word/document.xml' = $documentXml
    'word/header1.xml' = $header
    'word/footer1.xml' = $footer
    'word/styles.xml' = '<?xml version="1.0" encoding="UTF-8"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman"/><w:sz w:val="22"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="0"/></w:pPr></w:pPrDefault></w:docDefaults></w:styles>'
    'word/_rels/document.xml.rels' = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>'
}
Add-Type -AssemblyName System.IO.Compression
$docxPath = Join-Path $workspace 'test-documents/BHEAMS-Functional-Testing-Summary.docx'
$stream = [IO.File]::Open($docxPath, [IO.FileMode]::Create)
$archive = New-Object IO.Compression.ZipArchive($stream, [IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($part in $parts.GetEnumerator()) {
        [xml]$validated = $part.Value
        $zipEntry = $archive.CreateEntry($part.Key)
        $writer = New-Object IO.StreamWriter($zipEntry.Open(), (New-Object Text.UTF8Encoding($false)))
        try { $writer.Write($part.Value) } finally { $writer.Dispose() }
    }
} finally { $archive.Dispose(); $stream.Dispose() }
$word = $null; $doc = $null
$metadata = [ordered]@{ Modules = $rows.Count; Tests = $total; Passed = $passedTotal; Failed = $failedTotal; Skipped = $skippedTotal; Excluded = $excluded.Count; DOCX = $docxPath }
try {
    $word = New-Object -ComObject Word.Application
    $word.Visible = $false; $word.DisplayAlerts = 0
    $doc = $word.Documents.Open($docxPath, $false, $true, $false)
    $doc.Repaginate()
    $pages = $doc.ComputeStatistics(2)
    $pdfPath = [IO.Path]::ChangeExtension($docxPath, '.pdf')
    $doc.ExportAsFixedFormat($pdfPath, 17)
    $metadata.Pages = $pages
    $metadata.PDF = $pdfPath
} catch {
    $metadata.WordRender = 'Unavailable in this execution session. Use the companion PDF renderer.'
} finally {
    if ($doc) { $doc.Close(0); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($doc) }
    if ($word) { $word.Quit(); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($word) }
}
$metadata | ConvertTo-Json | Tee-Object -FilePath (Join-Path $PSScriptRoot 'summary.json')
