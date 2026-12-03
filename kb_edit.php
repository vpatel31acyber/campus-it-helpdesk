<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

// Only staff can write articles - checked on the server
if (!is_staff()) {
    http_response_code(403);
    die('Staff only.');
}

$errors = [];
$title = '';
$body = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $title = trim($_POST['title'] ?? '');
        $body  = trim($_POST['body'] ?? '');
        if ($title === '' || strlen($title) > 150) {
            $errors[] = 'Title is required (150 characters max).';
        }
        if ($body === '' || strlen($body) > 10000) {
            $errors[] = 'Article text is required (10000 characters max).';
        }
        if (!$errors) {
            $stmt = $pdo->prepare("INSERT INTO kb_articles (title, body, author_id) VALUES (?, ?, ?)");
            $stmt->execute([$title, $body, $_SESSION['user_id']]);
            $new_id = (int)$pdo->lastInsertId();
            log_activity($pdo, $_SESSION['user_id'], 'Published help article #' . $new_id);
            header('Location: kb_article.php?id=' . $new_id);
            exit;
        }
    }
}

$page_title = 'New Article';
include 'header.php';
?>
<div class="card">
    <h1>New help article</h1>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>
    <form method="post" action="kb_edit.php">
        <?= csrf_field() ?>
        <label for="title">Title</label>
        <input type="text" id="title" name="title" maxlength="150" value="<?= e($title) ?>">
        <label for="body">Article text</label>
        <textarea id="body" name="body" style="min-height:220px" maxlength="10000"><?= e($body) ?></textarea>
        <p><button type="submit">Publish</button></p>
    </form>
</div>
<?php include 'footer.php'; ?>
