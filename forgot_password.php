<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

$done = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user_id = $stmt->fetchColumn();

        if ($user_id) {
            // only one open request per user, so nobody can flood the staff list
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND status <> 'used' AND created_at > (NOW() - INTERVAL 1 DAY)");
            $stmt->execute([$user_id]);
            if ((int)$stmt->fetchColumn() === 0) {
                $pdo->prepare("INSERT INTO password_resets (user_id, status) VALUES (?, 'requested')")->execute([$user_id]);
                log_activity($pdo, (int)$user_id, 'Requested a password reset');
            }
        }
        // Same answer whether or not the email exists, so nobody can test which emails are registered
        $done = true;
    }
}

$page_title = 'Forgot password';
include 'header.php';
?>
<div class="card narrow">
    <h1>Forgot password</h1>
    <?php if ($done): ?>
        <div class="alert alert-ok">If that email has an account, a reset request was sent to the IT staff. They will email you a one-time reset link.</div>
        <p class="meta"><a href="login.php">Back to log in</a></p>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <p class="meta">Enter your account email. IT staff will verify you and email you a reset link.</p>
        <form method="post" action="forgot_password.php">
            <?= csrf_field() ?>
            <label for="email">Email</label>
            <input type="email" id="email" name="email" autocomplete="username" required>
            <p><button type="submit">Request reset</button></p>
        </form>
        <p class="meta"><a href="login.php">Back to log in</a></p>
    <?php endif; ?>
</div>
<?php include 'footer.php'; ?>
