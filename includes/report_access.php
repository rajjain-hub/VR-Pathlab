<?php
declare(strict_types=1);
require_once __DIR__.'/drive_reports.php';
function customerReportScope(): string {
 return "b.user_id = ? AND u.is_active = 1 AND u.role <> 'admin' AND r.created_at <= CURRENT_TIMESTAMP AND DATE_ADD(r.created_at, INTERVAL 6 MONTH) > CURRENT_TIMESTAMP";
}
function reportHeaders(): void {
 header('Cache-Control: private, no-store, max-age=0');
 header('X-Content-Type-Options: nosniff');
 header('Referrer-Policy: no-referrer');
}
function sendPrivateReport(array $report, bool $preview = false): never {
 if (vrDriveEnabled()) {
  try { $pdf=vrDriveRead((string)$report['storage_key']); }
  catch(Throwable $e){error_log('Private Drive report unavailable');http_response_code(503);exit('Report unavailable');}
  if(!isset($report['sha256_hash'])||!hash_equals((string)$report['sha256_hash'],hash('sha256',$pdf))){http_response_code(503);exit('Report integrity check failed');}
  reportHeaders();
  header('Content-Type: application/pdf');
  header('Content-Security-Policy: sandbox');
  header('Content-Disposition: '.($preview ? 'inline' : 'attachment').'; filename="report-'.(int)$report['id'].'.pdf"');
  header('Content-Length: '.strlen($pdf));
  echo $pdf;exit;
 }
 $dir = realpath(getenv('REPORT_STORAGE_DIR') ?: '/nonexistent');
 $root = realpath(dirname(__DIR__));
 $key = (string)$report['storage_key'];
 if (!$dir || !$root || $dir === $root || str_starts_with($dir, $root.DIRECTORY_SEPARATOR) || !preg_match('/^[a-f0-9]{48}\\.pdf$/D', $key)) {
  http_response_code(503); exit('Report storage unavailable');
 }
 $file = realpath($dir.DIRECTORY_SEPARATOR.$key);
 if (!$file || dirname($file) !== $dir || !is_file($file) || !is_readable($file)) {
  http_response_code(404); exit('Report not found');
 }
 reportHeaders();
 header('Content-Type: application/pdf');
 header('Content-Security-Policy: sandbox');
 header('Content-Disposition: '.($preview ? 'inline' : 'attachment').'; filename="report-'.(int)$report['id'].'.pdf"');
 header('Content-Length: '.filesize($file));
 readfile($file); exit;
}
