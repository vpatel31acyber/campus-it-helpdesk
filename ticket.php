<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/attachments.php';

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
if (!$ticket || !can_open_ticket($ticket['user_id'], $ticket['assigned_to'])) {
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

// one-time "we got your ticket" message right after creating it
$received = $_SESSION['ticket_received'] ?? null;
if ($received && (int)$received['id'] === $id) {
    unset($_SESSION['ticket_received']);
} else {
    $received = null;
}

$stmt = $pdo->prepare("SELECT id, original_name, mime, size FROM ticket_attachments WHERE ticket_id = ? ORDER BY id");
$stmt->execute([$id]);
$attachments = $stmt->fetchAll();
$flash = [];
foreach (['attach_ok', 'attach_error', 'rate_ok', 'rate_error'] as $k) {
    if (!empty($_SESSION[$k])) { $flash[$k] = $_SESSION[$k]; }
    unset($_SESSION[$k]);
}
$is_owner = (int)$ticket['user_id'] === (int)$_SESSION['user_id'];

$statuses = ['open', 'in_progress', 'resolved', 'closed'];
// staff can view every ticket, but only the assigned one (or anyone if it is free) can work on it
$can_handle = can_handle_ticket($ticket['user_id'], $ticket['assigned_to']);
$is_mine = is_staff() && ((is_manager()) || ($ticket['assigned_to'] !== null && (int)$ticket['assigned_to'] === (int)$_SESSION['user_id']));
$colleagues = [];
if ($is_mine) {
    $cs = $pdo->prepare("SELECT id, name FROM users WHERE role IN ('staff', 'manager') AND id <> ? ORDER BY name");
    $cs->execute([$_SESSION['user_id']]);
    $colleagues = $cs->fetchAll();
}
$page_title = 'Ticket #' . $id;
include 'header.php';
?>
<?php if ($received): ?>
<div class="alert alert-ok">
    We received your ticket. Your ticket number is <strong>#<?= (int)$received['id'] ?></strong>
    and you are number <strong><?= (int)$received['queue'] ?></strong> in the queue. IT staff will reply here.
</div>
<?php endif; ?>
<?php foreach ($flash as $k => $msg): ?>
<div class="alert <?= substr($k, -5) === 'error' ? 'alert-error' : 'alert-ok' ?>"><?= e($msg) ?></div>
<?php endforeach; ?>
<div class="card" id="ticketBox" data-id="<?= (int)$ticket['id'] ?>" data-csrf="<?= e(csrf_token()) ?>">
    <h1>#<?= (int)$ticket['id'] ?> &mdash; <?= e($ticket['subject']) ?></h1>
    <p class="meta">
        <?= e($ticket['category']) ?> &middot; opened by <?= e($ticket['owner_name']) ?> on <?= e($ticket['created_at']) ?>
        &middot; assigned to <span id="assignee"><?= e($ticket['assignee_name'] ?? 'nobody yet') ?></span>
    </p>
    <p>Priority: <span class="badge prio-<?= e($ticket['priority']) ?>"><?= e($ticket['priority']) ?></span></p>
    <p>Status: <span id="statusBadge" class="badge status-<?= e($ticket['status']) ?>"><?= e(str_replace('_', ' ', $ticket['status'])) ?></span></p>

    <?php if (is_staff() && !$can_handle): ?>
    <div class="alert alert-error">Read only. This ticket is assigned to <?= e($ticket['assignee_name']) ?>. Only they can reply or change it.</div>
    <?php endif; ?>

    <?php if (is_staff() && $can_handle): ?>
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

    <?php if ($attachments): ?>
    <div class="shots">
        <?php foreach ($attachments as $a): if (strpos($a['mime'], 'image/') !== 0) continue; ?>
            <a href="attachment.php?id=<?= (int)$a['id'] ?>" target="_blank" rel="noopener"><img src="attachment.php?id=<?= (int)$a['id'] ?>" alt="<?= e($a['original_name']) ?>" loading="lazy"></a>
        <?php endforeach; ?>
    </div>
    <div class="file-chips">
        <?php foreach ($attachments as $a): if (strpos($a['mime'], 'image/') === 0) continue; ?>
            <a class="file-chip" href="attachment.php?id=<?= (int)$a['id'] ?>">
                <span class="file-ext"><?= e(strtoupper(pathinfo($a['original_name'], PATHINFO_EXTENSION))) ?></span>
                <span class="file-name"><?= e($a['original_name']) ?></span>
                <span class="file-size"><?= e(attachment_size_label($a['size'])) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($can_handle && count($attachments) < ATTACH_MAX_FILES): ?>
    <form method="post" action="api_attach.php" enctype="multipart/form-data" class="attach-form">
        <?= csrf_field() ?>
        <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
        <input type="file" name="files[]" multiple data-attach data-max-files="<?= ATTACH_MAX_FILES - count($attachments) ?>">
        <button type="submit" class="btn-small attach-submit" hidden>Upload</button>
    </form>
    <script src="<?= e(asset('js/attach.js')) ?>"></script>
    <?php endif; ?>

    <?php if ($is_mine): ?>
    <p class="assign-row">
        <?php if ($ticket['assigned_to'] !== null): ?><button type="button" class="btn-small" id="releaseBtn">Release to queue</button><?php endif; ?>
        <?php if ($colleagues): ?>
        <select id="transferTo">
            <option value="">Transfer to...</option>
            <?php foreach ($colleagues as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <button type="button" class="btn-small" id="transferBtn">Transfer</button>
        <?php endif; ?>
    </p>
    <?php endif; ?>

    <?php if (is_staff() && $can_handle): ?>
    <div class="remote-box" id="remoteBox">
        <div class="remote-title">Remote support session</div>
        <p class="meta">Send the customer a link so you can see or control their screen. It is posted as a reply on this ticket.</p>
        <div class="remote-row">
            <select id="remoteType">
                <option value="jitsi">Free video meeting (auto link)</option>
                <option value="zoom">Zoom (paste link)</option>
                <option value="meet">Google Meet (paste link)</option>
                <option value="teams">Microsoft Teams (paste link)</option>
                <option value="quickassist">Windows Quick Assist (enter code)</option>
                <option value="other">Other link (paste)</option>
            </select>
            <input type="text" id="remoteValue" placeholder="" autocomplete="off">
            <button type="button" id="remoteBtn" class="btn-small">Send to customer</button>
        </div>
        <div class="field-error" id="remoteError"></div>
    </div>
    <?php endif; ?>
</div>

<?php $stars = fn($n) => str_repeat('&#9733;', (int)$n) . str_repeat('&#9734;', 5 - (int)$n); ?>
<?php if ($is_owner && in_array($ticket['status'], ['resolved', 'closed'], true)): ?>
<div class="card">
    <?php if ($ticket['rating'] !== null): ?>
        <strong>Your rating:</strong> <span class="stars-static"><?= $stars($ticket['rating']) ?></span>
    <?php else: ?>
        <form method="post" action="api_rate.php">
            <?= csrf_field() ?>
            <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
            <strong>How was the help you got?</strong>
            <div class="star-input">
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <input type="radio" id="star<?= $i ?>" name="rating" value="<?= $i ?>" required><label for="star<?= $i ?>" title="<?= $i ?> out of 5">&#9733;</label>
                <?php endfor; ?>
            </div>
            <button type="submit" class="btn-small">Send rating</button>
        </form>
    <?php endif; ?>
</div>
<?php elseif (is_staff() && $ticket['rating'] !== null): ?>
<div class="card"><strong>Student rating:</strong> <span class="stars-static"><?= $stars($ticket['rating']) ?></span></div>
<?php endif; ?>

<h2>Replies</h2>
<div id="replies">
    <?php foreach ($replies as $r): ?>
        <div class="reply <?= $r['role'] !== 'student' ? 'staff-reply' : '' ?>">
            <div class="who-line"><?= e($r['name']) ?><?= $r['role'] === 'staff' ? ' (IT staff)' : ($r['role'] === 'manager' ? ' (Manager)' : '') ?> &middot; <?= e($r['created_at']) ?></div>
            <p><?= linkify($r['message']) ?></p>
        </div>
    <?php endforeach; ?>
    <?php if (!$replies): ?><p class="meta" id="noReplies">No replies yet.</p><?php endif; ?>
</div>

<?php if ($can_handle): ?>
<div class="card">
    <form id="replyForm">
        <label for="message">Add a reply</label>
        <textarea id="message" maxlength="5000"></textarea>
        <div class="field-error" id="replyError"></div>
        <p><button type="submit">Send reply</button></p>
    </form>
</div>
<?php endif; ?>
<script src="<?= e(asset('js/ticket.js')) ?>"></script>
<?php include 'footer.php'; ?>
