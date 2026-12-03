<?php
// api_ticket.php?id=5 - returns the ticket status and its replies as JSON (the page polls this).
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_logged_in()) {
    json_out(['error' => 'Not logged in'], 401);
}

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT t.user_id, t.assigned_to, t.status, a.name AS assignee_name
     FROM tickets t LEFT JOIN users a ON a.id = t.assigned_to
     WHERE t.id = ?"
);
$stmt->execute([$id]);
$t = $stmt->fetch();

if (!$t || !can_open_ticket($t['user_id'], $t['assigned_to'])) {
    json_out(['error' => 'Not found'], 404);
}

$stmt = $pdo->prepare(
    "SELECT r.id, r.message, r.created_at, u.name, u.role
     FROM ticket_replies r JOIN users u ON u.id = r.user_id
     WHERE r.ticket_id = ? ORDER BY r.id"
);
$stmt->execute([$id]);

json_out([
    'status'   => $t['status'],
    'assignee' => $t['assignee_name'] ?? 'nobody yet',
    'replies'  => $stmt->fetchAll(),
]);
