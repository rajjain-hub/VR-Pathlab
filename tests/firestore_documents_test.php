<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/firestore_documents.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
foreach([null,true,false,0,42,-9,1.25,'abc',['x',2],['role'=>'customer','active'=>true]] as $v)check(vrFsDecode(vrFsValue($v))===$v,'Round trip');
check(vrFsDocumentPath('reports','abc_123')==='/reports/abc_123','Document path');
foreach(['../bad','a/b',''] as $bad){try{vrFsDocumentPath('reports',$bad);throw new RuntimeException('Invalid path accepted');}catch(InvalidArgumentException $e){}}
echo "Firestore document unit tests passed\n";
