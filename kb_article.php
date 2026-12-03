<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT k.title, k.body, k.created_at, u.name
     FROM kb_articles k JOIN users u ON u.id = k.author_id WHERE k.id = ?"
);
$stmt->execute([$id]);
$a = $stmt->fetch();

if (!$a) {
    http_response_code(404);
    $page_title = 'Not found';
    include 'header.php';
    echo '<div class="card">Article not found.</div>';
    include 'footer.php';
    exit;
}

$page_title = $a['title'];
include 'header.php';
?>
<p><a href="kb.php">&larr; All articles</a></p>
<div class="card">
    <h1><?= e($a['title']) ?></h1>
    <p class="meta">By <?= e($a['name']) ?> &middot; <?= e($a['created_at']) ?></p>
    <div class="kb-body"><?= e($a['body']) ?></div>
</div>
<p>Still stuck? <a href="new_ticket.php">Open a ticket</a>.</p>
<?php include 'footer.php'; ?>
