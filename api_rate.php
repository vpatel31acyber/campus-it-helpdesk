<?php
// api_rate.php - POST ticket_id + rating (1-5). Only the student who opened the ticket, once it is resolved or closed.
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_logged_in() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit;
}

$ticket_id = (int)($_POST['ticket_id'] ?? 0);
$rating    = (int)($_POST['rating'] ?? 0);
$back = 'ticket.php?id=' . $ticket_id;

if (!csrf_ok()) {
    $_SESSION['rate_error'] = 'Your session expired. Please try again.';
    header('Location: ' . $back);
    exit;
}

$stmt = $pdo->prepare("SELECT user_id, status, rating FROM tickets WHERE id = ?");
$stmt->execute([$ticket_id]);
$t = $stmt->fetch();
if (!$t || (int)$t['user_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(404);
    exit;
}

if (!in_array($t['status'], ['resolved', 'closed'], true)) {
    $_SESSION['rate_error'] = 'You can rate the help after the ticket is resolved.';
} elseif ($t['rating'] !== null) {
    $_SESSION['rate_error'] = 'You already rated this ticket.';
} elseif ($rating < 1 || $rating > 5) {
    $_SESSION['rate_error'] = 'Choose 1 to 5 stars.';
} else {
    $pdo->prepare("UPDATE tickets SET rating = ? WHERE id = ? AND rating IS NULL")->execute([$rating, $ticket_id]);
    log_activity($pdo, $_SESSION['user_id'], 'Rated ticket #' . $ticket_id . ' ' . $rating . '/5');
    $_SESSION['rate_ok'] = 'Thanks for your rating.';
}
header('Location: ' . $back);
exit;
