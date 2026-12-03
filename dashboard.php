<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

// Staff have their own page
if (is_staff()) {
    header('Location: staff.php');
    exit;
}

// Only this student's tickets (WHERE user_id = ?)
$stmt = $pdo->prepare(
    "SELECT t.id, t.subject, t.status, t.priority, t.created_at, c.name AS category
     FROM tickets t
     JOIN categories c ON c.id = t.category_id
     WHERE t.user_id = ?
     ORDER BY t.created_at DESC"
);
$stmt->execute([$_SESSION['user_id']]);
$tickets = $stmt->fetchAll();

$page_title = 'My Tickets';
include 'header.php';
?>
<h1>My tickets</h1>
<p><a class="btn" href="new_ticket.php">New ticket</a></p>

<?php if (!$tickets): ?>
    <div class="card">You haven't submitted any tickets yet.</div>
<?php else: ?>
<div class="table-wrap">
<table>
    <tr><th>#</th><th>Subject</th><th>Category</th><th>Priority</th><th>Status</th><th>Created</th></tr>
    <?php foreach ($tickets as $t): ?>
    <tr>
        <td><?= (int)$t['id'] ?></td>
        <td><a href="ticket.php?id=<?= (int)$t['id'] ?>"><?= e($t['subject']) ?></a></td>
        <td><?= e($t['category']) ?></td>
        <td><span class="badge prio-<?= e($t['priority']) ?>"><?= e($t['priority']) ?></span></td>
        <td><span class="badge status-<?= e($t['status']) ?>"><?= e(str_replace('_', ' ', $t['status'])) ?></span></td>
        <td><?= e($t['created_at']) ?></td>
    </tr>
    <?php endforeach; ?>
</table>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
