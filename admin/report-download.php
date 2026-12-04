<?php
declare(strict_types=1);
require __DIR__.'/includes/auth.php';
require dirname(__DIR__).'/includes/report_access.php';
reportHeaders();
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)?:0;
$s=$pdo->prepare('SELECT id,storage_key,sha256_hash FROM lab_reports WHERE id=?');
$s->execute([$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
if(!$r){http_response_code(404);exit('Not found');}
$preview=($_GET['preview']??'')==='1';
audit((int)$admin['id'],$preview?'report_previewed':'report_downloaded','report',$id);
session_write_close();
sendPrivateReport($r,$preview);
