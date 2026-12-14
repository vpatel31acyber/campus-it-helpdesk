<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/verification.php';

// You only get here after registering or after a correct password with an unverified email.
$pid = (int)($_SESSION['pending_uid'] ?? 0);
if ($pid === 0) { header('Location: login.php'); exit; }

$stmt = $pdo->prepare("SELECT id, name, email, role, email_verified FROM users WHERE id = ?");
$stmt->execute([$pid]);
$u = $stmt->fetch();
if (!$u) { unset($_SESSION['pending_uid']); header('Location: login.php'); exit; }

function finish_login($pdo, $u) {
    unset($_SESSION['pending_uid'], $_SESSION['pending_demo']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['id'];
    $_SESSION['name']    = $u['name'];
    $_SESSION['role']    = $u['role'];
    log_activity($pdo, (int)$u['id'], 'Verified email and logged in');
    header('Location: dashboard.php');
    exit;
}

if ($u['email_verified']) { finish_login($pdo, $u); }

$error = '';
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'resend') {
        $wait = resend_wait($pdo, $pid);
        if ($wait > 0) {
            $error = 'Please wait ' . $wait . ' seconds before asking for another code.';
        } else {
            $demo = send_code($pdo, $pid, $u['email']);
            unset($_SESSION['pending_demo']);
            if ($demo !== null) { $_SESSION['pending_demo'] = $demo; }
            $notice = 'We sent a new code.';
        }
    } else {
        $err = check_code($pdo, $pid, trim($_POST['code'] ?? ''));
        if ($err === '') { finish_login($pdo, $u); }
        $error = $err;
    }
}

$demo_code = $_SESSION['pending_demo'] ?? null;
$parts = explode('@', $u['email'], 2);
$masked = substr($parts[0], 0, 1) . str_repeat('*', max(2, strlen($parts[0]) - 1)) . '@' . ($parts[1] ?? '');

$page_title = 'Verify your email';
include 'header.php';
?>
<div class="card narrow">
    <h1>Verify your email</h1>
    <p class="meta">
        <?= $demo_code === '' ? 'We tried to email a 6-digit code to <strong>' . e($masked) . '</strong>.' : 'We sent a 6-digit code to <strong>' . e($masked) . '</strong>.' ?>
        It expires in 10 minutes. You need this step before you can log in.
    </p>
    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($demo_code === ''): ?>
        <div class="alert alert-error">We could not send the email right now. Wait a few seconds and press "Send a new code".</div>
    <?php elseif ($demo_code): ?>
        <div class="alert alert-ok"><strong>Demo mode:</strong> email could not be sent, so your code is: <strong><?= e($demo_code) ?></strong></div>
    <?php endif; ?>
    <form method="post" action="verify_email.php" class="code-form">
        <?= csrf_field() ?>
        <input type="text" class="code-input" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" aria-label="6-digit code" required autofocus>
        <button type="submit">Verify and log in</button>
    </form>
    <form method="post" action="verify_email.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="link-btn">Send a new code</button>
    </form>
    <p class="meta"><a href="login.php">Back to log in</a></p>
</div>
<?php include 'footer.php'; ?>
