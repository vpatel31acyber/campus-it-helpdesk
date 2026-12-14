<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/attachments.php';

// Students must verify their email (on the profile page) before they can open tickets
if (!is_staff()) {
    $stmt = $pdo->prepare("SELECT email_verified FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    if (!(int)$stmt->fetchColumn()) {
        header('Location: profile.php?verify=1');
        exit;
    }
}

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY (name = 'Other'), name")->fetchAll();
$errors = [];
$subject = '';
$description = '';
$category_id = 0;
$priority = 'normal';
$priorities = ['low', 'normal', 'urgent'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (upload_too_big()) {
        $errors[] = 'Those files are too big together. Keep each file under 10 MB and send a few at a time.';
    } elseif (!csrf_ok()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $subject     = trim($_POST['subject'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category_id = (int)($_POST['category_id'] ?? 0);
        $priority    = $_POST['priority'] ?? 'normal';

        // Server-side validation (the JS check is only for convenience)
        if ($subject === '' || strlen($subject) > 150) {
            $errors[] = 'Subject is required (150 characters max).';
        }
        if ($description === '' || strlen($description) > 5000) {
            $errors[] = 'Description is required (5000 characters max).';
        }
        $files = attachment_list('files');
        $shot_error = attachment_errors($files, 0);
        if ($shot_error !== '') {
            $errors[] = $shot_error;
        }
        if (!in_array($priority, $priorities, true)) {
            $errors[] = 'Invalid priority.';
        }
        // Make sure the category really exists
        $valid_category = false;
        foreach ($categories as $c) {
            if ((int)$c['id'] === $category_id) { $valid_category = true; }
        }
        if (!$valid_category) {
            $errors[] = 'Please choose a category.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare(
                "INSERT INTO tickets (user_id, category_id, subject, description, priority) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$_SESSION['user_id'], $category_id, $subject, $description, $priority]);
            $new_id = (int)$pdo->lastInsertId();
            save_attachments($pdo, $new_id, $_SESSION['user_id'], $files);
            log_activity($pdo, $_SESSION['user_id'], 'Created ticket #' . $new_id . ' (' . $priority . ')');

            // Queue position = how many tickets are still waiting (open) and were opened before this one, plus itself
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE status = 'open' AND id <= ?");
            $stmt->execute([$new_id]);
            $_SESSION['ticket_received'] = ['id' => $new_id, 'queue' => (int)$stmt->fetchColumn()];

            // Confirmation email through Brevo. Does nothing if the email service is not set up.
            $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $to = $stmt->fetchColumn();
            if ($to) {
                $body = "We received your ticket.\r\n\r\nTicket number: #" . $new_id . "\r\nPosition in queue: " . $_SESSION['ticket_received']['queue'] . "\r\nSubject: " . $subject . "\r\n\r\nCampus IT Help Desk";
                send_email($to, 'Ticket #' . $new_id . ' received', $body);
            }
            header('Location: ticket.php?id=' . $new_id);
            exit;
        }
    }
}

$page_title = 'New Ticket';
include 'header.php';
?>
<div class="card">
    <h1>Submit a ticket</h1>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>
    <form method="post" action="new_ticket.php" id="ticketForm" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id">
            <option value="0">-- choose --</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $category_id === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="field-error" id="err-category"></div>

        <label for="priority">Priority</label>
        <select id="priority" name="priority">
            <option value="low" <?= $priority === 'low' ? 'selected' : '' ?>>Low</option>
            <option value="normal" <?= $priority === 'normal' ? 'selected' : '' ?>>Normal</option>
            <option value="urgent" <?= $priority === 'urgent' ? 'selected' : '' ?>>Urgent</option>
        </select>

        <label for="subject">Subject</label>
        <input type="text" id="subject" name="subject" maxlength="150" value="<?= e($subject) ?>">
        <div class="meta char-count" id="count-subject"></div>
        <div class="field-error" id="err-subject"></div>

        <label for="description">What's going on?</label>
        <textarea id="description" name="description" maxlength="5000"><?= e($description) ?></textarea>
        <div class="meta char-count" id="count-description"></div>
        <div class="field-error" id="err-description"></div>

        <label for="files">Attachments (optional)</label>
        <input type="file" id="files" name="files[]" multiple data-attach>
        <p class="meta">Screenshots, PDF, Word, Excel, PowerPoint, text, CSV or ZIP. Up to 10 files, 10 MB each.</p>

        <p><button type="submit">Submit ticket</button></p>
    </form>
</div>
<script src="<?= e(asset('js/attach.js')) ?>"></script>
<script src="<?= e(asset('js/new_ticket.js')) ?>"></script>
<?php include 'footer.php'; ?>
