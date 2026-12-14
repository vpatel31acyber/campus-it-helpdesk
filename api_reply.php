<?php
// api_reply.php - POST ticket_id + message. Adds a reply if the user may see that ticket.
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_logged_in()) {
    json_out(['error' => 'Not logged in'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['error' => 'POST only'], 405);
}
if (!csrf_ok()) {
    json_out(['error' => 'Bad token, refresh the page'], 403);
}

$ticket_id = (int)($_POST['ticket_id'] ?? 0);
$message   = trim($_POST['message'] ?? '');

if ($message === '' || strlen($message) > 5000) {
    json_out(['error' => 'Reply must be 1-5000 characters.'], 422);
}

$stmt = $pdo->prepare("SELECT user_id, assigned_to, status FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
$t = $stmt->fetch();

if (!$t || !can_open_ticket($t['user_id'], $t['assigned_to'])) {
    json_out(['error' => 'Not found'], 404);
}

if (!can_handle_ticket($t['user_id'], $t['assigned_to'])) {
    json_out(['error' => 'This ticket is assigned to another staff member. You can view it but not reply.'], 403);
}

// a staff member answering someone else's unassigned ticket takes it
if (is_staff() && (int)$t['user_id'] !== (int)$_SESSION['user_id'] && $t['assigned_to'] === null) {
    claim_ticket($pdo, $ticket_id);
}

$stmt = $pdo->prepare("INSERT INTO ticket_replies (ticket_id, user_id, message) VALUES (?, ?, ?)");
$stmt->execute([$ticket_id, $_SESSION['user_id'], $message]);

log_activity($pdo, $_SESSION['user_id'], 'Replied on ticket #' . $ticket_id);

// the student writing back on a resolved ticket means the problem is not fixed, so it goes back to open
if ((int)$t['user_id'] === (int)$_SESSION['user_id'] && !is_staff() && $t['status'] === 'resolved') {
    $stmt = $pdo->prepare("UPDATE tickets SET status = 'open' WHERE id = ?");
    $stmt->execute([$ticket_id]);
    log_activity($pdo, $_SESSION['user_id'], 'Reopened ticket #' . $ticket_id . ' with a reply');
}

json_out(['ok' => true]);
