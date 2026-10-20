<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
header('Cache-Control: no-store, private, max-age=0');

$error = '';

if (is_post()) {
    check_token();
    $email = strtolower(field('email'));
    $password = (string) ($_POST['password'] ?? '');
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $ip = substr($ip, 0, 45);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || $password === '' || strlen($password) > 1024) {
        $error = 'Invalid credentials.';
    } else {
        try {
            // Enforce limits across sessions: 5 failures per email or 20 per IP in 15 minutes.
            $limits = $pdo->prepare(
                'SELECT '
                . '(SELECT COUNT(*) FROM admin_login_attempts WHERE email = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE) AS email_failures, '
                . '(SELECT COUNT(*) FROM admin_login_attempts WHERE ip_address = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE) AS ip_failures'
            );
            $limits->execute([$email, $ip]);
            $counts = $limits->fetch(PDO::FETCH_ASSOC);

            if ((int) $counts['email_failures'] >= 5 || (int) $counts['ip_failures'] >= 20) {
                $error = 'Too many login attempts. Please try again later.';
            } else {
                $stmt = $pdo->prepare(
                    "SELECT id, full_name, password_hash FROM users WHERE email = ? AND role = 'admin' AND is_active = 1 LIMIT 1"
                );
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($password, (string) $user['password_hash'])) {
                    // Clear failed attempts for this email after a verified login.
                    $clear = $pdo->prepare('DELETE FROM admin_login_attempts WHERE email = ?');
                    $clear->execute([$email]);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['user_name'] = (string) $user['full_name'];
                    $_SESSION['user_email'] = $email;
                    $_SESSION['user_role'] = 'admin';
                    go('index.php');
                }

                $record = $pdo->prepare(
                    'INSERT INTO admin_login_attempts (email, ip_address) VALUES (?, ?)'
                );
                $record->execute([$email, $ip]);
                $error = 'Invalid credentials.';
            }
        } catch (PDOException $e) {
            error_log('VR Pathlabs admin login error: ' . $e->getMessage());
            $error = 'Login is temporarily unavailable. Please try again later.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Admin Login | VR Pathlabs</title>
    <link rel="stylesheet" href="<?= esc(admin_url('../css/admin.css')) ?>">
</head>
<body class="login-body">
    <form class="login-card" method="post">
        <div class="brand">✚ VR <span>Pathlabs</span></div>
        <h1>Admin sign in</h1>
        <p>Authorized personnel only</p>
        <?php if ($error): ?>
            <p class="error"><?= esc($error) ?></p>
        <?php endif; ?>
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <label>Email<input name="email" type="email" autocomplete="username" maxlength="254" required></label>
        <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
        <button type="submit">Sign in</button>
        <a href="<?= esc(admin_url('../index.php')) ?>">Back to website</a>
    </form>
</body>
</html>
