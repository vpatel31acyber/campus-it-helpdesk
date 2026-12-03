<?php
// attachment.php?id=5 - sends one uploaded file, but only to people allowed to open its ticket.
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_logged_in()) {
    http_response_code(403);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT a.stored_name, a.original_name, a.mime, t.user_id, t.assigned_to
     FROM ticket_attachments a JOIN tickets t ON t.id = a.ticket_id WHERE a.id = ?"
);
$stmt->execute([$id]);
$a = $stmt->fetch();

$path = $a ? __DIR__ . '/uploads/' . basename($a['stored_name']) : '';
if (!$a || !can_open_ticket($a['user_id'], $a['assigned_to']) || !is_file($path)) {
    http_response_code(404);
    exit;
}

$is_image = strpos($a['mime'], 'image/') === 0;
header('Content-Type: ' . $a['mime']);
if (!$is_image) {
    // documents are downloaded, never opened inside the site
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $a['original_name']) . '"');
}
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($path);
