<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT t.*, c.name AS category, u.name AS owner_name, a.name AS assignee_name
     FROM tickets t
     JOIN categories c ON c.id = t.category_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN users a ON a.id = t.assigned_to
     WHERE t.id = ?"
);
$stmt->execute([$id]);
$ticket = $stmt->fetch();

// Same answer whether it doesn't exist or isn't yours, so ids can't be guessed
if (!$ticket || (!is_staff() && (int)$ticket['user_id'] !== (int)$_SESSION['user_id'])) {
    http_response_code(404);
    $page_title = 'Not found';
    include 'header.php';
    echo '<div class="card">Ticket not found.</div>';
    include 'footer.php';
    exit;
}

$stmt = $pdo->prepare(
    "SELECT r.id, r.message, r.created_at, u.name, u.role
     FROM ticket_replies r JOIN users u ON u.id = r.user_id
     WHERE r.ticket_id = ? ORDER BY r.id"
);
$stmt->execute([$id]);
$replies = $stmt->fetchAll();

$statuses = ['open', 'in_progress', 'resolved', 'closed'];
$page_title = 'Ticket #' . $id;
include 'header.php';
?>
<div class="card" id="ticketBox" data-id="<?= (int)$ticket['id'] ?>" data-csrf="<?= e(csrf_token()) ?>">
    <h1>#<?= (int)$ticket['id'] ?> &mdash; <?= e($ticket['subject']) ?></h1>
    <p class="meta">
        <?= e($ticket['category']) ?> &middot; opened by <?= e($ticket['owner_name']) ?> on <?= e($ticket['created_at']) ?>
        &middot; assigned to <span id="assignee"><?= e($ticket['assignee_name'] ?? 'nobody yet') ?></span>
    </p>
    <p>Status: <span id="statusBadge" class="badge status-<?= e($ticket['status']) ?>"><?= e(str_replace('_', ' ', $ticket['status'])) ?></span></p>

    <?php if (is_staff()): ?>
    <p>
        <select id="statusSelect">
            <?php foreach ($statuses as $s): ?>
                <option value="<?= e($s) ?>" <?= $s === $ticket['status'] ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $s)) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" id="statusBtn" class="btn-small">Update status</button>
    </p>
    <?php endif; ?>

    <p style="white-space: pre-wrap;"><?= e($ticket['description']) ?></p>
</div>

<h2>Replies</h2>
<div id="replies">
    <?php foreach ($replies as $r): ?>
        <div class="reply <?= $r['role'] === 'staff' ? 'staff-reply' : '' ?>">
            <div class="who-line"><?= e($r['name']) ?><?= $r['role'] === 'staff' ? ' (IT staff)' : '' ?> &middot; <?= e($r['created_at']) ?></div>
            <p><?= e($r['message']) ?></p>
        </div>
    <?php endforeach; ?>
    <?php if (!$replies): ?><p class="meta" id="noReplies">No replies yet.</p><?php endif; ?>
</div>

<div class="card">
    <form id="replyForm">
        <label for="message">Add a reply</label>
        <textarea id="message" maxlength="5000"></textarea>
        <div class="field-error" id="replyError"></div>
        <p><button type="submit">Send reply</button></p>
    </form>
</div>
<script src="js/ticket.js"></script>
<?php include 'footer.php'; ?>
