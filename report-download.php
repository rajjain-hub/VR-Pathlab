<?php
declare(strict_types=1);
require __DIR__.'/includes/report_access.php';
reportHeaders();
require_once __DIR__.'/includes/session.php';
vrStartSession();
$user = (int)($_SESSION['user_id'] ?? 0);
$id = filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: 0;
if ($user < 1 || $id < 1) { http_response_code(404); exit('Report not found'); }
try {
 require __DIR__.'/includes/db.php';
 $stmt=$pdo->prepare('SELECT r.id,r.storage_key,r.sha256_hash FROM lab_reports r JOIN bookings b ON b.id=r.booking_id JOIN users u ON u.id=b.user_id WHERE r.id=? AND '.customerReportScope());
 $stmt->execute([$id,$user]);
 $report=$stmt->fetch(PDO::FETCH_ASSOC);
 if (!$report) { http_response_code(404); exit('Report not found'); }
 session_write_close();
 sendPrivateReport($report);
} catch (Throwable $e) {
 error_log('Customer report download failed');
 http_response_code(503); exit('Report unavailable');
}
