<?php
declare(strict_types=1);
require __DIR__.'/includes/auth.php';
require_once dirname(__DIR__).'/includes/drive_reports.php';
$error='';
if(is_post()) {
 check_token();$bookingId=(int)($_POST['booking_id']??0);$file=$_FILES['report']??null;
 $s=$pdo->prepare('SELECT id FROM bookings WHERE id=?');$s->execute([$bookingId]);
 if(!$s->fetchColumn())$error='Booking not found.';
 elseif(!$file||$file['error']!==UPLOAD_ERR_OK||$file['size']>VR_REPORT_MAX||$file['size']<1)$error='Upload a PDF of 4 MB or less.';
 else {
  $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
  $handle=fopen($file['tmp_name'],'rb');$signature=$handle?fread($handle,5):'';if($handle)fclose($handle);
  if($mime!=='application/pdf'||$signature!=='%PDF-')$error='Only valid PDF files are accepted.';
  else {
   if(vrDriveEnabled()){
    try {
     $key=bin2hex(random_bytes(24)).'.pdf';
     $pdf=file_get_contents($file['tmp_name']);
     if($pdf===false)throw new RuntimeException('Unable to read upload');
     vrDriveUpload($key,$pdf);
     $name=mb_substr(basename(str_replace('\\','/',(string)$file['name'])),0,255);
     $s=$pdo->prepare('INSERT INTO lab_reports(booking_id,uploaded_by,original_filename,storage_key,mime_type,file_size_bytes,sha256_hash) VALUES(?,?,?,?,?,?,?)');
     $s->execute([$bookingId,$admin['id'],$name,$key,$mime,strlen($pdf),hash('sha256',$pdf)]);
     $id=(int)$pdo->lastInsertId();
     try{audit((int)$admin['id'],'report_uploaded','report',$id);}catch(Throwable $e){error_log('Report upload audit failed');}
     flash('Report uploaded.');go('reports.php');
    }catch(Throwable $e){error_log('Drive report upload failed');$error='Report upload unavailable. Contact administrator.';}
   } else {
   // Set REPORT_STORAGE_DIR to a persistent directory OUTSIDE the public web root.
   $dir=getenv('REPORT_STORAGE_DIR')?:'';
   $root=realpath(dirname(__DIR__,2));$realDir=$dir!==''?realpath($dir):false;
   if(!$realDir||!is_dir($realDir)||!is_writable($realDir)||($root && ($realDir===$root||str_starts_with($realDir,$root.DIRECTORY_SEPARATOR)))) $error='Configure a writable private REPORT_STORAGE_DIR outside the website directory.';
   else {
    $key=bin2hex(random_bytes(24)).'.pdf';$dest=$realDir.DIRECTORY_SEPARATOR.$key;
    if(!move_uploaded_file($file['tmp_name'],$dest))$error='Upload failed.';
    else {
     chmod($dest,0600);
     try {
      $s=$pdo->prepare('INSERT INTO lab_reports(booking_id,uploaded_by,original_filename,storage_key,mime_type,file_size_bytes,sha256_hash) VALUES(?,?,?,?,?,?,?)');
      $name=basename(str_replace('\\','/',(string)$file['name']));$name=mb_substr($name,0,255);
      $s->execute([$bookingId,$admin['id'],$name,$key,$mime,filesize($dest),hash_file('sha256',$dest)]);
      audit((int)$admin['id'],'report_uploaded','report',(int)$pdo->lastInsertId());flash('Report uploaded.');go('reports.php');
     }catch(Throwable $e){@unlink($dest);error_log($e->getMessage());$error='Could not save report.';}
    }
   }
   }
  }
 }
}
$pageTitle='Upload report';require __DIR__.'/includes/header.php';?><section class="panel"><?php if($error):?><p class="error"><?=esc($error)?></p><?php endif;?><form method="post" enctype="multipart/form-data" class="form-grid"><input type="hidden" name="csrf" value="<?=esc(token())?>"><label>Booking ID<input name="booking_id" type="number" min="1" required></label><label>PDF report (max 4 MB)<input name="report" type="file" accept="application/pdf,.pdf" required></label><button>Upload securely</button></form><p class="muted">Reports use configured private Google Drive storage or the legacy private local directory. No public links are created.</p></section><?php require __DIR__.'/includes/footer.php';
