<?php
require_once __DIR__ . '/includes/password_otp_common.php';
header('Cache-Control: no-store, private');
// A fresh visit from Login must begin at the email step, not a stale reset stage.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    unset($_SESSION['otp_stage'], $_SESSION['otp_email'], $_SESSION['otp_verified_token']);
}
$error = ''; $notice = ''; $stage = (string)($_SESSION['otp_stage'] ?? 'email');
if (!in_array($stage, ['email','verify','reset','done'], true)) $stage = 'email';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals(otpCsrf(), $token)) {
        $error = 'Session expired. Refresh the page and try again.';
    } else {
        try {
            require __DIR__ . '/includes/db.php';
            if ($action === 'start' && $stage === 'email') {
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                    $error = 'Enter a valid email address.';
                } elseif (isset($_SESSION['otp_last_send']) && time() - (int)$_SESSION['otp_last_send'] < 60) {
                    $error = 'Please wait 60 seconds before requesting another OTP.';
                } else {
                    $_SESSION['otp_last_send'] = time();
                    unset($_SESSION['otp_verified_token']);
                    $_SESSION['otp_email'] = $email;
                    $_SESSION['otp_stage'] = $stage = 'verify';
                    $stmt = $pdo->prepare('SELECT id, full_name, email FROM users WHERE email = :email AND role = \'customer\' AND is_active = 1 LIMIT 1');
                    $stmt->execute(['email' => $email]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($user) {
                        $uid = (int)$user['id'];
                        $throttle = $pdo->prepare('SELECT COUNT(*) FROM password_reset_otps WHERE user_id = :uid AND created_at > UTC_TIMESTAMP() - INTERVAL 60 SECOND');
                        $throttle->execute(['uid'=>$uid]);
                        if (!(int)$throttle->fetchColumn()) {
                            $code = (string)random_int(100000,999999);
                            $hash = password_hash($code, PASSWORD_DEFAULT);
                            $pdo->beginTransaction();
                            $pdo->prepare('UPDATE password_reset_otps SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL')->execute([$uid]);
                            $pdo->prepare('INSERT INTO password_reset_otps (user_id, otp_hash, expires_at, created_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL 5 MINUTE, UTC_TIMESTAMP())')->execute([$uid,$hash]);
                            $id = (int)$pdo->lastInsertId();
                            $pdo->commit();
                            try { otpSend((string)$user['email'], (string)$user['full_name'], $code); }
                            catch (Throwable $mailErr) {
                                error_log('VR OTP Gmail: '.$mailErr->getMessage());
                                $pdo->prepare('UPDATE password_reset_otps SET used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);
                            }
                        }
                    }
                    $notice = 'If this email has an active account, an OTP has been sent. Check inbox and spam.';
                }
            } elseif ($action === 'verify' && $stage === 'verify') {
                $code = trim((string)($_POST['otp'] ?? ''));
                if (!preg_match('/^[0-9]{6}$/D', $code)) {
                    $error = 'Enter the 6-digit OTP.';
                } else {
                    $stmt = $pdo->prepare('SELECT o.id, o.otp_hash, o.attempts FROM password_reset_otps o JOIN users u ON u.id = o.user_id WHERE u.email = :email AND u.is_active = 1 AND u.role = \'customer\' AND o.used_at IS NULL AND o.verified_at IS NULL AND o.expires_at > UTC_TIMESTAMP() ORDER BY o.id DESC LIMIT 1');
                    $stmt->execute(['email'=>(string)($_SESSION['otp_email'] ?? '')]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (!$row || (int)$row['attempts'] >= 5) {
                        $error = 'Invalid or expired OTP. Request a new code.';
                    } else {
                        $pdo->prepare('UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id = ? AND attempts < 5')->execute([(int)$row['id']]);
                        if (password_verify($code, (string)$row['otp_hash'])) {
                            $proof = bin2hex(random_bytes(32));
                            $updated = $pdo->prepare('UPDATE password_reset_otps SET verified_at = UTC_TIMESTAMP(), verified_token_hash = ? WHERE id = ? AND attempts <= 5 AND verified_at IS NULL AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()');
                            $updated->execute([hash('sha256',$proof),(int)$row['id']]);
                            if ($updated->rowCount() === 1) {
                                session_regenerate_id(true);
                                $_SESSION['otp_verified_token'] = $proof;
                                $_SESSION['otp_stage'] = $stage = 'reset';
                                $notice = 'Email verified. Choose a new password.';
                            } else $error = 'OTP expired. Request a new code.';
                        } else $error = 'Invalid or expired OTP. Please try again.';
                    }
                }
            } elseif ($action === 'reset' && $stage === 'reset') {
                $password = (string)($_POST['password'] ?? '');
                $confirm = (string)($_POST['confirm_password'] ?? '');
                if (strlen($password) < 8 || strlen($password) > 128) $error = 'Password must be 8-128 characters.';
                elseif ($password !== $confirm) $error = 'Passwords do not match.';
                else {
                    $proof = (string)($_SESSION['otp_verified_token'] ?? '');
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare('SELECT o.id, o.user_id FROM password_reset_otps o JOIN users u ON u.id = o.user_id WHERE o.verified_token_hash = ? AND u.email = ? AND u.is_active = 1 AND u.role = \'customer\' AND o.verified_at IS NOT NULL AND o.used_at IS NULL AND o.expires_at > UTC_TIMESTAMP() LIMIT 1 FOR UPDATE');
                    $stmt->execute([hash('sha256',$proof),(string)($_SESSION['otp_email'] ?? '')]);
                    $row = $proof !== '' ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
                    if (!$row) {
                        $pdo->rollBack();
                        unset($_SESSION['otp_stage'], $_SESSION['otp_email'], $_SESSION['otp_verified_token']);
                        $_SESSION['otp_stage'] = $stage = 'email';
                        $error = 'Verification expired. Please request a new OTP.';
                    }
                    else {
                        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT),(int)$row['user_id']]);
                        $pdo->prepare('UPDATE password_reset_otps SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL')->execute([(int)$row['user_id']]);
                        $pdo->commit();
                        unset($_SESSION['otp_verified_token'],$_SESSION['otp_email']);
                        $_SESSION['otp_stage'] = $stage = 'done';
                        session_regenerate_id(true);
                        $notice = 'Password changed successfully. You can log in now.';
                    }
                }
            } elseif ($action === 'resend' && $stage === 'verify') {
                $email = (string) ($_SESSION['otp_email'] ?? '');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    unset($_SESSION['otp_stage'], $_SESSION['otp_email'], $_SESSION['otp_verified_token']);
                    $_SESSION['otp_stage'] = $stage = 'email';
                    $error = 'Session expired. Enter your email again.';
                } elseif (isset($_SESSION['otp_last_send']) && time() - (int) $_SESSION['otp_last_send'] < 60) {
                    $wait = 60 - (time() - (int) $_SESSION['otp_last_send']);
                    $error = 'Please wait ' . $wait . ' seconds before resending OTP.';
                } else {
                    // Rate limit by account too, not only by the browser session.
                    $stmt = $pdo->prepare('SELECT id, full_name, email FROM users WHERE email = ? AND role = \'customer\' AND is_active = 1 LIMIT 1');
                    $stmt->execute([$email]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($user) {
                        $uid = (int) $user['id'];
                        $throttle = $pdo->prepare('SELECT COUNT(*) FROM password_reset_otps WHERE user_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 60 SECOND');
                        $throttle->execute([$uid]);
                        if ((int) $throttle->fetchColumn() > 0) {
                            $error = 'Please wait 60 seconds before resending OTP.';
                        } else {
                            $code = (string) random_int(100000, 999999);
                            $hash = password_hash($code, PASSWORD_DEFAULT);
                            $pdo->beginTransaction();
                            $pdo->prepare('UPDATE password_reset_otps SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL')->execute([$uid]);
                            $pdo->prepare('INSERT INTO password_reset_otps (user_id, otp_hash, expires_at, created_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL 5 MINUTE, UTC_TIMESTAMP())')->execute([$uid, $hash]);
                            $id = (int) $pdo->lastInsertId();
                            $pdo->commit();
                            $_SESSION['otp_last_send'] = time();
                            try {
                                otpSend((string) $user['email'], (string) $user['full_name'], $code);
                            } catch (Throwable $mailErr) {
                                error_log('VR OTP Gmail: ' . $mailErr->getMessage());
                                $pdo->prepare('UPDATE password_reset_otps SET used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);
                                $error = 'Could not send OTP right now. Please try again later.';
                            }
                        }
                    } else {
                        $_SESSION['otp_last_send'] = time();
                    }
                }
            } else $error = 'Invalid step. Start again.';
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            error_log('VR password OTP error: '.$e->getMessage());
            $error = 'Unable to complete request right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html><html lang="en">
<?php $pageTitle = 'Forgot Password | VR Pathlabs'; include __DIR__ . '/includes/head.php'; ?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main class="vr-reset-page"><section class="vr-reset-card">
<div class="vr-reset-icon" aria-hidden="true">&#128274;</div>
<h1><?= ['email'=>'Forgot Password?','verify'=>'Verify Your Email','reset'=>'Set New Password','done'=>'Password Updated'][$stage] ?></h1>
<?php if ($stage === 'email'): ?><p>Enter your registered email address to receive a 6-digit verification code.</p>
<?php elseif ($stage === 'verify'): ?><p>Enter the 6-digit OTP sent to your email. It expires in 5 minutes.</p>
<?php elseif ($stage === 'reset'): ?><p>Your email is verified. Enter a new password.</p>
<?php else: ?><p>You can now sign in with your new password.</p><?php endif; ?>
<?php if ($error !== ''): ?><p class="vr-reset-error" role="alert"><?= otpEsc($error) ?></p><?php endif; ?>
<?php if ($stage === 'email'): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= otpEsc(otpCsrf()) ?>"><input type="hidden" name="action" value="start"><label for="email">Email address</label><input id="email" type="email" name="email" maxlength="254" autocomplete="email" required placeholder="Enter registered email"><button type="submit">Send OTP</button></form>
<?php elseif ($stage === 'verify'): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= otpEsc(otpCsrf()) ?>"><input type="hidden" name="action" value="verify"><label for="otp">6-digit OTP</label><input id="otp" type="text" name="otp" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" required placeholder="Enter OTP"><button type="submit">Verify OTP</button></form>
<form method="post" class="vr-otp-secondary"><input type="hidden" name="csrf_token" value="<?= otpEsc(otpCsrf()) ?>"><input type="hidden" name="action" value="resend"><button type="submit">Resend OTP</button></form>
<?php elseif ($stage === 'reset'): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= otpEsc(otpCsrf()) ?>"><input type="hidden" name="action" value="reset"><label for="password">New password (8+ characters)</label><input id="password" type="password" name="password" minlength="8" maxlength="128" autocomplete="new-password" required><label for="confirm">Confirm password</label><input id="confirm" type="password" name="confirm_password" minlength="8" maxlength="128" autocomplete="new-password" required><button type="submit">Update Password</button></form>
<?php else: ?><a class="vr-reset-button" href="login.php">Go to Login</a><?php endif; ?>
<a class="vr-reset-back" href="login.php">&larr; Back to Login</a>
</section></main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>
</body></html>
