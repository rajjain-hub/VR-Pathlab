<?php
declare(strict_types=1);
require __DIR__.'/includes/auth.php';
$error='';
if(is_post()) {check_token();$old=(string)($_POST['current_password']??'');$new=(string)($_POST['new_password']??'');$confirm=(string)($_POST['confirm_password']??'');$s=$pdo->prepare('SELECT password_hash FROM users WHERE id=?');$s->execute([$admin['id']]);$hash=$s->fetchColumn();
 if(!password_verify($old,(string)$hash))$error='Current password incorrect.';
 elseif(strlen($new)<12||strlen($new)>128||$new!==$confirm)$error='New password must be 12–128 characters and match confirmation.';
 else{$pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$admin['id']]);audit((int)$admin['id'],'password_changed','admin',(int)$admin['id']);session_regenerate_id(true);flash('Password changed.');go('settings.php');}
}
$pageTitle='Settings';require __DIR__.'/includes/header.php';?><section class="panel"><h2>Admin account</h2><p><?=esc($admin['full_name'])?> — <?=esc($admin['email'])?></p><h2>Change password</h2><?php if($error):?><p class="error"><?=esc($error)?></p><?php endif;?><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=esc(token())?>"><label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label><label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="12" required></label><label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" minlength="12" required></label><button>Update password</button></form></section><?php require __DIR__.'/includes/footer.php';
