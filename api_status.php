<?php
// api_status.php - staff only. POST action=status (ticket_id, status) or action=assign (ticket_id).
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_staff()) {
    json_out(['error' => 'Staff only'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['error' => 'POST only'], 405);
}
if (!csrf_ok()) {
    json_out(['error' => 'Bad token, refresh the page'], 403);
}

$allowed_statuses = ['open', 'in_progress', 'resolved', 'closed'];
$action    = $_POST['action'] ?? '';
$ticket_id = (int)($_POST['ticket_id'] ?? 0);

$stmt = $pdo->prepare("SELECT id FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
if (!$stmt->fetch()) {
    json_out(['error' => 'Ticket not found'], 404);
}

if ($action === 'status') {
    $status = $_POST['status'] ?? '';
    if (!in_array($status, $allowed_statuses, true)) {
        json_out(['error' => 'Invalid status'], 422);
    }
    $stmt = $pdo->prepare("UPDATE tickets SET status = ? WHERE id = ?");
    $stmt->execute([$status, $ticket_id]);
    json_out(['ok' => true, 'status' => $status]);
}

if ($action === 'assign') {
    $stmt = $pdo->prepare("UPDATE tickets SET assigned_to = ? WHERE id = ?");
    $stmt->execute([$_SESSION['user_id'], $ticket_id]);
    json_out(['ok' => true, 'assignee' => $_SESSION['name']]);
}

json_out(['error' => 'Unknown action'], 422);
