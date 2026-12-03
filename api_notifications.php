<?php
// api_notifications.php - recent replies written by OTHER people.
// Students see replies on their own tickets; staff see replies on tickets assigned to them.
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_logged_in()) {
    json_out(['error' => 'Not logged in'], 401);
}

$me = (int)$_SESSION['user_id'];

if (is_staff()) {
    $stmt = $pdo->prepare(
        "SELECT r.id, r.ticket_id, r.message, u.name
         FROM ticket_replies r
         JOIN tickets t ON t.id = r.ticket_id
         JOIN users u ON u.id = r.user_id
         WHERE r.user_id <> ? AND (t.assigned_to = ? OR t.user_id = ?) AND r.created_at > (NOW() - INTERVAL 7 DAY)
         ORDER BY r.id DESC LIMIT 8"
    );
    $stmt->execute([$me, $me, $me]);
} else {
    $stmt = $pdo->prepare(
        "SELECT r.id, r.ticket_id, r.message, u.name
         FROM ticket_replies r
         JOIN tickets t ON t.id = r.ticket_id
         JOIN users u ON u.id = r.user_id
         WHERE t.user_id = ? AND r.user_id <> ? AND r.created_at > (NOW() - INTERVAL 7 DAY)
         ORDER BY r.id DESC LIMIT 8"
    );
    $stmt->execute([$me, $me]);
}

$items = $stmt->fetchAll();
foreach ($items as &$it) {
    $it['id'] = (int)$it['id'];
    $it['ticket_id'] = (int)$it['ticket_id'];
    $it['message'] = mb_substr($it['message'], 0, 80);
}
json_out(['items' => $items]);
