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

$stmt = $pdo->prepare("SELECT user_id FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
$t = $stmt->fetch();

if (!$t || (!is_staff() && (int)$t['user_id'] !== (int)$_SESSION['user_id'])) {
    json_out(['error' => 'Not found'], 404);
}

$stmt = $pdo->prepare("INSERT INTO ticket_replies (ticket_id, user_id, message) VALUES (?, ?, ?)");
$stmt->execute([$ticket_id, $_SESSION['user_id'], $message]);

json_out(['ok' => true]);
