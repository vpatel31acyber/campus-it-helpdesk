<?php
// api_kb.php?q=wifi - returns matching article titles as JSON (used by the search box).
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!is_logged_in()) {
    json_out(['error' => 'Not logged in'], 401);
}

$q = trim($_GET['q'] ?? '');
if (strlen($q) > 100) {
    $q = substr($q, 0, 100);
}

// the % wildcards are added here, and the search text goes in as a bound parameter (no SQL injection)
$stmt = $pdo->prepare(
    "SELECT id, title FROM kb_articles
     WHERE title LIKE ? OR body LIKE ?
     ORDER BY created_at DESC LIMIT 50"
);
$like = '%' . $q . '%';
$stmt->execute([$like, $like]);

json_out(['articles' => $stmt->fetchAll()]);
