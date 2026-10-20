<?php
declare(strict_types=1);
require __DIR__.'/includes/auth.php';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)?:0;
$s=$pdo->prepare('SELECT id,storage_key,original_filename,mime_type FROM lab_reports WHERE id=?');$s->execute([$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
if(!$r){http_response_code(404);exit('Not found');}
$dir=getenv('REPORT_STORAGE_DIR')?:'';$root=realpath(dirname(__DIR__,2));$realDir=$dir!==''?realpath($dir):false;
if(!$realDir||($root&&($realDir===$root||str_starts_with($realDir,$root.DIRECTORY_SEPARATOR)))||!preg_match('/^[a-f0-9]{48}\.pdf$/D',$r['storage_key'])){http_response_code(500);exit('Storage unavailable');}
$file=$realDir.DIRECTORY_SEPARATOR.$r['storage_key'];if(!is_file($file)){http_response_code(404);exit('File missing');}
audit((int)$admin['id'],'report_downloaded','report',$id);
header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="report-'.$id.'.pdf"');header('Content-Length: '.filesize($file));header('Cache-Control: no-store');readfile($file);
