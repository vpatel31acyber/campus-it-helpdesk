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

$stmt = $pdo->prepare("SELECT user_id, assigned_to FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
$t = $stmt->fetch();
if (!$t || !can_open_ticket($t['user_id'], $t['assigned_to'])) {
    json_out(['error' => 'Ticket not found'], 404);
}
// the assigned person may manage the ticket; so may a manager
$mine = ($t['assigned_to'] !== null && (int)$t['assigned_to'] === (int)$_SESSION['user_id']) || is_manager();

if ($action === 'status') {
    if ($t['assigned_to'] !== null && !$mine) {
        json_out(['error' => 'Assigned to another staff member. Only they can change the status.'], 403);
    }
    $status = $_POST['status'] ?? '';
    if (!in_array($status, $allowed_statuses, true)) {
        json_out(['error' => 'Invalid status'], 422);
    }
    if ($t['assigned_to'] === null) {
        claim_ticket($pdo, $ticket_id);   // changing the status of a free ticket takes it
    }
    $stmt = $pdo->prepare("UPDATE tickets SET status = ? WHERE id = ?");
    $stmt->execute([$status, $ticket_id]);
    log_activity($pdo, $_SESSION['user_id'], 'Set ticket #' . $ticket_id . ' to ' . $status);
    json_out(['ok' => true, 'status' => $status]);
}

if ($action === 'assign') {
    if ($t['assigned_to'] !== null && (int)$t['assigned_to'] !== (int)$_SESSION['user_id']) {
        json_out(['error' => 'Already assigned to someone else'], 409);
    }
    claim_ticket($pdo, $ticket_id);
    log_activity($pdo, $_SESSION['user_id'], 'Assigned ticket #' . $ticket_id . ' to self');
    json_out(['ok' => true, 'assignee' => $_SESSION['name']]);
}

// a manager gives any ticket to any staff member (to = 0 puts it back in the queue)
if ($action === 'assign_to') {
    if (!is_manager()) {
        json_out(['error' => 'Only a manager can assign tickets to other people.'], 403);
    }
    $to = (int)($_POST['to'] ?? 0);
    if ($to === 0) {
        $pdo->prepare("UPDATE tickets SET assigned_to = NULL WHERE id = ?")->execute([$ticket_id]);
        log_activity($pdo, $_SESSION['user_id'], 'Put ticket #' . $ticket_id . ' back in the queue');
        json_out(['ok' => true, 'to' => 0]);
    }
    $stmt = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role IN ('staff', 'manager')");
    $stmt->execute([$to]);
    $target = $stmt->fetch();
    if (!$target) {
        json_out(['error' => 'Choose a staff member.'], 422);
    }
    $pdo->prepare("UPDATE tickets SET assigned_to = ? WHERE id = ?")->execute([$to, $ticket_id]);
    log_activity($pdo, $_SESSION['user_id'], 'Assigned ticket #' . $ticket_id . ' to ' . $target['name']);
    json_out(['ok' => true, 'to' => $to]);
}

// the assigned staff member (or a manager) puts the ticket back in the shared queue
if ($action === 'release') {
    if (!$mine) {
        json_out(['error' => 'Only the assigned staff member or a manager can release this ticket.'], 403);
    }
    $pdo->prepare("UPDATE tickets SET assigned_to = NULL WHERE id = ?")->execute([$ticket_id]);
    log_activity($pdo, $_SESSION['user_id'], 'Released ticket #' . $ticket_id . ' back to the queue');
    json_out(['ok' => true]);
}

// the assigned staff member (or a manager) hands the ticket to a colleague
if ($action === 'transfer') {
    if (!$mine) {
        json_out(['error' => 'Only the assigned staff member or a manager can transfer this ticket.'], 403);
    }
    $to = (int)($_POST['to'] ?? 0);
    $stmt = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role IN ('staff', 'manager')");
    $stmt->execute([$to]);
    $target = $stmt->fetch();
    if (!$target) {
        json_out(['error' => 'Choose a staff member.'], 422);
    }
    $pdo->prepare("UPDATE tickets SET assigned_to = ? WHERE id = ?")->execute([$to, $ticket_id]);
    log_activity($pdo, $_SESSION['user_id'], 'Transferred ticket #' . $ticket_id . ' to ' . $target['name']);
    json_out(['ok' => true, 'assignee' => $target['name']]);
}

json_out(['error' => 'Unknown action'], 422);
