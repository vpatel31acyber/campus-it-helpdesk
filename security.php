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

// Shortcut for htmlspecialchars so every output is escaped (stops XSS)
function e($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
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
    return is_logged_in() && ($_SESSION['role'] ?? '') === 'staff';
}

// Send JSON back to the browser (used by the api_*.php files)
function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}
