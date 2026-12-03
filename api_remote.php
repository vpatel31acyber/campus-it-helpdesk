<?php
// api_remote.php - staff only. Posts a remote-support link (or Quick Assist code) as a reply on a ticket.
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_logged_in() || !is_staff()) {
    json_out(['error' => 'Staff only'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['error' => 'POST only'], 405);
}
if (!csrf_ok()) {
    json_out(['error' => 'Bad token, refresh the page'], 403);
}

$ticket_id = (int)($_POST['ticket_id'] ?? 0);
$type      = $_POST['type'] ?? '';
$value     = trim($_POST['value'] ?? '');

$stmt = $pdo->prepare("SELECT user_id, assigned_to FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
$t = $stmt->fetch();
if (!$t || !can_open_ticket($t['user_id'], $t['assigned_to'])) {
    json_out(['error' => 'Not found'], 404);
}

if (!can_handle_ticket($t['user_id'], $t['assigned_to'])) {
    json_out(['error' => 'This ticket is assigned to another staff member.'], 403);
}

$names = ['jitsi' => 'video meeting', 'zoom' => 'Zoom meeting', 'meet' => 'Google Meet', 'teams' => 'Microsoft Teams meeting', 'other' => 'remote session'];

if ($type === 'jitsi') {
    $link = 'https://meet.jit.si/CampusHelpDesk-' . $ticket_id . '-' . bin2hex(random_bytes(5));
} elseif (isset($names[$type])) {
    // must be a normal https link, nothing else
    if (!preg_match('~^https://[A-Za-z0-9.-]+\.[A-Za-z]{2,}(/[^\s<>"\']*)?$~', $value) || strlen($value) > 500) {
        json_out(['error' => 'Please paste a full link that starts with https://'], 422);
    }
    $link = $value;
} elseif ($type === 'quickassist') {
    if (!preg_match('/^[0-9]{6}$/', $value)) {
        json_out(['error' => 'The Quick Assist code is 6 digits.'], 422);
    }
} else {
    json_out(['error' => 'Choose a session type.'], 422);
}

if ($type === 'quickassist') {
    $message = "Remote support session (Windows Quick Assist)\n"
             . "1. Press the Windows key, type Quick Assist and open it (or go to https://aka.ms/QuickAssist).\n"
             . "2. Under \"Get help\", enter this code: " . $value . "\n"
             . "The code works for about 10 minutes. Only share your screen if you requested this ticket.";
} else {
    $message = "Remote support session (" . $names[$type] . ")\n"
             . "Join here: " . $link . "\n"
             . "I will help you with this ticket on a live call. Only join if you opened this ticket. IT staff will never ask for your password.";
}

if ($t['assigned_to'] === null && (int)$t['user_id'] !== (int)$_SESSION['user_id']) {
    claim_ticket($pdo, $ticket_id);
}

$stmt = $pdo->prepare("INSERT INTO ticket_replies (ticket_id, user_id, message) VALUES (?, ?, ?)");
$stmt->execute([$ticket_id, $_SESSION['user_id'], $message]);
log_activity($pdo, $_SESSION['user_id'], 'Sent a remote support link on ticket #' . $ticket_id);

json_out(['ok' => true]);
