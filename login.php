<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

$loginError = '';
$loginEmail = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $loginEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals((string) $_SESSION['login_csrf'], $token)) {
        $loginError = 'Your session expired. Refresh the page and try again.';
    } elseif (!filter_var($loginEmail, FILTER_VALIDATE_EMAIL) || strlen($loginEmail) > 254 || $password === '' || strlen($password) > 1024) {
        $loginError = 'Please enter a valid email and password.';
    } else {
        require __DIR__ . '/includes/db.php';
        // REMOTE_ADDR is used directly; untrusted forwarded headers are ignored.
        $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (strlen($ipAddress) > 45) {
            $ipAddress = substr($ipAddress, 0, 45);
        }

        try {
            // Only recent failures count toward temporary restrictions.
            $emailAttempts = $pdo->prepare(
                'SELECT COUNT(*) FROM customer_login_attempts WHERE email = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)'
            );
            $emailAttempts->execute([$loginEmail]);
            $emailCount = (int) $emailAttempts->fetchColumn();

            $ipAttempts = $pdo->prepare(
                'SELECT COUNT(*) FROM customer_login_attempts WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)'
            );
            $ipAttempts->execute([$ipAddress]);
            $ipCount = (int) $ipAttempts->fetchColumn();

            if ($emailCount >= 5 || $ipCount >= 20) {
                $loginError = 'Too many login attempts. Please try again later.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, full_name, email, password_hash, role, is_active FROM users WHERE email = :email LIMIT 1'
                );
                $stmt->execute(['email' => $loginEmail]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && (int) $user['is_active'] === 1 && password_verify($password, (string) $user['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['user_name'] = (string) $user['full_name'];
                    $_SESSION['user_email'] = (string) $user['email'];
                    $_SESSION['user_role'] = (string) $user['role'];
                    unset($_SESSION['login_csrf']);

                    // Reset this email's failures after successful authentication.
                    $clear = $pdo->prepare('DELETE FROM customer_login_attempts WHERE email = ?');
                    $clear->execute([$loginEmail]);

                    header('Location: index.php', true, 303);
                    exit;
                }

                $record = $pdo->prepare(
                    'INSERT INTO customer_login_attempts (email, ip_address) VALUES (?, ?)'
                );
                $record->execute([$loginEmail, $ipAddress]);
                $loginError = 'Incorrect email or password.';
            }
        } catch (PDOException $e) {
            error_log('VR Pathlabs customer login error: ' . $e->getMessage());
            $loginError = 'Login is temporarily unavailable. Please try again.';
        }
    }
}

function loginEscape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">

<?php
$pageTitle = "Login | VR Pathlabs";
include __DIR__ . '/includes/head.php';
?>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="loginpage">

    <!-- LOGIN CARD -->
    <section class="logincard">

        <h1>Login</h1>

        <p class="loginwelcome">
            Welcome back! Log in to your account.
        </p>

        <?php if ($loginError !== ''): ?>
            <p role="alert" style="color:#a32222; margin-bottom:14px;">
                <?= loginEscape($loginError) ?>
            </p>
        <?php endif; ?>

        <!-- LOGIN FORM -->
        <form class="loginform" id="loginform" method="post" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= loginEscape($_SESSION['login_csrf']) ?>">

            <!-- EMAIL FIELD -->
            <div class="loginfield">

                <label for="loginemail">
                    Email ID
                </label>

                <input
                    type="email"
                    id="loginemail"
                    name="email"
                    placeholder="Enter your email ID"
                    autocomplete="username"
                    maxlength="254"
                    value="<?= loginEscape($loginEmail) ?>"
                    required
                >

            </div>

            <!-- PASSWORD FIELD -->
            <div class="loginfield">

                <label for="loginpassword">
                    Password
                </label>

                <div class="password-wrapper">

                    <input
                        type="password"
                        id="loginpassword"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <!-- SHOW / HIDE PASSWORD -->
                    <button
                        type="button"
                        class="toggle-password"
                        onclick="togglePassword('loginpassword')"
                        aria-label="Show password"
                        aria-pressed="false"
                    >

                        <svg
                            width="22"
                            height="22"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path
                                d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"
                            />

                            <circle
                                cx="12"
                                cy="12"
                                r="3"
                            />
                        </svg>

                    </button>

                </div>

            </div>

            <!-- PASSWORD RECOVERY -->
            <div class="login-forgot-row">
                <a href="forgot-password.php" class="login-forgot-link">
                    Forgot Password?
                </a>
            </div>

            <!-- LOGIN BUTTON -->
            <button type="submit" class="loginbutton">
                Login
            </button>

        </form>

        <!-- SIGNUP LINK -->
        <p class="loginsignup">

            Don't have an account?

            <a href="signup.php">
                Sign Up
            </a>

        </p>

    </section>

</main>

<style>
.login-forgot-row {
    display: flex;
    justify-content: flex-end;
    margin: -2px 0 18px;
}
.login-forgot-link {
    color: #145b83;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
}
.login-forgot-link:hover,
.login-forgot-link:focus-visible {
    color: #0d3f5d;
    text-decoration: underline;
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>
<script>
// The existing shared script contains a demo login submit handler.
// Stop that demo handler so the browser can submit this form to PHP.
(function () {
    const form = document.getElementById('loginform');
    if (form) {
        form.addEventListener('submit', function (event) {
            event.stopImmediatePropagation();
        }, true);
    }
})();
</script>

</body>
</html>
