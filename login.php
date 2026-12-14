<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

// already signed in? go to the right home page instead of showing the form
if (is_logged_in()) {
    header('Location: ' . (is_staff() ? 'staff.php' : 'dashboard.php'));
    exit;
}
require_once __DIR__ . '/verification.php';

$error = '';
$max_fails = 5;       // wrong passwords allowed...
$window_min = 15;     // ...within this many minutes

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $ip       = $_SERVER['REMOTE_ADDR'] ?? '';

        // How many failed attempts for this email in the last 15 minutes?
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE email = ? AND success = 0 AND created_at > (NOW() - INTERVAL $window_min MINUTE)"
        );
        $stmt->execute([$email]);
        $fails = (int)$stmt->fetchColumn();

        // also count failures from this internet address, so one machine can't try many different emails
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND success = 0 AND created_at > (NOW() - INTERVAL $window_min MINUTE)");
        $stmt->execute([$ip]);
        $ip_fails = (int)$stmt->fetchColumn();

        if ($fails >= $max_fails || $ip_fails >= 20) {
            // Locked: don't even check the password
            log_activity($pdo, null, 'Login blocked (too many attempts) for ' . $email);
            $error = 'Too many failed attempts. Try again in ' . $window_min . ' minutes.';
        } else {
            $stmt = $pdo->prepare("SELECT id, name, email, password_hash, role, email_verified FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                $pdo->prepare("INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, 1)")->execute([$email, $ip]);
                // a good login wipes the old failures so the counter starts fresh
                $pdo->prepare("DELETE FROM login_attempts WHERE email = ? AND success = 0")->execute([$email]);
                // students must prove they own the email before they get in
                if ($user['role'] === 'student' && !$user['email_verified']) {
                    start_email_check($pdo, $user['id'], $user['email']);
                    header('Location: verify_email.php');
                    exit;
                }
                session_regenerate_id(true);   // new session id after login (stops session fixation)
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = $user['role'];
                log_activity($pdo, (int)$user['id'], 'Logged in');
                header('Location: ' . (in_array($user['role'], ['staff', 'manager'], true) ? 'staff.php' : 'dashboard.php'));
                exit;
            }

            $pdo->prepare("INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, 0)")->execute([$email, $ip]);
            log_activity($pdo, $user ? (int)$user['id'] : null, 'Failed login for ' . $email);
            // Same message for wrong email or wrong password, so attackers can't tell which one exists
            $error = 'Wrong email or password.';
        }
    }
}

$page_title = 'Log in';
include 'header.php';
?>
<div class="card narrow">
    <h1>Log in</h1>
    <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-ok">Account created. You can log in now.</div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="login.php">
        <?= csrf_field() ?>
        <label for="email">Email</label>
        <input type="email" id="email" name="email" autocomplete="username" required>
        <label for="password">Password</label>
        <div class="pw-wrap">
            <input type="password" id="password" name="password" autocomplete="current-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password"></button>
        </div>
        <p><button type="submit">Log in</button></p>
    </form>
    <p class="meta"><a href="forgot_password.php">Forgot password?</a></p>
    <p class="meta">No account? <a href="register.php">Register</a></p>
</div>
<?php include 'footer.php'; ?>
