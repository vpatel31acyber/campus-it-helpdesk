<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if (!is_staff()) {
    http_response_code(403);
    die('Staff only.');
}

// Staff clicks "Create link": make a random one-time token, store only its hash
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (csrf_ok()) {
        $id = (int)($_POST['id'] ?? 0);
        $token = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare(
            "UPDATE password_resets SET token_hash = ?, status = 'issued', expires_at = (NOW() + INTERVAL 1 HOUR)
             WHERE id = ? AND status <> 'used'"
        );
        $stmt->execute([hash('sha256', $token), $id]);
        if ($stmt->rowCount() > 0) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
            $_SESSION['reset_link'] = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir . '/reset_password.php?token=' . $token;
            log_activity($pdo, (int)$_SESSION['user_id'], 'Created a password reset link (request #' . $id . ')');
        }
    }
    header('Location: resets.php');
    exit;
}

// show the link only once, right after it was created
$link = $_SESSION['reset_link'] ?? '';
unset($_SESSION['reset_link']);

$rows = $pdo->query(
    "SELECT r.id, r.status, r.created_at, r.expires_at, (r.status = 'issued' AND r.expires_at < NOW()) AS is_expired,
            u.name, u.email
     FROM password_resets r JOIN users u ON u.id = r.user_id
     ORDER BY r.id DESC LIMIT 30"
)->fetchAll();

// work out what to show for each row
$waiting = 0;
foreach ($rows as &$r) {
    if ($r['status'] === 'used')        { $r['label'] = 'Used';    $r['cls'] = 'rs-used'; }
    elseif ($r['is_expired'])           { $r['label'] = 'Expired'; $r['cls'] = 'rs-expired'; }
    elseif ($r['status'] === 'issued')  { $r['label'] = 'Link sent'; $r['cls'] = 'rs-issued'; }
    else                                { $r['label'] = 'Waiting'; $r['cls'] = 'rs-waiting'; }
    if ($r['status'] !== 'used') { $waiting++; }
}
unset($r);

$page_title = 'Password resets';
include 'header.php';
?>
<div class="page-head">
    <div>
        <h1>Password reset requests</h1>
        <p class="meta">Check that the person is really who they say, then create a one-time link (valid 1 hour) and give it to them.</p>
    </div>
    <div class="stat"><strong><?= (int)$waiting ?></strong><span>need attention</span></div>
</div>

<?php if ($link): ?>
    <div class="card link-card">
        <div class="link-title">Reset link created <span class="meta">(shown only once, copy it now)</span></div>
        <div class="copy-row">
            <input type="text" id="resetLink" readonly value="<?= e($link) ?>" onclick="this.select()">
            <button type="button" id="copyLink">Copy</button>
        </div>
    </div>
<?php endif; ?>

<?php if (!$rows): ?>
    <div class="card empty-state">No reset requests yet.</div>
<?php else: ?>
    <?php if ($waiting === 0): ?>
        <div class="card empty-state">All caught up. There are no pending requests.</div>
    <?php endif; ?>
<div class="table-wrap">
<table class="resets-table">
    <tr><th>Requested</th><th>Name</th><th>Email</th><th>Status</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td class="nowrap"><?= e($r['created_at']) ?></td>
        <td><?= e($r['name']) ?></td>
        <td><?= e($r['email']) ?></td>
        <td><span class="badge <?= e($r['cls']) ?>"><?= e($r['label']) ?></span></td>
        <td class="right">
            <?php if ($r['status'] !== 'used'): ?>
            <form method="post" action="resets.php">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="btn-small"><?= $r['status'] === 'issued' ? 'New link' : 'Create link' ?></button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
</div>
<?php endif; ?>
<script>
(function () {
    var b = document.getElementById('copyLink');
    if (!b) { return; }
    b.addEventListener('click', function () {
        var f = document.getElementById('resetLink');
        f.select();
        try { navigator.clipboard.writeText(f.value); } catch (err) { document.execCommand('copy'); }
        b.textContent = 'Copied';
    });
})();
</script>
<?php include 'footer.php'; ?>
