<?php
/** Build the requested appendix directly from PHPUnit evidence and source. */
declare(strict_types=1);
$root = dirname(__DIR__, 2);
$out = __DIR__;
$modules = [
 ['AUTH','Authentication and Password Recovery',21,['LoginConfirmationTest','PasswordResetFlowTest']],
 ['SEC','Security and Role-Based Access',15,['SecurityControlsTest','SecurityHeadersTest']],
 ['CIT','Citizen Profiles and Record Review',25,['CitizenPhotoTest','CitizenRecordReviewTest','CitizenFamilyPlanningEligibilityTest','CitizenInventoryAccessTest','CitizenBirthDateMigrationTest']],
 ['FAM','Family and Household Management',17,['FamilyCodeGeneratorTest','FamilyRegistrationTest']],
 ['IMP','Citizen Import and Data Validation',38,['CitizensImportSubgroupTest','CitizensImportFormattingTest','ImportHeadingPreviewTest']],
 ['BHW','BHW Assignments and Route Access',7,['BhwAssignmentsTest','BhwRouteConnectionsTest']],
 ['DIS','Disease Monitoring and BHW Reports',21,['BhwDiseaseMonitoringTest','DiagnosisRecordWorkloadForecasterTest']],
 ['VAC','Vaccination Records and Eligibility',9,['VaccinationEligibilityTest']],
 ['REF','Referral Management',10,['ReferralCreationTest']],
 ['MED','Medical Terminology Search',27,['MedicalTerminologySearchTest']],
 ['SUP','Supply Inventory and Stock Movements',12,['SupplyArchiveTest','SupplyStockMovementTest']],
 ['ADM','Administrative Records and Area Management',8,['AdminCitizenPurgeTest']],
 ['SA','Super Administrator Modules',8,['SuperAdminModulesTest']],
 ['RPT','Reports, Exports, and Document Rendering',9,['ReportPdfDocumentTest','ReportExportEfficiencyTest','ReportLetterheadTest','ReportPdfRenderingTest']],
 ['PUB','Public Health Card and Privacy Controls',14,['PublicHealthIdSummaryTest']],
 ['ANN','Citizen Announcement Navigation',4,['CitizenAnnouncementReturnNavigationTest']],
 ['APP','Appearance, Branding, and Pagination',13,['AppearancePreferencesTest','SiteLogoTest','PaginationUiTest','InputCapitalizationTest']],
 ['AUD','Audit Log Filtering',3,['AuditActionLevelFilterTest']],
 ['PUSH','Web Push Notifications and Keys',5,['WebPushNotificationsTest','GenerateWebPushKeysTest']],
];
$specialSecurity=['test_password_updates_validate_current_password_confirmation_and_length_for_every_role','test_email_verification_can_be_sent_and_signed_link_marks_email_verified','test_email_delivery_failures_show_a_useful_message_on_settings'];
$junit=simplexml_load_file("$out/phpunit-results.xml");
if (!$junit) throw new RuntimeException('Missing JUnit evidence.');
$datasets = [
 'test_each_subgroup_is_matched_to_itself'=>[['3a','3A'],['3B','3B'],['3c','3C'],['3 d','3D'],['3-C','3C'],['c','3C'],['Purok 3C','3C'],['4c',null],['3e',null]],
 'test_import_preserves_unknown_birth_date_and_does_not_invent_a_username'=>[[null],[''],['2/31/2026']],
 'test_invalid_required_name_skips_row'=>array_map(fn($x)=>[$x],['Josh@','Josh2','J. Adrian','Josh-Adrian',"O'Neil",'Josh.','Josh Jr. Adrian']),
 'test_contact_formats_are_normalized_or_reported'=>[['09123456789','09123456789'],[9123456789.0,'09123456789'],['639123456789','09123456789'],['+63 912-345-6789','09123456789'],['',''],['08123456789',''],['0912345678',''],['091234567890',''],['0912.345.6789',''],['09123@56789','']],
 'test_header_preview_and_chunked_import_preserve_later_rows'=>[['csv'],['xlsx']],
];
function prose(string $s): string {
 $s=preg_replace('/^test_(it_)?/','',$s);
 $s=str_replace('_',' ',$s);
 $s=preg_replace_callback('/\b(bhw|qr|pdf|csv|xlsx|icd|nlm|cdc|cvx|who|doh|atc|vapid|uuid|id|api|json)\b/i',fn($m)=>strtoupper($m[0]),$s);
 $s=str_replace(['rxnorm','superadmin','ecards'],['RxNorm','Super Admin','e-cards'],$s);
 return ucfirst($s);
}
function methodBody(string $source,string $method): string {
 $tokens=token_get_all($source); $found=false; $body=''; $depth=0; $capture=false;
 foreach($tokens as $t){
  if(is_array($t)){if($t[0]===T_STRING && $t[1]===$method) $found=true; if($capture)$body.=$t[1];}
  else {if($found && !$capture && $t==='{'){$capture=true;$depth=1;continue;} if($capture){if($t==='{')$depth++;if($t==='}')$depth--;if($depth===0)return $body;$body.=$t;}}
 }
 throw new RuntimeException("Method missing: $method");
}
$excluded=[];
foreach($junit->xpath('//testcase') as $t){
 $class=(string)$t['class'];$short=substr($class,strrpos($class,'\\')+1);$name=(string)$t['name'];$method=preg_replace('/ with data set .*$/','',$name);
 if($short==='ExampleTest'){$excluded[]=$class.'::'.$name;continue;}
 $idx=null;
 foreach($modules as $i=>$m)if(in_array($short,$m[3],true)){$idx=$i;break;}
 if($short==='AppearancePreferencesTest' && in_array($method,$specialSecurity,true))$idx=1;
 if($idx===null)throw new RuntimeException("Unmapped $class");
 $path=str_replace('\\','/',$class).'.php';$path=preg_replace('#^Tests/#','tests/',$path);
 $source=file_get_contents("$root/$path");$body=methodBody($source,$method);
 preg_match('/with data set #(\d+)/',$name,$dm);$di=isset($dm[1])?(int)$dm[1]:null;
 $data=$di!==null?($datasets[$method][$di]??throw new RuntimeException("Unknown dataset $name")):null;
 $scenario=prose($method);$expected=$scenario.'.';$input='';
 if($data!==null){$input='Input: '.json_encode($data[0],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).'.';
  if(count($data)>1)$expected.=' Expected value: '.json_encode($data[1],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).'.';
  $scenario.=' (variant '.($di+1).')';
 }
 preg_match_all('/\$this->(getJson|postJson|putJson|patchJson|deleteJson|get|post|put|patch|delete)\(\s*(?:route\(\s*)?[\'\"]([^\'\"]+)[\'\"]/',$body,$matches,PREG_SET_ORDER);
 $actions=[];foreach($matches as $match){$action=strtoupper(str_replace('Json','',$match[1])).' '.$match[2];if(!in_array($action,$actions,true))$actions[]=$action;}
 $steps=['1. Load the source case fixtures.'];
 if($actions){$steps[]='2. Exercise '.implode('; ',array_slice($actions,0,5)).(count($actions)>5?'; and the remaining requests in the source case.':'.');}
 else {$steps[]='2. Invoke the service, renderer or component under test'.($input?' with the specified input.':'.');}
 $steps[]='3. Check the expected output and saved state.';
 preg_match_all('/(?:->|::)(assert[A-Za-z0-9_]+)\(/',$body,$am);
 $checks=array_values(array_unique($am[1]));
 $status=isset($t->failure)?'Failed':(isset($t->error)?'Error':(isset($t->skipped)?'Skipped':'Passed'));
 $checkLabels=['assertRedirect'=>'redirect destination','assertAuthenticatedAs'=>'authenticated identity','assertGuest'=>'unauthenticated state','assertNull'=>'empty value','assertNotNull'=>'present value','assertNothingSent'=>'no notification sent','assertSentTo'=>'notification recipient','assertSame'=>'exact output values','assertEquals'=>'expected values','assertTrue'=>'required condition','assertFalse'=>'prohibited condition','assertOk'=>'successful response','assertStatus'=>'HTTP status','assertForbidden'=>'access denied','assertNotFound'=>'record unavailable','assertSessionHas'=>'session message','assertSessionHasErrors'=>'validation errors','assertSessionHasNoErrors'=>'valid submission','assertDatabaseHas'=>'saved record','assertDatabaseMissing'=>'absent record','assertDatabaseCount'=>'record count','assertSee'=>'visible content','assertDontSee'=>'hidden content','assertJson'=>'JSON values','assertJsonPath'=>'JSON field values','assertJsonCount'=>'JSON record count','assertJsonStructure'=>'response structure','assertCount'=>'result count','assertStringContainsString'=>'required output text','assertStringNotContainsString'=>'excluded output text','assertFileExists'=>'generated file','assertSoftDeleted'=>'archived record'];
 $labels=[];foreach($checks as $check){$label=$checkLabels[$check]??strtolower(preg_replace('/(?<!^)[A-Z]/',' $0',substr($check,6)));if(!in_array($label,$labels,true))$labels[]=$label;}
 $testCase=($input?$input.' ':'').'Check '.implode(', ',array_slice($labels,0,4)).(count($labels)>4?', and remaining source assertions.':'.');
 $n=count($modules[$idx]['cases']??[])+1;$id=$modules[$idx][0].'-'.str_pad((string)$n,3,'0',STR_PAD_LEFT);
 $modules[$idx]['cases'][]=['id'=>$id,'scenario'=>$scenario,'testCase'=>$testCase,'steps'=>implode("\n",$steps),'expected'=>$expected,'actual'=>$status==='Passed'?'Expected checks passed ('.(string)$t['assertions'].' assertions).':$status.': '.trim((string)($t->failure??$t->error??$t->skipped)),'postcondition'=>'Test fixtures reset after the case.','remark'=>$status,'source'=>$path,'method'=>$name,'assertionChecks'=>$checks,'assertions'=>(int)$t['assertions'],'seconds'=>(float)$t['time']];
}
foreach($modules as $m)if(count($m['cases']??[])!==$m[2])throw new RuntimeException($m[1].': actual '.count($m['cases']??[]).' vs '.$m[2]);
$count=array_sum(array_map(fn($m)=>count($m['cases']),$modules));if($count!==266)throw new RuntimeException('Total mismatch');
$passed=array_sum(array_map(fn($m)=>count(array_filter($m['cases'],fn($c)=>$c['remark']==='Passed')),$modules));
$meta=['prepared'=>'2026-11-30','timezone'=>'Asia/Manila','cases'=>$count,'passed'=>$passed,'modules'=>count($modules),'excludedSmokeTests'=>$excluded,'resultScope'=>'Fresh local PHPUnit unit and feature execution using SQLite :memory:; external providers mocked where defined by source tests. Does not assert live-browser or production execution.'];
file_put_contents("$out/test-cases.json",json_encode(['metadata'=>$meta,'modules'=>$modules],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
$csv=fopen("$out/BHEAMS-266-Test-Cases.csv",'w');fwrite($csv,"\xEF\xBB\xBF");fputcsv($csv,['Module','#','Test Scenario','Test Cases','Test Step','Expected Result','Actual Result','Post Condition','Remark','Source File','Source Test','Assertion Checks']);
foreach($modules as $m)foreach($m['cases'] as $c)fputcsv($csv,[$m[1],$c['id'],$c['scenario'],$c['testCase'],$c['steps'],$c['expected'],$c['actual'],$c['postcondition'],$c['remark'],$c['source'],$c['method'],implode(', ',$c['assertionChecks'])]);fclose($csv);
function esc(string $s):string{return htmlspecialchars($s,ENT_XML1|ENT_QUOTES,'UTF-8');}
function p(string $s,bool $bold=false,int $size=24,bool $keep=false):string{
 $runs='';foreach(explode("\n",$s) as $i=>$line)$runs.=($i?'<w:r><w:br/></w:r>':'').'<w:r><w:rPr>'.($bold?'<w:b/>':'').'<w:sz w:val="'.$size.'"/></w:rPr><w:t xml:space="preserve">'.esc($line).'</w:t></w:r>';
 return '<w:p><w:pPr>'.($keep?'<w:keepNext/>':'').'<w:spacing w:after="70" w:line="240" w:lineRule="auto"/></w:pPr>'.$runs.'</w:p>';
}
function table(array $rows,array $widths):string{
 $s='<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblLayout w:type="fixed"/><w:tblBorders>';
 foreach(['top','left','bottom','right','insideH','insideV'] as $b)$s.='<w:'.$b.' w:val="single" w:sz="4" w:color="777777"/>';
 $s.='</w:tblBorders><w:tblCellMar><w:top w:w="70" w:type="dxa"/><w:left w:w="75" w:type="dxa"/><w:bottom w:w="70" w:type="dxa"/><w:right w:w="75" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
 foreach($widths as $w)$s.='<w:gridCol w:w="'.$w.'"/>';$s.='</w:tblGrid>';
 foreach($rows as $n=>$row){$s.='<w:tr><w:trPr><w:cantSplit/>'.($n===0?'<w:tblHeader/>':'').'</w:trPr>';foreach($row as $i=>$cell)$s.='<w:tc><w:tcPr><w:tcW w:w="'.$widths[$i].'" w:type="dxa"/>'.($n===0?'<w:shd w:fill="EEEEEE"/>':'').'<w:vAlign w:val="top"/></w:tcPr>'.p((string)$cell,$n===0).'</w:tc>';$s.='</w:tr>';}
 return $s.'</w:tbl>';
}
$xml=p('APPENDIX: FUNCTIONAL TEST CASES',true,32).p('Barangay Health Electronic Automated Management System (BHEAMS)',true,26).p('266 test cases | 19 modules | Prepared 30 November 2026').p('Format: #, Test Scenario, Test Cases, Test Step, Expected Result, Actual Result, Post Condition, and Remark.').p($meta['resultScope']).p('Each row maps to one executed source test, including separate data-provider variants. The two ExampleTest smoke checks are excluded. Detailed source references and assertion checks are supplied in the companion CSV.').p('Testing summary',true,28,true);
$summary=[['MODULE','TOTAL TEST CASES','PASSED','STATUS']];foreach($modules as $m){$pass=count(array_filter($m['cases'],fn($c)=>$c['remark']==='Passed'));$summary[]=[$m[1],$m[2],$pass,$pass===$m[2]?'Passed':'Review'];}$summary[]=['TOTAL',266,$passed,$passed===266?'Passed':'Review'];$xml.=table($summary,[8800,1900,1500,1760]);
foreach($modules as $i=>$m){$xml.='<w:p><w:r><w:br w:type="page"/></w:r></w:p>'.p('Test '.($i+1).': '.$m[1],true,28,true).p('Test Case Description: Verify the behaviors listed below for '.$m[1].'. '.$m[2].' executed cases.',false,24,true);
 $rows=[['#','Test Scenario','Test Cases','Test Step','Expected Result','Actual Result','Post Condition','Remark']];
 foreach($m['cases'] as $c)$rows[]=[$c['id'],$c['scenario'],$c['testCase'],$c['steps'],$c['expected'],$c['actual'],$c['postcondition'],$c['remark']];
 $xml.=table($rows,[800,2300,1550,2900,2350,1450,1750,760]);
}
$xml.='<w:sectPr><w:footerReference w:type="default" r:id="rIdFooter"/><w:pgSz w:w="16840" w:h="11900" w:orient="landscape"/><w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720" w:header="300" w:footer="300"/></w:sectPr>';
$zip=new ZipArchive();$docx="$out/BHEAMS-266-Detailed-Test-Cases.docx";if($zip->open($docx,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Cannot create document');
$zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>');
$zip->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
$zip->addFromString('word/document.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><w:body>'.$xml.'</w:body></w:document>');
$zip->addFromString('word/_rels/document.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rIdFooter" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/></Relationships>');
$zip->addFromString('word/styles.xml','<?xml version="1.0"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman"/><w:sz w:val="24"/></w:rPr></w:rPrDefault></w:docDefaults></w:styles>');
$zip->addFromString('word/footer1.xml','<?xml version="1.0"?><w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:t>BHEAMS | Functional Test Cases | Page </w:t></w:r><w:fldSimple w:instr="PAGE"/></w:p></w:ftr>');$zip->close();
file_put_contents("$out/validation.json",json_encode($meta,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));echo json_encode($meta,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
