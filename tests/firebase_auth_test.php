<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/firebase_auth.php';
if(vrAuthUid('abc_123-Z')!=='abc_123-Z')throw new RuntimeException('UID test failed');
foreach(['','../admin','a/b',str_repeat('x',129)] as $uid){
    try{vrAuthUid($uid);throw new LogicException('Invalid UID accepted');}catch(RuntimeException $e){}
}
echo "Firebase identity validation passed\n";
