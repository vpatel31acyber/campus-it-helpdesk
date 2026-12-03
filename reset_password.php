<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$error = '';
$done = false;
$row = false;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare(
        "SELECT r.id, r.user_id, u.email FROM password_resets r JOIN users u ON u.id = r.user_id
         WHERE r.token_hash = ? AND r.status = 'issued' AND r.expires_at > NOW()"
    );
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
}

if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw  = $_POST['password'] ?? '';
    $pw2 = $_POST['password2'] ?? '';
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } elseif (password_error($pw) !== '') {
        $error = password_error($pw);
    } elseif ($pw !== $pw2) {
        $error = 'The two passwords do not match.';
    } else {
        $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($pw, PASSWORD_DEFAULT), $row['user_id']]);
        // the link works only once, and old failed logins no longer lock the account
        $pdo->prepare("UPDATE password_resets SET status = 'used', token_hash = NULL WHERE id = ?")->execute([$row['id']]);
        $pdo->prepare("DELETE FROM login_attempts WHERE email = ?")->execute([$row['email']]);
        log_activity($pdo, (int)$row['user_id'], 'Password was reset');
        $done = true;
    }
}

$page_title = 'Reset password';
include 'header.php';
?>
<div class="card narrow">
    <h1>Reset password</h1>
    <?php if ($done): ?>
        <div class="alert alert-ok">Password changed. You can log in now.</div>
        <p><a class="btn" href="login.php">Log in</a></p>
    <?php elseif (!$row): ?>
        <div class="alert alert-error">This link is invalid or has expired. Ask IT staff for a new one.</div>
        <p class="meta"><a href="forgot_password.php">Request a new reset</a></p>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="reset_password.php">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <input type="hidden" name="username" value="<?= e($row['email']) ?>" autocomplete="username">
            <label for="password">New password (8+ characters with upper, lower, number and symbol)</label>
            <div class="pw-wrap">
                <input type="password" id="password" name="password" minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}" title="At least 8 characters with a capital letter, a lowercase letter, a number and a symbol" autocomplete="new-password" required>
                <button type="button" class="pw-toggle" aria-label="Show password"></button>
            </div>
            <label for="password2">Confirm new password</label>
            <div class="pw-wrap">
                <input type="password" id="password2" name="password2" autocomplete="new-password" required>
                <button type="button" class="pw-toggle" aria-label="Show password"></button>
            </div>
            <p><button type="submit">Save new password</button></p>
        </form>
    <?php endif; ?>
</div>
<?php include 'footer.php'; ?>
