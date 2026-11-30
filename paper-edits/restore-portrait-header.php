<?php
declare(strict_types=1);
// HeaderFooter.Shapes in Word exposes shared header drawings. Keep the portrait
// template exact, and retain the separate landscape header already laid out.
$source=new ZipArchive();$source->open('C:/Users/HUAWEI/Documents/BHEAMS_CHECK INDENTIONS.docx');
$output=new ZipArchive();$output->open(__DIR__.'/BHEAMS_CHECK INDENTIONS - FINAL.docx');
foreach(['word/header2.xml','word/_rels/header2.xml.rels'] as $name){$bytes=$source->getFromName($name);if($bytes===false)throw new RuntimeException('Missing original portrait header');$output->addFromString($name,$bytes);}
$output->close();$source->close();echo "Preserved the original portrait header and independent landscape header.\n";
