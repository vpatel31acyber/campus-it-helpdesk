<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

// Role check on the server - hiding the link is not enough
if (!is_staff()) {
    http_response_code(403);
    die('Staff only.');
}

$stmt = $pdo->prepare(
    "SELECT t.id, t.subject, t.status, t.priority, t.created_at, t.assigned_to,
            c.name AS category, u.name AS owner_name, a.name AS assignee_name
     FROM tickets t
     JOIN categories c ON c.id = t.category_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN users a ON a.id = t.assigned_to
     ORDER BY FIELD(t.status, 'open', 'in_progress', 'resolved', 'closed'),
              FIELD(t.priority, 'urgent', 'normal', 'low'), t.created_at DESC"
);
$stmt->execute();
$tickets = $stmt->fetchAll();
$categories = $pdo->query("SELECT name FROM categories ORDER BY name")->fetchAll();
$statuses = ['open', 'in_progress', 'resolved', 'closed'];
// a manager can give any ticket to any staff member, so load the team once
$team = is_manager() ? $pdo->query("SELECT id, name FROM users WHERE role IN ('staff', 'manager') ORDER BY name")->fetchAll() : [];

$page_title = 'Staff Queue';
include 'header.php';
?>
<h1>All tickets</h1>
<?php if (is_manager()): ?>
<p class="meta">As a manager you can assign any ticket to any staff member, reply, and change any status.</p>
<?php else: ?>
<p class="meta">Every staff member can see all tickets. Only the assigned person can reply or change the status.</p>
<?php endif; ?>
<?php
$r = $pdo->query("SELECT COUNT(rating) AS n, AVG(rating) AS a FROM tickets WHERE rating IS NOT NULL")->fetch();
if ((int)$r['n'] > 0): ?>
<p class="meta">Average student rating: <strong><?= e(number_format((float)$r['a'], 1)) ?> / 5</strong> from <?= (int)$r['n'] ?> rating<?= (int)$r['n'] === 1 ? '' : 's' ?>.</p>
<?php endif; ?>
<div id="staffMsg" class="alert alert-error" style="display:none"></div>

<div class="filters">
    <input type="search" id="fSearch" placeholder="Search subject or student..." aria-label="Search tickets">
    <select id="fAssign" aria-label="Filter by assignment">
        <option value="">All tickets</option>
        <option value="mine">Assigned to me</option>
        <option value="free">Unassigned</option>
    </select>
    <select id="fStatus" aria-label="Filter by status">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?>
            <option value="<?= e($s) ?>"><?= e(str_replace('_', ' ', $s)) ?></option>
        <?php endforeach; ?>
    </select>
    <select id="fPriority" aria-label="Filter by priority">
        <option value="">All priorities</option>
        <option value="urgent">urgent</option>
        <option value="normal">normal</option>
        <option value="low">low</option>
    </select>
    <select id="fCategory" aria-label="Filter by category">
        <option value="">All categories</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= e($c['name']) ?>"><?= e($c['name']) ?></option>
        <?php endforeach; ?>
    </select>
</div>

<p class="meta" id="ticketCount" aria-live="polite"><?= count($tickets) ?> ticket<?= count($tickets) === 1 ? '' : 's' ?></p>
<?php if (!$tickets): ?>
    <div class="card">No tickets yet.</div>
<?php else: ?>
<div class="table-wrap">
<table id="staffTable" data-csrf="<?= e(csrf_token()) ?>" data-me="<?= (int)$_SESSION['user_id'] ?>">
    <tr><th>#</th><th>Subject</th><th>Student</th><th>Category</th><th>Priority</th><th>Assigned</th><th>Status</th></tr>
    <?php foreach ($tickets as $t): ?>
    <tr data-id="<?= (int)$t['id'] ?>" data-status="<?= e($t['status']) ?>" data-priority="<?= e($t['priority']) ?>"
        data-category="<?= e($t['category']) ?>" data-assign="<?= $t['assigned_to'] === null ? 'free' : ((int)$t['assigned_to'] === (int)$_SESSION['user_id'] ? 'mine' : 'other') ?>" data-text="<?= e(strtolower($t['subject'] . ' ' . $t['owner_name'])) ?>">
        <td><?= (int)$t['id'] ?></td>
        <td><a href="ticket.php?id=<?= (int)$t['id'] ?>"><?= e($t['subject']) ?></a></td>
        <td><?= e($t['owner_name']) ?></td>
        <td><?= e($t['category']) ?></td>
        <td><span class="badge prio-<?= e($t['priority']) ?>"><?= e($t['priority']) ?></span></td>
        <td class="assignCell">
            <?php if (is_manager()): ?>
                <select class="assignSelect" aria-label="Assign ticket to">
                    <option value="0" <?= $t['assigned_to'] === null ? 'selected' : '' ?>>Unassigned</option>
                    <?php foreach ($team as $m): ?>
                        <option value="<?= (int)$m['id'] ?>" <?= (int)$t['assigned_to'] === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php elseif ($t['assignee_name']): ?>
                <?= (int)$t['assigned_to'] === (int)$_SESSION['user_id'] ? 'Me' : e($t['assignee_name']) ?>
            <?php else: ?>
                <button type="button" class="btn-small assignBtn">Assign to me</button>
            <?php endif; ?>
        </td>
        <td>
            <?php $locked = $t['assigned_to'] !== null && (int)$t['assigned_to'] !== (int)$_SESSION['user_id'] && !is_manager(); ?>
            <select class="statusSelect" aria-label="Ticket status" <?= $locked ? 'disabled title="Assigned to another staff member"' : '' ?>>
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
<script src="<?= e(asset('js/staff.js')) ?>"></script>
<?php include 'footer.php'; ?>
