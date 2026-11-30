<?php
declare(strict_types=1);
$input=__DIR__.'/layout-work/live-formatted.xml';
$output=__DIR__.'/BHEAMS_CHECK INDENTIONS - FINAL.docx';
if(file_exists($output))throw new RuntimeException('Final copy already exists');
$d=new DOMDocument();$d->load($input,LIBXML_PARSEHUGE);$x=new DOMXPath($d);$x->registerNamespace('pkg','http://schemas.microsoft.com/office/2006/xmlPackage');
$z=new ZipArchive();if($z->open($output,ZipArchive::CREATE)!==true)throw new RuntimeException('Cannot package output');
$types=new DOMDocument('1.0','UTF-8');$root=$types->createElementNS('http://schemas.openxmlformats.org/package/2006/content-types','Types');$types->appendChild($root);
foreach($x->query('/pkg:package/pkg:part') as $part){$name=$part->getAttributeNS('http://schemas.microsoft.com/office/2006/xmlPackage','name');$contentType=$part->getAttributeNS('http://schemas.microsoft.com/office/2006/xmlPackage','contentType');$node=$types->createElementNS($root->namespaceURI,'Override');$node->setAttribute('PartName',$name);$node->setAttribute('ContentType',$contentType);$root->appendChild($node);$xml=$x->query('pkg:xmlData/*',$part)->item(0);
 if($xml){$pd=new DOMDocument('1.0','UTF-8');$pd->appendChild($pd->importNode($xml,true));$bytes=$pd->saveXML();}
 else {$bytes=base64_decode($x->evaluate('string(pkg:binaryData)',$part),true);if($bytes===false)throw new RuntimeException('Invalid binary part');}
 $z->addFromString(ltrim($name,'/'),$bytes);
}
$z->addFromString('[Content_Types].xml',$types->saveXML());$z->close();echo "Packaged live Word document: $output\n";
