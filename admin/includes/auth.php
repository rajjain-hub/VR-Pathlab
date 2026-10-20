<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
header('Cache-Control: no-store, private, max-age=0');
if (empty($_SESSION['user_id']) || !ctype_digit((string)$_SESSION['user_id'])) go('login.php');
$s=$pdo->prepare("SELECT id,full_name,email FROM users WHERE id=? AND role='admin' AND is_active=1 LIMIT 1");
$s->execute([(int)$_SESSION['user_id']]);
$admin=$s->fetch(PDO::FETCH_ASSOC);
if (!$admin) { http_response_code(403); exit('Administrator access required.'); }
