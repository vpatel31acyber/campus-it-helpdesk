<?php
// api_attach.php - POST ticket_id + screenshot (multipart). Adds a screenshot to a ticket the user may work on.
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/attachments.php';

if (!is_logged_in() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit;
}

$ticket_id = (int)($_POST['ticket_id'] ?? 0);
$back = 'ticket.php?id=' . $ticket_id;

if (!csrf_ok()) {
    $_SESSION['attach_error'] = 'Your session expired. Please try again.';
    header('Location: ' . $back);
    exit;
}

$stmt = $pdo->prepare("SELECT user_id, assigned_to FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
$t = $stmt->fetch();
if (!$t || !can_handle_ticket($t['user_id'], $t['assigned_to'])) {
    http_response_code(404);
    exit;
}

$file = $_FILES['screenshot'] ?? null;
$error = attachment_error($file);
if ($error === '' && (!$file || $file['error'] === UPLOAD_ERR_NO_FILE)) {
    $error = 'Choose a screenshot first.';
}
if ($error === '') {
    $count = $pdo->prepare("SELECT COUNT(*) FROM ticket_attachments WHERE ticket_id = ?");
    $count->execute([$ticket_id]);
    if ((int)$count->fetchColumn() >= 5) {
        $error = 'A ticket can have up to 5 screenshots.';
    }
}
if ($error === '' && save_attachment($pdo, $ticket_id, $_SESSION['user_id'], $file)) {
    log_activity($pdo, $_SESSION['user_id'], 'Added a screenshot to ticket #' . $ticket_id);
    $_SESSION['attach_ok'] = 'Screenshot added.';
} elseif ($error === '') {
    $error = 'The screenshot could not be saved. Try again.';
}
if ($error !== '') {
    $_SESSION['attach_error'] = $error;
}
header('Location: ' . $back);
exit;
