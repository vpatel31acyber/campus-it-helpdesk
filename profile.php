<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/verification.php';

$uid = (int)$_SESSION['user_id'];
$error = '';
$notice = $_SESSION['pf_notice'] ?? '';
$demo_code = $_SESSION['pf_demo'] ?? null;     // set only when the email could not be delivered (demo mode)
unset($_SESSION['pf_notice'], $_SESSION['pf_demo']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($action === 'name') {
        $first = trim($_POST['first_name'] ?? '');
        $last  = trim($_POST['last_name'] ?? '');
        if ($first === '' || $last === '' || strlen($first) > 50 || strlen($last) > 50) {
            $error = 'Enter your first and last name (50 characters max each).';
        } else {
            $name = $first . ' ' . $last;
            $pdo->prepare("UPDATE users SET name = ? WHERE id = ?")->execute([$name, $uid]);
            $_SESSION['name'] = $name;
            log_activity($pdo, $uid, 'Updated profile name');
            $_SESSION['pf_notice'] = 'Name updated.';
            header('Location: profile.php');
            exit;
        }
    } elseif ($action === 'password') {
        $cur  = $_POST['current_password'] ?? '';
        $new  = $_POST['new_password'] ?? '';
        $new2 = $_POST['new_password2'] ?? '';
        $stmt = $pdo->prepare("SELECT email, password_hash FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $me = $stmt->fetch();
        // same 5-wrong-tries-in-15-minutes limit as the login page, so nobody can guess the current password here
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = ? AND success = 0 AND created_at > (NOW() - INTERVAL 15 MINUTE)");
        $stmt->execute([$me['email']]);
        if ((int)$stmt->fetchColumn() >= 5) {
            $error = 'Too many wrong tries. Please wait 15 minutes.';
        } elseif (!password_verify($cur, $me['password_hash'])) {
            $pdo->prepare("INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, 0)")->execute([$me['email'], $_SERVER['REMOTE_ADDR'] ?? '']);
            $error = 'Your current password is not right.';
        } elseif (password_error($new) !== '') {
            $error = password_error($new);
        } elseif ($new !== $new2) {
            $error = 'The two new passwords do not match.';
        } elseif (password_verify($new, $me['password_hash'])) {
            $error = 'The new password must be different from the current one.';
        } else {
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            log_activity($pdo, $uid, 'Changed password');
            $_SESSION['pf_notice'] = 'Password changed.';
            header('Location: profile.php');
            exit;
        }
    } elseif ($action === 'send') {
        $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $target = $stmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT MIN(TIMESTAMPDIFF(SECOND, created_at, NOW())) FROM verification_codes WHERE user_id = ? AND channel = 'email' AND created_at > (NOW() - INTERVAL 30 SECOND)");
        $stmt->execute([$uid]);
        $recent = $stmt->fetchColumn();
        if ($recent !== null && $recent !== false) {
            $error = 'Please wait ' . (30 - (int)$recent) . ' seconds before asking for another code.';
        } else {
            $demo = send_code($pdo, $uid, $target);
            if ($demo !== null) { $_SESSION['pf_demo'] = $demo; }
            $_SESSION['pf_notice'] = $demo === null ? 'We emailed you a 6-digit code.' : 'A 6-digit code was created.';
            header('Location: profile.php');
            exit;
        }
    } elseif ($action === 'verify') {
        $code = trim($_POST['code'] ?? '');
        $stmt = $pdo->prepare(
            "SELECT id, code_hash, attempts FROM verification_codes
             WHERE user_id = ? AND channel = 'email' AND used = 0 AND expires_at > NOW()
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
        if (!$row) {
            $error = 'That code has expired. Ask for a new one.';
        } elseif ((int)$row['attempts'] >= 5) {
            $error = 'Too many wrong tries. Ask for a new code.';
        } elseif (!hash_equals($row['code_hash'], hash('sha256', $code))) {
            $pdo->prepare("UPDATE verification_codes SET attempts = attempts + 1 WHERE id = ?")->execute([$row['id']]);
            $error = 'Wrong code. Try again.';
        } else {
            $pdo->prepare("UPDATE verification_codes SET used = 1 WHERE id = ?")->execute([$row['id']]);
            $pdo->prepare("UPDATE users SET email_verified = 1 WHERE id = ?")->execute([$uid]);
            log_activity($pdo, $uid, 'Verified email');
            $_SESSION['pf_notice'] = 'Email verified. You can now open tickets.';
            header('Location: profile.php');
            exit;
        }
    }
}

$stmt = $pdo->prepare("SELECT name, email, role, email_verified, created_at FROM users WHERE id = ?");
$stmt->execute([$uid]);
$u = $stmt->fetch();

$parts = explode(' ', $u['name'], 2);
$first_name = $_POST['first_name'] ?? $parts[0];
$last_name  = $_POST['last_name'] ?? ($parts[1] ?? '');

function mask_email($m) {
    [$a, $b] = explode('@', $m, 2) + ['', ''];
    return substr($a, 0, 1) . str_repeat('*', max(2, strlen($a) - 1)) . '@' . $b;
}

// seconds left before "Resend" works again, and whether a live code exists
function code_state($pdo, $uid) {
    $stmt = $pdo->prepare(
        "SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM verification_codes
         WHERE user_id = ? AND channel = 'email' AND used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$uid]);
    $age = $stmt->fetchColumn();
    if ($age === false || $age === null) return null;
    return ['wait' => max(0, 30 - (int)$age)];
}
$pending = code_state($pdo, $uid);
$email_live = mailer_configured();

function badge($ok) {
    return $ok ? '<span class="badge status-resolved">verified</span>' : '<span class="badge status-open">not verified</span>';
}

$page_title = 'My profile';
include 'header.php';
?>
<h1>My profile</h1>
<?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if (isset($_GET['verify']) && !$u['email_verified']): ?>
    <div class="alert alert-error">Please verify your email below before you submit a ticket.</div>
<?php endif; ?>
<?php if ($demo_code): ?>
    <div class="alert alert-ok">
        <strong>Demo mode:</strong> this site can't send real email yet, so your code is shown here instead of your inbox:
        <strong><?= e($demo_code) ?></strong>
    </div>
<?php endif; ?>

<div class="card">
    <h2>Account info</h2>
    <p><strong>Name:</strong> <?= e($u['name']) ?></p>
    <p><strong>Email:</strong> <?= e($u['email']) ?> <?= badge($u['email_verified']) ?></p>
    <p><strong>Role:</strong> <?= e($u['role'] === 'manager' ? 'Manager' : ($u['role'] === 'staff' ? 'IT staff' : 'Student')) ?></p>
    <p><strong>Member since:</strong> <?= e(date('M j, Y', strtotime($u['created_at']))) ?></p>
</div>

<div class="card">
    <h2>Change name</h2>
    <form method="post" action="profile.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="name">
        <div class="two-col">
            <div><label for="first_name">First name</label>
            <input type="text" id="first_name" name="first_name" maxlength="50" value="<?= e($first_name) ?>" autocomplete="given-name" required></div>
            <div><label for="last_name">Last name</label>
            <input type="text" id="last_name" name="last_name" maxlength="50" value="<?= e($last_name) ?>" autocomplete="family-name" required></div>
        </div>
        <p><button type="submit">Save name</button></p>
    </form>
</div>

<div class="card">
    <h2>Change password</h2>
    <form method="post" action="profile.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <label for="current_password">Current password</label>
        <div class="pw-wrap">
            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password"></button>
        </div>
        <label for="new_password">New password</label>
        <div class="pw-wrap">
            <input type="password" id="new_password" name="new_password" autocomplete="new-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password"></button>
        </div>
        <label for="new_password2">Confirm new password</label>
        <div class="pw-wrap">
            <input type="password" id="new_password2" name="new_password2" autocomplete="new-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password"></button>
        </div>
        <p><button type="submit">Save new password</button></p>
    </form>
</div>

<?php if ($u['role'] === 'student'): ?>
<div class="card">
    <h2>Email verification</h2>
    <p class="meta">Verifying your email helps IT staff know you are a real student. You need it before you can open a ticket.</p>
    <?php if (!$email_live && !$u['email_verified']): ?>
        <p class="meta"><strong>Demo mode:</strong> no email or text is sent on this site yet. When you click the button, your 6-digit code appears at the top of this page.</p>
    <?php endif; ?>
    <div class="verify-row">
        <div class="verify-head">
            <div><strong>Email</strong> <span class="meta"><?= e(mask_email($u['email'])) ?></span></div>
            <?= badge($u['email_verified']) ?>
        </div>
        <?php if (!$u['email_verified'] && !$pending): ?>
            <form method="post" action="profile.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send">
                <button type="submit">Send verification code</button>
            </form>
        <?php elseif (!$u['email_verified']): ?>
            <p class="meta"><?= $email_live ? 'We sent a 6-digit code to <strong>' . e(mask_email($u['email'])) . '</strong>.' : 'Enter the 6-digit code shown at the top of this page.' ?> It expires in 10 minutes.</p>
            <form method="post" action="profile.php" class="code-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <input type="text" class="code-input" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" aria-label="6-digit code" required>
                <button type="submit">Confirm</button>
            </form>
            <form method="post" action="profile.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send">
                <button type="submit" class="link-btn resend" data-wait="<?= (int)$pending['wait'] ?>">Resend code</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<script src="<?= e(asset('js/profile.js')) ?>"></script>
<?php include 'footer.php'; ?>
