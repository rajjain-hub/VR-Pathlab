<?php
/**
 * VR Pathlabs — customer logout.
 * Save as /vr-pathlabs-prototype/logout.php.
 */
require_once __DIR__.'/includes/session.php';
vrStartSession();

// Clear all session variables, including the logged-in customer.
$_SESSION = [];

// Remove the session cookie from the browser, if cookies are enabled.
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

session_destroy();
header('Location: index.php', true, 303);
exit;
