<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if (!is_staff()) {
    http_response_code(403);
    die('Staff only.');
}

$rows = $pdo->query(
    "SELECT l.created_at, l.action, u.name
     FROM activity_log l LEFT JOIN users u ON u.id = l.user_id
     ORDER BY l.id DESC LIMIT 100"
)->fetchAll();

$page_title = 'Activity Log';
include 'header.php';
?>
<h1>Activity log</h1>
<p class="meta">Last 100 actions: logins, failed logins, tickets, replies and status changes.</p>
<?php if (!$rows): ?>
    <div class="card">Nothing logged yet.</div>
<?php else: ?>
<div class="table-wrap">
<table>
    <tr><th>When</th><th>Who</th><th>What</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td><?= e($r['created_at']) ?></td>
        <td><?= e($r['name'] ?? (stripos($r['action'], 'fail') !== false ? 'unknown' : 'Deleted account')) ?></td>
        <td><?= e($r['action']) ?></td>
    </tr>
    <?php endforeach; ?>
</table>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
