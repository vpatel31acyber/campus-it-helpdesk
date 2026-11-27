<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$errors = [];
$subject = '';
$description = '';
$category_id = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $subject     = trim($_POST['subject'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category_id = (int)($_POST['category_id'] ?? 0);

        // Server-side validation (the JS check is only for convenience)
        if ($subject === '' || strlen($subject) > 150) {
            $errors[] = 'Subject is required (150 characters max).';
        }
        if ($description === '' || strlen($description) > 5000) {
            $errors[] = 'Description is required (5000 characters max).';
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
                "INSERT INTO tickets (user_id, category_id, subject, description) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$_SESSION['user_id'], $category_id, $subject, $description]);
            header('Location: ticket.php?id=' . (int)$pdo->lastInsertId());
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
    <form method="post" action="new_ticket.php" id="ticketForm" novalidate>
        <?= csrf_field() ?>
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id">
            <option value="0">-- choose --</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $category_id === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="field-error" id="err-category"></div>

        <label for="subject">Subject</label>
        <input type="text" id="subject" name="subject" maxlength="150" value="<?= e($subject) ?>">
        <div class="field-error" id="err-subject"></div>

        <label for="description">What's going on?</label>
        <textarea id="description" name="description" maxlength="5000"><?= e($description) ?></textarea>
        <div class="field-error" id="err-description"></div>

        <p><button type="submit">Submit ticket</button></p>
    </form>
</div>
<script src="js/new_ticket.js"></script>
<?php include 'footer.php'; ?>
