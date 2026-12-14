<?php
// verification.php - email code helpers used by register, login, verify_email and the profile page.
require_once __DIR__ . '/mailer.php';

function is_local_host() {
    $h = strtolower($_SERVER['HTTP_HOST'] ?? '');
    return (bool)preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $h);
}

// Makes a 6-digit code, saves only its hash, and emails it through Brevo.
// Returns null when the email was sent. When it could not be sent: the code itself on a local test
// machine (demo mode), or '' on the live site - the code is NEVER shown to a visitor there.
function send_code($pdo, $uid, $target) {
    $code = (string)random_int(100000, 999999);
    $pdo->prepare("UPDATE verification_codes SET used = 1 WHERE user_id = ? AND channel = 'email'")->execute([$uid]);
    $pdo->prepare(
        "INSERT INTO verification_codes (user_id, channel, target, code_hash, expires_at)
         VALUES (?, 'email', ?, ?, NOW() + INTERVAL 10 MINUTE)"
    )->execute([$uid, $target, hash('sha256', $code)]);
    $sent = send_email($target, 'Your Help Desk verification code', "Your verification code is $code.\r\nIt expires in 10 minutes.\r\n\r\nIf you did not ask for this, you can ignore this email.\r\n\r\nCampus IT Help Desk");
    if ($sent) return null;
    return is_local_host() ? $code : '';
}

// Seconds left before another code may be sent (0 = allowed now)
function resend_wait($pdo, $uid) {
    $stmt = $pdo->prepare("SELECT MIN(TIMESTAMPDIFF(SECOND, created_at, NOW())) FROM verification_codes WHERE user_id = ? AND channel = 'email' AND created_at > (NOW() - INTERVAL 30 SECOND)");
    $stmt->execute([$uid]);
    $age = $stmt->fetchColumn();
    return ($age === null || $age === false) ? 0 : max(0, 30 - (int)$age);
}

// Checks a typed code. Returns '' when it is right (and marks the email verified), otherwise an error message.
function check_code($pdo, $uid, $code) {
    $stmt = $pdo->prepare(
        "SELECT id, code_hash, attempts FROM verification_codes
         WHERE user_id = ? AND channel = 'email' AND used = 0 AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    if (!$row) return 'That code has expired. Ask for a new one.';
    if ((int)$row['attempts'] >= 5) return 'Too many wrong tries. Ask for a new code.';
    if (!hash_equals($row['code_hash'], hash('sha256', $code))) {
        $pdo->prepare("UPDATE verification_codes SET attempts = attempts + 1 WHERE id = ?")->execute([$row['id']]);
        return 'Wrong code. Try again.';
    }
    $pdo->prepare("UPDATE verification_codes SET used = 1 WHERE id = ?")->execute([$row['id']]);
    $pdo->prepare("UPDATE users SET email_verified = 1 WHERE id = ?")->execute([$uid]);
    return '';
}

// Starts the "verify first" step: remembers who is waiting (not logged in yet) and sends a code.
function start_email_check($pdo, $uid, $email) {
    session_regenerate_id(true);
    $_SESSION['pending_uid'] = (int)$uid;
    unset($_SESSION['pending_demo']);
    if (resend_wait($pdo, $uid) === 0) {
        $demo = send_code($pdo, $uid, $email);
        if ($demo !== null) { $_SESSION['pending_demo'] = $demo; }
    }
}
