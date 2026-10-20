<?php
declare(strict_types=1);
require __DIR__.'/includes/auth.php';
$rows=page_rows('SELECT a.*,u.full_name FROM admin_audit_logs a JOIN users u ON u.id=a.admin_user_id ORDER BY a.id DESC LIMIT 200');$pageTitle='Audit logs';require __DIR__.'/includes/header.php';?><section class="panel"><div class="table-wrap"><table><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Entity</th><th>ID</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=esc($r['created_at'])?></td><td><?=esc($r['full_name'])?></td><td><?=esc($r['action'])?></td><td><?=esc($r['entity_type'])?></td><td><?=esc((string)$r['entity_id'])?></td></tr><?php endforeach;?></tbody></table></div></section><?php require __DIR__.'/includes/footer.php';
