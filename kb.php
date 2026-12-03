<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

$articles = $pdo->query("SELECT id, title FROM kb_articles ORDER BY created_at DESC")->fetchAll();

$page_title = 'Help Articles';
include 'header.php';
?>
<h1>Help articles</h1>
<p class="meta">Try searching here before opening a ticket. You might find the answer faster.</p>

<?php if (is_staff()): ?>
    <p><a class="btn" href="kb_edit.php">Write a new article</a></p>
<?php endif; ?>

<input type="search" id="kbSearch" placeholder="Search articles (Wi-Fi, password, printer...)">

<div class="card" style="margin-top:16px">
    <ul class="kb-list" id="kbList">
        <?php foreach ($articles as $a): ?>
            <li><a href="kb_article.php?id=<?= (int)$a['id'] ?>"><?= e($a['title']) ?></a></li>
        <?php endforeach; ?>
        <?php if (!$articles): ?><li class="meta">No articles yet.</li><?php endif; ?>
    </ul>
</div>
<script src="<?= e(asset('js/kb.js')) ?>"></script>
<?php include 'footer.php'; ?>
