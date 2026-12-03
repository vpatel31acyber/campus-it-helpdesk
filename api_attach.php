<?php
// api_attach.php - POST ticket_id + files[] (multipart). Adds files to a ticket the user may work on.
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/attachments.php';

if (!is_logged_in() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit;
}

// if the files were too big for the server, PHP throws the whole form away - the ticket id is in the address instead
$ticket_id = (int)($_POST['ticket_id'] ?? 0);
$back = 'ticket.php?id=' . $ticket_id;
if (upload_too_big()) {
    $_SESSION['attach_error'] = 'Those files are too big together. Keep each file under 10 MB and send a few at a time.';
    // go back to the page the form was on (only the path and query, never another site)
    $ref = parse_url($_SERVER['HTTP_REFERER'] ?? '');
    $page = basename($ref['path'] ?? '') ?: 'dashboard.php';
    header('Location: ' . $page . (isset($ref['query']) ? '?' . $ref['query'] : ''));
    exit;
}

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

$files = attachment_list('files');
$error = '';
if (!$files) {
    $error = 'Choose a file first.';
} else {
    $count = $pdo->prepare("SELECT COUNT(*) FROM ticket_attachments WHERE ticket_id = ?");
    $count->execute([$ticket_id]);
    $error = attachment_errors($files, (int)$count->fetchColumn());
}
if ($error === '') {
    $saved = save_attachments($pdo, $ticket_id, $_SESSION['user_id'], $files);
    if ($saved > 0) {
        log_activity($pdo, $_SESSION['user_id'], 'Added ' . $saved . ' file(s) to ticket #' . $ticket_id);
        $_SESSION['attach_ok'] = $saved === 1 ? 'File added.' : $saved . ' files added.';
    } else {
        $error = 'The files could not be saved. Try again.';
    }
}
if ($error !== '') {
    $_SESSION['attach_error'] = $error;
}
header('Location: ' . $back);
exit;
