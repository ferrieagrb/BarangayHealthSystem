<?php
declare(strict_types=1);
$source=$argv[1];
$zip=new ZipArchive(); if($zip->open($source)!==true)throw new RuntimeException('Cannot read document');
function xmlpart(ZipArchive $zip,string $name):array {
 $d=new DOMDocument();$d->preserveWhiteSpace=true;$d->loadXML($zip->getFromName($name));
 $x=new DOMXPath($d);$x->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');return [$d,$x];
}
[$doc,$x]=xmlpart($zip,'word/document.xml');
[$styles,$sx]=xmlpart($zip,'word/styles.xml');
$styleNames=[];foreach($sx->query('//w:style') as $s){$id=$s->getAttribute('w:styleId');$styleNames[$id]=$sx->evaluate('string(w:name/@w:val)',$s);}
$report=['source'=>$source,'tables'=>[],'sections'=>[],'fields'=>[],'headings'=>[],'styles'=>[],'paragraphs'=>[]];
foreach($x->query('//w:sectPr') as $s)$report['sections'][]=$doc->saveXML($s);
foreach($x->query('//w:instrText') as $f)$report['fields'][]=$f->textContent;
$ti=0;foreach($x->query('//w:tbl') as $t){$ti++;$rows=$x->query('w:tr',$t);$headers=[];
 foreach($rows as $ri=>$row){if($ri>=3)break;$cells=[];foreach($x->query('w:tc',$row) as $cell)$cells[]=trim($cell->textContent);$headers[]=$cells;}
 $report['tables'][]=['index'=>$ti,'rows'=>$rows->length,'grid'=>array_map(fn($n)=>$n->getAttribute('w:w'),iterator_to_array($x->query('w:tblGrid/w:gridCol',$t))),'properties'=>$doc->saveXML($x->query('w:tblPr',$t)->item(0)),'headers'=>$headers,'firstRowProperties'=>$x->query('w:tr/w:trPr',$t)->length?$doc->saveXML($x->query('w:tr/w:trPr',$t)->item(0)):null];
}
$pi=0;foreach($x->query('//w:body/w:p') as $p){$pi++;$text=trim(implode('',array_map(fn($n)=>$n->textContent,iterator_to_array($x->query('.//w:t',$p)))));$style=$x->evaluate('string(w:pPr/w:pStyle/@w:val)',$p);$name=$styleNames[$style]??$style;
 $item=['i'=>$pi,'text'=>$text,'style'=>$name,'styleId'=>$style,'properties'=>$x->query('w:pPr',$p)->length?$doc->saveXML($x->query('w:pPr',$p)->item(0)):null];
 if($text!=='')$report['paragraphs'][]=$item;
 if(preg_match('/heading|title|toc/i',$name)||$x->query('w:pPr/w:outlineLvl',$p)->length)$report['headings'][]=$item;
}
foreach($sx->query('//w:style') as $s){$id=$s->getAttribute('w:styleId');if(preg_match('/normal|heading|title|toc|caption|list|footer/i',($styleNames[$id]??'')))$report['styles'][$id]=$styles->saveXML($s);}
$report['paragraphCount']=$pi;
$report['numbering']=$zip->getFromName('word/numbering.xml');
$out=__DIR__.'/layout-audit.json';file_put_contents($out,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
echo json_encode(['audit'=>$out,'tables'=>count($report['tables']),'sections'=>count($report['sections']),'paragraphs'=>$pi,'fields'=>count($report['fields']),'headings'=>count($report['headings'])],JSON_PRETTY_PRINT),PHP_EOL;
