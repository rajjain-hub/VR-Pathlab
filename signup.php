<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['signup_csrf'])) {
    $_SESSION['signup_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = false;
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirmpassword'] ?? '');
    $csrf = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['signup_csrf'], $csrf)) {
        $errors[] = 'Your session expired. Refresh the page and try again.';
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $errors[] = 'Enter a name between 2 and 120 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password needs 8 characters, one uppercase letter, one number and one special character.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    // Rate-limit registration submissions across browser sessions.
    // Store only a keyed hash of the client IP, not its raw address.
    if (!$errors) {
        require __DIR__ . '/includes/db.php';
        try {
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $ipHash = hash('sha256', $ip);
            $limit = $pdo->prepare('SELECT COUNT(*) FROM signup_attempts WHERE ip_hash = ? AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)');
            $limit->execute([$ipHash]);
            if ((int) $limit->fetchColumn() >= 10) {
                $errors[] = 'Too many registration attempts. Please try again in 15 minutes.';
            } else {
                $limit = $pdo->prepare('SELECT COUNT(*) FROM signup_attempts WHERE ip_hash = ? AND attempted_at >= (NOW() - INTERVAL 1 DAY)');
                $limit->execute([$ipHash]);
                if ((int) $limit->fetchColumn() >= 30) {
                    $errors[] = 'Registration limit reached. Please try again tomorrow.';
                } else {
                    $record = $pdo->prepare('INSERT INTO signup_attempts (ip_hash) VALUES (?)');
                    $record->execute([$ipHash]);
                }
            }
        } catch (PDOException $e) {
            error_log('VR Pathlabs signup rate limit error: ' . $e->getMessage());
            $errors[] = 'Registration is temporarily unavailable. Please try again later.';
        }
    }

    if (!$errors) {
        // Database connection was opened for the rate-limit check above.
        try {
            $stmt = $pdo->prepare('INSERT INTO users (full_name, email, password_hash) VALUES (:name, :email, :hash)');
            $stmt->execute([
                'name' => $name,
                'email' => strtolower($email),
                'hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $success = true;
            $_SESSION['signup_csrf'] = bin2hex(random_bytes(32));
            $name = $email = '';
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'This email is already registered. Please log in.';
            } else {
                error_log('VR Pathlabs registration error: ' . $e->getMessage());
                $errors[] = 'Registration is unavailable right now. Please try again.';
            }
        }
    }
}

function signupEscape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<?php
$pageTitle = 'Sign Up | VR Pathlabs';
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main class="loginpage">
    <section class="logincard">
        <h1>Create Account</h1>
        <p class="loginwelcome">Sign up to create your VR Pathlabs account.</p>

        <?php if ($success): ?>
            <p role="status">Your account has been created successfully. <a href="login.php">Go to login</a>.</p>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div role="alert">
                <?php foreach ($errors as $error): ?>
                    <p><?= signupEscape($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form class="loginform" id="signupform" method="post" action="signup.php">
            <input type="hidden" name="csrf_token" value="<?= signupEscape($_SESSION['signup_csrf']) ?>">
            <div class="loginfield">
                <label for="signupname">Full Name</label>
                <input type="text" id="signupname" name="name" placeholder="Enter your full name" autocomplete="name" maxlength="120" value="<?= signupEscape($name) ?>" required>
            </div>
            <div class="loginfield">
                <label for="signupemail">Email ID</label>
                <input type="email" id="signupemail" name="email" placeholder="Enter your email ID" autocomplete="email" maxlength="254" value="<?= signupEscape($email) ?>" required>
            </div>
            <div class="loginfield">
                <label for="signuppassword">Password</label>
                <div class="password-wrapper">
                    <input type="password" id="signuppassword" name="password" placeholder="Create a password" minlength="8" pattern="(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}" title="Password must contain at least 8 characters, one capital letter, one number, and one special character" autocomplete="new-password" required>
                    <button type="button" class="toggle-password" onclick="togglePassword('signuppassword')" aria-label="Show or hide password">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>
            <div class="loginfield">
                <label for="confirmpassword">Confirm Password</label>
                <div class="password-wrapper">
                    <input type="password" id="confirmpassword" name="confirmpassword" placeholder="Confirm your password" minlength="8" autocomplete="new-password" required>
                    <button type="button" class="toggle-password" onclick="togglePassword('confirmpassword')" aria-label="Show or hide password">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>
            <button type="submit" class="loginbutton">Sign Up</button>
        </form>
        <p class="loginsignup">Already have an account? <a href="login.php">Login</a></p>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>
<script>
// Existing shared script handles demo signups. Prevent that demo handler
// from blocking this form's real POST while retaining password visibility.
document.getElementById('signupform').addEventListener('submit', function (event) {
    const password = document.getElementById('signuppassword');
    const confirm = document.getElementById('confirmpassword');
    if (password.value !== confirm.value) {
        event.preventDefault();
        confirm.setCustomValidity('Passwords do not match');
        confirm.reportValidity();
    } else {
        confirm.setCustomValidity('');
    }
    event.stopImmediatePropagation();
}, true);
document.getElementById('confirmpassword').addEventListener('input', function () {
    this.setCustomValidity('');
});
</script>
</body>
</html>
