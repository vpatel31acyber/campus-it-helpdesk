<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

// Role check on the server - hiding the link is not enough
if (!is_staff()) {
    http_response_code(403);
    die('Staff only.');
}

$stmt = $pdo->query(
    "SELECT t.id, t.subject, t.status, t.created_at, t.assigned_to,
            c.name AS category, u.name AS owner_name, a.name AS assignee_name
     FROM tickets t
     JOIN categories c ON c.id = t.category_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN users a ON a.id = t.assigned_to
     ORDER BY FIELD(t.status, 'open', 'in_progress', 'resolved', 'closed'), t.created_at DESC"
);
$tickets = $stmt->fetchAll();
$statuses = ['open', 'in_progress', 'resolved', 'closed'];

$page_title = 'Staff Queue';
include 'header.php';
?>
<h1>All tickets</h1>
<div id="staffMsg" class="alert alert-error" style="display:none"></div>

<?php if (!$tickets): ?>
    <div class="card">No tickets yet.</div>
<?php else: ?>
<div class="table-wrap">
<table id="staffTable" data-csrf="<?= e(csrf_token()) ?>">
    <tr><th>#</th><th>Subject</th><th>Student</th><th>Category</th><th>Assigned</th><th>Status</th></tr>
    <?php foreach ($tickets as $t): ?>
    <tr data-id="<?= (int)$t['id'] ?>">
        <td><?= (int)$t['id'] ?></td>
        <td><a href="ticket.php?id=<?= (int)$t['id'] ?>"><?= e($t['subject']) ?></a></td>
        <td><?= e($t['owner_name']) ?></td>
        <td><?= e($t['category']) ?></td>
        <td class="assignCell">
            <?php if ($t['assignee_name']): ?>
                <?= e($t['assignee_name']) ?>
            <?php else: ?>
                <button type="button" class="btn-small assignBtn">Assign to me</button>
            <?php endif; ?>
        </td>
        <td>
            <select class="statusSelect">
                <?php foreach ($statuses as $s): ?>
                    <option value="<?= e($s) ?>" <?= $s === $t['status'] ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $s)) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
</div>
<?php endif; ?>
<script src="js/staff.js"></script>
<?php include 'footer.php'; ?>
