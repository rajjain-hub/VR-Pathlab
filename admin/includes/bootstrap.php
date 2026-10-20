<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
require_once dirname(__DIR__, 2) . '/includes/db.php';
function esc(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function admin_url(string $file='index.php'): string {
    $script = str_replace('\\','/', $_SERVER['SCRIPT_NAME'] ?? '/admin/index.php');
    return rtrim(dirname($script), '/') . '/' . ltrim($file,'/');
}
function go(string $file): never { header('Location: '.admin_url($file),true,303); exit; }
function token(): string { return $_SESSION['admin_csrf'] ??= bin2hex(random_bytes(32)); }
function check_token(): void {
    if (!hash_equals(token(), (string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('Invalid form token. Reload and try again.'); }
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function flash(string $message): void { $_SESSION['admin_flash']=$message; }
function show_flash(): void { if(isset($_SESSION['admin_flash'])) { echo '<p class="notice">'.esc($_SESSION['admin_flash']).'</p>'; unset($_SESSION['admin_flash']); } }
function audit(int $id,string $action,string $entity,int $entityId=0): void {
    global $pdo;
    $s=$pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id) VALUES(?,?,?,?)');
    $s->execute([$id,$action,$entity,$entityId?:null]);
}
function page_rows(string $sql,array $params=[]): array {global $pdo;$s=$pdo->prepare($sql);$s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);}
function field(string $name): string {return trim((string)($_POST[$name] ?? ''));}
function enforce_length(string $v,int $max): bool {return mb_strlen($v)<= $max;}
