<?php
/** Formatting only. Preserve every original text node and every media payload. */
declare(strict_types=1);
const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
$source=$argv[1]??throw new RuntimeException('Source required');
$target=__DIR__.'/BHEAMS_CHECK INDENTIONS - FORMATTED.docx';
if(file_exists($target))throw new RuntimeException('Output already exists');
$sourceHash=hash_file('sha256',$source);
if(!copy($source,$target))throw new RuntimeException('Cannot copy source');
$z=new ZipArchive();$z->open($target);
function part(ZipArchive $z,string $p):array{$d=new DOMDocument();$d->preserveWhiteSpace=true;$d->loadXML($z->getFromName($p));$x=new DOMXPath($d);$x->registerNamespace('w',W);return[$d,$x];}
function e(DOMDocument $d,string $n):DOMElement{return $d->createElementNS(W,'w:'.$n);}
function child(DOMElement $p,string $name):DOMElement{foreach($p->childNodes as $c)if($c instanceof DOMElement&&$c->namespaceURI===W&&$c->localName===$name)return $c;$n=e($p->ownerDocument,$name);$p->appendChild($n);return $n;}
function prop(DOMElement $p,string $name,array $attrs):DOMElement{$n=child($p,$name);if(in_array($name,['cantSplit','tblHeader'],true)&&isset($attrs['val']))$attrs['val']=$attrs['val']?'on':'off';foreach($attrs as $key=>$v)$n->setAttributeNS(W,'w:'.$key,(string)$v);return $n;}
function remove(DOMNode $p,DOMXPath $x,string $query):void{foreach(iterator_to_array($x->query($query,$p)) as $n)$n->parentNode->removeChild($n);}
function textOf(DOMNode $p,DOMXPath $x):string{return implode('',array_map(fn($n)=>$n->textContent,iterator_to_array($x->query('.//w:t',$p))));}
function indent(DOMElement $p,int $left=0,int $first=0,int $hanging=0):void{$n=child($p,'ind');while($n->attributes->length)$n->removeAttributeNode($n->attributes->item(0));$a=['left'=>$left,'right'=>0];if($hanging)$a['hanging']=$hanging;else $a['firstLine']=$first;foreach($a as $k=>$v)$n->setAttributeNS(W,'w:'.$k,(string)$v);}
function font(DOMElement $p,string $name,int $size):void{$f=child($p,'rFonts');while($f->attributes->length)$f->removeAttributeNode($f->attributes->item(0));foreach(['ascii','hAnsi','eastAsia','cs'] as $k)$f->setAttributeNS(W,'w:'.$k,$name);prop($p,'sz',['val'=>$size]);prop($p,'szCs',['val'=>$size]);}
function ppr(DOMElement $p):DOMElement{$pr=child($p,'pPr');if($p->firstChild!==$pr)$p->insertBefore($pr,$p->firstChild);return $pr;}
[$d,$x]=part($z,'word/document.xml');[$s,$sx]=part($z,'word/styles.xml');[$n,$nx]=part($z,'word/numbering.xml');
$originalTexts=array_map(fn($v)=>$v->textContent,iterator_to_array($x->query('//w:t')));
$paras=iterator_to_array($x->query('//w:body/w:p'));
$tables=iterator_to_array($x->query('//w:body/w:tbl'));
if(count($tables)!==32)throw new RuntimeException('Expected 32 manuscript tables');
// All sections use the same physical one-inch margins and A4 paper.
foreach($x->query('//w:sectPr') as $sect){prop($sect,'pgSz',['w'=>11906,'h'=>16838,'orient'=>'portrait']);prop($sect,'pgMar',['top'=>1440,'bottom'=>1440,'left'=>1440,'right'=>1440,'header'=>720,'footer'=>720,'gutter'=>0]);remove($sect,$x,'w:cols/w:col');prop($sect,'cols',['num'=>1,'space'=>720,'equalWidth'=>1]);}
$mainSect=$x->query('/w:document/w:body/w:sectPr')->item(0);
// A landscape appendix keeps the eight-column test tables legible at 10 pt.
$appendixStart=$paras[1151];
if(trim(textOf($appendixStart,$x))!=='Appendices')throw new RuntimeException('Appendix position changed');
$boundary=e($d,'p');$boundaryPr=ppr($boundary);$portrait=$mainSect->cloneNode(true);prop($portrait,'type',['val'=>'nextPage']);$boundaryPr->appendChild($portrait);$appendixStart->parentNode->insertBefore($boundary,$appendixStart);
prop($mainSect,'pgSz',['w'=>16838,'h'=>11906,'orient'=>'landscape']);
remove($mainSect,$x,'w:pgNumType');prop($mainSect,'pgNumType',['fmt'=>'decimal']);
// The new boundary ends the portrait body without restarting page numbering.
remove($portrait,$x,'w:pgNumType');prop($portrait,'pgNumType',['fmt'=>'decimal','start'=>1]);
// Original front-matter numbering remains Roman; main manuscript starts at 1.
$sections=iterator_to_array($x->query('//w:sectPr'));
prop($sections[0],'pgNumType',['fmt'=>'lowerRoman','start'=>1]);prop($sections[0],'titlePg',['val'=>1]);
// The source's final footer already contains PAGE; share it across sections.
$footer=$x->query('w:footerReference[@w:type="default"]',$mainSect)->item(0);
if(!$footer)throw new RuntimeException('Page footer missing');
$footerId=$footer->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
foreach($sections as $si=>$sect){
 remove($sect,$x,'w:footerReference[@w:type="default" or @w:type="even"]');
 foreach(['default','even'] as $kind){$ref=e($d,'footerReference');$ref->setAttributeNS(W,'w:type',$kind);$ref->setAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','r:id',$footerId);$sect->insertBefore($ref,$sect->firstChild);}
 if($si>0)remove($sect,$x,'w:titlePg');
}
// Use existing headings; do not invent or rename any section text.
$chapterIndices=[42,76,248,531,971];
$chapterTitles=[43,77,249,532,972];
$major=[44,51,60,69,79,143,150,199,251,259,267,276,282,291,376,424,496,510,534,829,967,975,1010,1019];
$minor=[52,54,61,63,81,85,90,94,107,112,117,124,128,133,138,200,297,425,535,536,566,590,619,716,777,845,858,869,881,892,906,919,934,960];
$customHeading=[];
foreach($chapterIndices as $i)$customHeading[$i]=[1,'center'];
foreach($chapterTitles as $i)$customHeading[$i]=[2,'center'];
foreach($major as $i)$customHeading[$i]=[2,'left'];
foreach($minor as $i)$customHeading[$i]=[3,'left'];
$customHeading[1035]=[1,'left'];$customHeading[1152]=[1,'center'];
foreach($paras as $zero=>$p){$i=$zero+1;$text=trim(textOf($p,$x));$pr=ppr($p);
 if($i<42){if($text==='')remove($pr,$x,'w:outlineLvl | w:pStyle[@w:val="Heading1" or @w:val="Heading2"]');if($x->evaluate('string(w:jc/@w:val)',$pr)==='center')indent($pr);continue;}
 if($text===''){remove($pr,$x,'w:outlineLvl | w:pStyle[@w:val="Heading1" or @w:val="Heading2" or @w:val="Heading3"]');continue;}
 if(isset($customHeading[$i])){
  [$level,$align]=$customHeading[$i];prop($pr,'pStyle',['val'=>'Heading'.$level]);prop($pr,'outlineLvl',['val'=>$level-1]);indent($pr);prop($pr,'jc',['val'=>$align]);prop($pr,'keepNext',['val'=>1]);prop($pr,'keepLines',['val'=>1]);
  prop($pr,'spacing',['before'=>($level===1?240:160),'after'=>120,'line'=>276,'lineRule'=>'auto']);
  if(in_array($i,$chapterIndices,true)||$i===1035)prop($pr,'pageBreakBefore',['val'=>1]);
  // Implication is a section heading, not an item in the evaluation sublist.
  if($i===967)remove($pr,$x,'w:numPr');
 }elseif($x->query('.//w:drawing | .//w:pict | .//m:oMath',$p)->length){indent($pr);prop($pr,'jc',['val'=>'center']);}
 elseif(preg_match('/^(Figure|Table)\s+\d+[.:]/u',$text)){indent($pr);prop($pr,'jc',['val'=>'center']);prop($pr,'keepLines',['val'=>1]);prop($pr,'spacing',['before'=>120,'after'=>120]);}
 elseif($i>1035&&$i<1152){indent($pr,720,0,720);prop($pr,'jc',['val'=>'left']);}
 elseif($x->query('w:numPr',$pr)->length){$level=(int)$x->evaluate('string(w:numPr/w:ilvl/@w:val)',$pr);indent($pr,720+360*$level,0,360);}
 elseif(preg_match('/^(?:\d+(?:\.\d+)*[.)]?|[a-zA-Z][.)])\s*\S/u',$text)&&mb_strlen($text)<160){indent($pr,720,0,360);}
 elseif($x->evaluate('string(w:jc/@w:val)',$pr)==='center'){indent($pr);}
 elseif($i<1035){indent($pr,0,720);prop($pr,'jc',['val'=>'both']);}
 // Heading/list styles may carry phantom outline levels: keep explicit hierarchy only.
 if(!isset($customHeading[$i])&&$x->query('w:pStyle[starts-with(@w:val,"Heading")]',$pr)->length){remove($pr,$x,'w:pStyle | w:outlineLvl');}
 if(isset($customHeading[$i]))foreach($x->query('w:r/w:rPr',$p) as $rpr){font($rpr,'Times New Roman',24);prop($rpr,'b',['val'=>1]);$color=child($rpr,'color');while($color->attributes->length)$color->removeAttributeNode($color->attributes->item(0));$color->setAttributeNS(W,'w:val','000000');}
}
// Align numbering indents globally, preserving existing sequence definitions.
foreach($nx->query('//w:lvl') as $lvl){$level=(int)$lvl->getAttributeNS(W,'ilvl');$pr=child($lvl,'pPr');indent($pr,720+360*$level,0,360);remove($pr,$nx,'w:tabs');prop($lvl,'suff',['val'=>'tab']);}
// These four contiguous lettered subitems were split over three numbering IDs.
foreach([1001,1003,1005,1007] as $index){$pr=ppr($paras[$index-1]);prop(child($pr,'numPr'),'numId',['val'=>47]);}
// Retain the manually typed 2.2 heading, and continue automatic evaluation labels after it.
$num22=$nx->query('//w:num[@w:numId="22"]')->item(0);
$abstract22=$nx->evaluate('string(w:abstractNumId/@w:val)',$num22);
$nextId=1;foreach($nx->query('//w:num') as $v)$nextId=max($nextId,(int)$v->getAttributeNS(W,'numId')+1);
foreach([845=>1,869=>3,881=>4,892=>5,906=>6,919=>7,934=>8] as $index=>$start){
 $num=e($n,'num');$num->setAttributeNS(W,'w:numId',(string)$nextId);prop($num,'abstractNumId',['val'=>$abstract22]);
 foreach([0=>2,1=>$start] as $level=>$value){$over=e($n,'lvlOverride');$over->setAttributeNS(W,'w:ilvl',(string)$level);prop($over,'startOverride',['val'=>$value]);$num->appendChild($over);}
 $n->documentElement->appendChild($num);prop(child(ppr($paras[$index-1]),'numPr'),'numId',['val'=>$nextId++]);
}
// Standard table widths are tied to the actual page text rectangle.
$caseCount=0;
foreach($tables as $ti=>$table){$test=$ti>=13;$total=$test?13958:9026;
 if($test)$widths=[900,2250,2000,2450,2100,1550,1600,1108];
 elseif($ti===0)$widths=[2300,1121,1121,1121,1121,1121,1121];
 elseif($ti===1)$widths=[1500,3000,4526];
 elseif($ti===2)$widths=[4900,1600,1150,1376];
 elseif($ti===12)$widths=[1300,1600,1400,1900,500,650,1676];
 else $widths=[3300,1150,2150,2426];
 if(array_sum($widths)!==$total)throw new RuntimeException('Bad table width');
 $pr=child($table,'tblPr');remove($pr,$x,'w:tblpPr | w:tblInd');prop($pr,'tblW',['type'=>'dxa','w'=>$total]);prop($pr,'jc',['val'=>'center']);prop($pr,'tblLayout',['type'=>'fixed']);prop($pr,'tblCellSpacing',['type'=>'dxa','w'=>0]);
 $m=child($pr,'tblCellMar');while($m->firstChild)$m->removeChild($m->firstChild);foreach(['top','left','bottom','right'] as $side)prop($m,$side,['type'=>'dxa','w'=>75]);
 $grid=child($table,'tblGrid');while($grid->firstChild)$grid->removeChild($grid->firstChild);foreach($widths as $width)propNew($grid,'gridCol',['w'=>$width]);
 $rows=iterator_to_array($x->query('w:tr',$table));if($test)$caseCount+=count($rows)-3;
 foreach($rows as $ri=>$row){$rpr=child($row,'trPr');if($row->firstChild!==$rpr)$row->insertBefore($rpr,$row->firstChild);remove($row,$x,'w:tblPrEx');remove($rpr,$x,'w:jc | w:trHeight | w:gridBefore | w:gridAfter | w:wBefore | w:wAfter');
  $isHeader=$test?$ri<3:$ri===0;prop($rpr,'tblHeader',['val'=>$isHeader?1:0]);prop($rpr,'cantSplit',['val'=>$isHeader?1:0]);
  $column=0;foreach($x->query('w:tc',$row) as $cell){$cp=child($cell,'tcPr');if($cell->firstChild!==$cp)$cell->insertBefore($cp,$cell->firstChild);$span=max(1,(int)$x->evaluate('string(w:gridSpan/@w:val)',$cp));if($column+$span>count($widths))throw new RuntimeException('Unexpected spans');$width=array_sum(array_slice($widths,$column,$span));prop($cp,'tcW',['type'=>'dxa','w'=>$width]);remove($cp,$x,'w:tcMar | w:tcFitText | w:noWrap');prop($cp,'vAlign',['val'=>'top']);$column+=$span;
   foreach($x->query('w:p',$cell) as $p){$pp=ppr($p);indent($pp);remove($pp,$x,'w:tabs | w:pageBreakBefore | w:outlineLvl');prop($pp,'wordWrap',['val'=>1]);prop($pp,'keepNext',['val'=>($test&&$ri<2)?1:0]);prop($pp,'keepLines',['val'=>0]);prop($pp,'spacing',['before'=>0,'after'=>40,'line'=>240,'lineRule'=>'auto']);if($test)prop($pp,'jc',['val'=>'left']);
    foreach($x->query('w:r',$p) as $run){$rp=child($run,'rPr');if($run->firstChild!==$rp)$run->insertBefore($rp,$run->firstChild);prop($rp,'sz',['val'=>20]);prop($rp,'szCs',['val'=>20]);if($isHeader){font($rp,'Arial',($ti===0||$ti===12)?18:20);prop($rp,'b',['val'=>1]);}}
   }
  }if($column!==count($widths))throw new RuntimeException('Unexpected row width');
 }
}
function propNew(DOMElement $p,string $name,array $attrs):void{$n=e($p->ownerDocument,$name);foreach($attrs as $k=>$v)$n->setAttributeNS(W,'w:'.$k,(string)$v);$p->appendChild($n);}
// TOC hierarchy, dot leaders, right-aligned page-number tab stops.
foreach($x->query('//w:instrText') as $instr)if(preg_match('/^\s*TOC\b/',$instr->textContent))$instr->nodeValue=' TOC \\o "1-3" \\h \\z \\u ';
foreach(['Heading1'=>0,'Heading2'=>1,'Heading3'=>2] as $id=>$outline){$st=$sx->query('//w:style[@w:styleId="'.$id.'"]')->item(0);$pr=child($st,'pPr');indent($pr);prop($pr,'outlineLvl',['val'=>$outline]);font(child($st,'rPr'),'Times New Roman',24);prop(child($st,'rPr'),'color',['val'=>'000000']);}
for($level=1;$level<=3;$level++){$st=$sx->query('//w:style[@w:styleId="TOC'.$level.'"]')->item(0);$pr=child($st,'pPr');indent($pr,360*($level-1));prop($pr,'spacing',['before'=>0,'after'=>80,'line'=>240,'lineRule'=>'auto']);$tabs=child($pr,'tabs');while($tabs->firstChild)$tabs->removeChild($tabs->firstChild);propNew($tabs,'tab',['val'=>'right','leader'=>'dot','pos'=>9026]);font(child($st,'rPr'),'Times New Roman',24);}
[$settings,$settingsX]=part($z,'word/settings.xml');prop($settings->documentElement,'updateFields',['val'=>1]);
// Match OOXML property order so Word doesn't repair or discard inserted formatting.
$orders=[
 'pPr'=>'pStyle keepNext keepLines pageBreakBefore framePr widowControl numPr suppressLineNumbers pBdr shd tabs suppressAutoHyphens kinsoku wordWrap overflowPunct topLinePunct autoSpaceDE autoSpaceDN bidi adjustRightInd snapToGrid spacing ind contextualSpacing mirrorIndents suppressOverlap jc textDirection textAlignment textboxTightWrap outlineLvl divId cnfStyle rPr sectPr pPrChange',
 'tblPr'=>'tblStyle tblpPr tblOverlap bidiVisual tblStyleRowBandSize tblStyleColBandSize tblW jc tblCellSpacing tblInd tblBorders shd tblLayout tblCellMar tblLook tblCaption tblDescription tblPrChange',
 'tcPr'=>'cnfStyle tcW gridSpan hMerge vMerge tcBorders shd noWrap tcMar textDirection tcFitText vAlign hideMark headers cellIns cellDel cellMerge tcPrChange',
 'trPr'=>'cnfStyle divId gridBefore gridAfter wBefore wAfter cantSplit trHeight tblHeader tblCellSpacing jc hidden ins del trPrChange',
 'sectPr'=>'headerReference footerReference footnotePr endnotePr type pgSz pgMar paperSrc pgBorders lnNumType pgNumType cols formProt vAlign noEndnote titlePg textDirection bidi rtlGutter docGrid printerSettings sectPrChange',
 'rPr'=>'rStyle rFonts b bCs i iCs caps smallCaps strike dstrike outline shadow emboss imprint noProof snapToGrid vanish webHidden color spacing w kern position sz szCs highlight u effect bdr shd fitText vertAlign rtl cs em lang eastAsianLayout specVanish oMath rPrChange',
 'lvl'=>'start numFmt lvlRestart pStyle isLgl suff lvlText lvlPicBulletId legacy lvlJc pPr rPr'
];
foreach([[$d,$x],[$s,$sx],[$n,$nx]] as [$dom,$xp])foreach($orders as $tag=>$order){$ranks=array_flip(explode(' ',$order));foreach($xp->query('//w:'.$tag) as $node){$children=iterator_to_array($node->childNodes);usort($children,fn($a,$b)=>($ranks[$a->localName]??999)<=>($ranks[$b->localName]??999));foreach($children as $ch)$node->appendChild($ch);}}
// These two document-wide settings have prescribed positions after list definitions.
foreach($nx->query('/w:numbering/w:numIdMacAtCleanup') as $cleanup)$n->documentElement->appendChild($cleanup);
$update=$settingsX->query('/w:settings/w:updateFields')->item(0);
$afterUpdate=$settingsX->query('/w:settings/w:hdrShapeDefaults | /w:settings/w:footnotePr | /w:settings/w:endnotePr | /w:settings/w:compat | /w:settings/w:docVars | /w:settings/w:rsids')->item(0);
if($afterUpdate)$settings->documentElement->insertBefore($update,$afterUpdate);
$after=array_map(fn($v)=>$v->textContent,iterator_to_array($x->query('//w:t')));
if($originalTexts!==$after)throw new RuntimeException('Original text changed');
if($caseCount!==266)throw new RuntimeException('Test cases changed');
foreach(['word/document.xml'=>$d,'word/styles.xml'=>$s,'word/numbering.xml'=>$n,'word/settings.xml'=>$settings] as $name=>$dom)$z->addFromString($name,$dom->saveXML());
$z->close();if(hash_file('sha256',$source)!==$sourceHash)throw new RuntimeException('Source was modified');
file_put_contents(__DIR__.'/formatting-validation.json',json_encode(['source'=>$source,'sourceSha256'=>$sourceHash,'output'=>$target,'tables'=>32,'cases'=>266,'sourceTextNodes'=>count($originalTexts),'allOriginalTextNodesUnchanged'=>true,'marginsInches'=>1,'bodyOrientation'=>'A4 portrait','testAppendixOrientation'=>'A4 landscape','toc'=>'Automatic levels 1-3; pending Word pagination'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo "Saved formatting-only copy: $target\nAll ".count($originalTexts)." original text nodes preserved. 32 tables; 266 test cases.\n";
