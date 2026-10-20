<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

header('Cache-Control: no-store, private, max-age=0');

// Display logout confirmation page
if (!is_post()) {
    $pageTitle = 'Log out';

    require __DIR__ . '/includes/header.php';
    ?>

    <section class="panel">
        <p>End your admin session?</p>

        <form method="post" action="<?= esc(admin_url('logout.php')) ?>">
            <input type="hidden" name="csrf" value="<?= esc(token()) ?>">

            <button type="submit">Log out</button>
        </form>
    </section>

    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Verify CSRF token
check_token();

// Clear all session variables
$_SESSION = [];

// Delete session cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

// Destroy session
session_destroy();

// Redirect to admin login
go('login.php');
