<?php
$source='C:/Users/HUAWEI/Documents/BHEAMS_CHECK INDENTIONS.docx';
$formatted=__DIR__.'/BHEAMS_CHECK INDENTIONS - FORMATTED.docx';
$folder=__DIR__.'/layout-work';if(!is_dir($folder))mkdir($folder);
$f=new ZipArchive();$f->open($formatted);
foreach(['document','styles','numbering','settings'] as $part){$target="$folder/$part.docx";copy($source,$target);$z=new ZipArchive();$z->open($target);$z->addFromString("word/$part.xml",$f->getFromName("word/$part.xml"));$z->close();echo "$target\n";}
