<?php
// security.php - small helpers shared by every page.
// Starts the session (with safer cookie settings) and gives us e(), CSRF helpers and role checks.

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,      // JavaScript can't read the session cookie
        'samesite' => 'Lax',     // cookie isn't sent on cross-site POSTs
        'secure'   => !empty($_SERVER['HTTPS']),  // only over HTTPS once SSL is on
    ]);
    session_start();
}

// Browser security headers on every page (stop clickjacking, content sniffing and injected outside scripts)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (!empty($_SERVER['HTTPS'])) {
        header('Strict-Transport-Security: max-age=15552000');
    }
}

// Shortcut for htmlspecialchars so every output is escaped (stops XSS)
function e($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

// Escape text and turn http(s) links into clickable links (used for replies)
function linkify($text) {
    $parts = preg_split('~(https?://[^\s<>"\']+)~', (string)$text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    foreach ($parts as $i => $part) {
        if ($i % 2 === 1) {
            $out .= '<a href="' . e($part) . '" target="_blank" rel="noopener noreferrer">' . e($part) . '</a>';
        } else {
            $out .= e($part);
        }
    }
    return $out;
}

// One random token per session, put in every form and checked on every POST (stops CSRF)
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

// Returns true if the token sent with the request matches the one in the session
function csrf_ok() {
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

function is_logged_in() {
    return !empty($_SESSION['user_id']);
}

function is_staff() {
    return is_logged_in() && in_array($_SESSION['role'] ?? '', ['staff', 'manager'], true);   // a manager is staff with extra powers
}

// Managers see every ticket, can work on any of them, and can reassign tickets
function is_manager() {
    return is_logged_in() && ($_SESSION['role'] ?? '') === 'manager';
}

// Send JSON back to the browser (used by the api_*.php files)
function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// Writes one line to the activity_log table (who did what). Used for the staff audit page.
function log_activity($pdo, $user_id, $action) {
    $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
    $stmt->execute([$user_id, substr($action, 0, 255)]);
}

// Adds ?v=<file modified time> to CSS/JS links so browsers load the new file after every update
function asset($path) {
    $file = __DIR__ . '/' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

// Password rule: at least 8 characters with a lowercase, an uppercase, a number and a symbol.
// Returns an error message, or '' when the password is fine.
function password_error($pw) {
    if (strlen($pw) < 8) return 'Password must be at least 8 characters.';
    if (!preg_match('/[a-z]/', $pw)) return 'Password needs a lowercase letter.';
    if (!preg_match('/[A-Z]/', $pw)) return 'Password needs a capital letter.';
    if (!preg_match('/[0-9]/', $pw)) return 'Password needs a number.';
    if (!preg_match('/[^A-Za-z0-9]/', $pw)) return 'Password needs a symbol like ! @ # $ %.';
    return '';
}

// Who may open a ticket? The student who made it, or staff - but staff only while the ticket is
// unassigned (so someone can pick it up) or assigned to them. Other staff members' tickets stay private.
// Who may SEE a ticket: its owner, and any staff member (like a shared team queue)
function can_open_ticket($owner_id, $assigned_to) {
    $me = (int)($_SESSION['user_id'] ?? 0);
    if ($me === (int)$owner_id) return true;
    return is_staff();
}

// Who may WORK on a ticket (reply, change status, send remote link):
// its owner, or staff when it is free or assigned to them. Other staff can only look.
function can_handle_ticket($owner_id, $assigned_to) {
    $me = (int)($_SESSION['user_id'] ?? 0);
    if ($me === (int)$owner_id) return true;
    return is_staff() && (is_manager() || $assigned_to === null || (int)$assigned_to === $me);
}

// Staff takes an unassigned ticket. The "assigned_to IS NULL" part stops two people grabbing the same one.
function claim_ticket($pdo, $ticket_id) {
    $stmt = $pdo->prepare("UPDATE tickets SET assigned_to = ? WHERE id = ? AND assigned_to IS NULL");
    $stmt->execute([$_SESSION['user_id'], $ticket_id]);
    return $stmt->rowCount() > 0;
}

// Gmail ignores dots and anything after a + in the first part, so vpatel31a+x@gmail.com and v.patel31a@gmail.com
// all reach the same inbox. This turns an address into one key so those count as the same email.
function email_key($email) {
    $email = strtolower(trim($email));
    $at = strrpos($email, '@');
    if ($at === false) return $email;
    $local = substr($email, 0, $at);
    $domain = substr($email, $at + 1);
    if ($domain === 'gmail.com' || $domain === 'googlemail.com') {
        $local = str_replace('.', '', explode('+', $local)[0]);
        $domain = 'gmail.com';
    }
    return $local . '@' . $domain;
}

// Throwaway-mail domains are not accepted for sign-up (they let anyone make accounts nobody owns)
function is_disposable_email($email) {
    $domain = strtolower(substr(strrchr($email, '@'), 1));
    $blocked = ['lazago.com','mailinator.com','guerrillamail.com','guerrillamail.net','sharklasers.com','10minutemail.com','10minutemail.net','temp-mail.org','tempmail.com','tempmail.net','throwawaymail.com','yopmail.com','yopmail.net','trashmail.com','getnada.com','nada.email','maildrop.cc','dispostable.com','fakeinbox.com','mailnesia.com','mintemail.com','mohmal.com','emailondeck.com','moakt.com','tempinbox.com','spamgourmet.com','mytemp.email','burnermail.io','inboxkitten.com','tmpmail.org','tmpmail.net','dropmail.me','emltmp.com','mail.tm','harakirimail.com','33mail.com','anonaddy.me','linshiyouxiang.net','luxusmail.org','vomoto.com','jollyfree.com','tempr.email','discard.email','gufum.com','cevipsa.com','vedodo.com','wireconnected.com','mailbox.in.ua'];
    return in_array($domain, $blocked, true);
}
