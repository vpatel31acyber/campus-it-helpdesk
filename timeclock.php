<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if (!is_staff()) {
    http_response_code(403);
    die('Staff only.');
}

date_default_timezone_set('America/Los_Angeles');   // campus time, used for every clock time on this page
$uid = (int)$_SESSION['user_id'];
$error = '';
$notice = $_SESSION['tc_notice'] ?? '';
unset($_SESSION['tc_notice']);

// datetime-local gives "2026-11-26T09:30", the database wants "2026-11-26 09:30:00"
function parse_dt($s) {
    $s = trim((string)$s);
    if ($s === '') return null;
    $t = strtotime(str_replace('T', ' ', $s));
    return $t === false ? false : date('Y-m-d H:i:s', $t);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($action === 'in') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM time_entries WHERE user_id = ? AND clock_out IS NULL");
        $stmt->execute([$uid]);
        if ((int)$stmt->fetchColumn() > 0) {
            $error = 'You are already clocked in.';
        } else {
            $pdo->prepare("INSERT INTO time_entries (user_id, clock_in) VALUES (?, ?)")->execute([$uid, date('Y-m-d H:i:s')]);
            log_activity($pdo, $uid, 'Clocked in');
            $_SESSION['tc_notice'] = 'Clocked in at ' . date('g:i A') . '.';
            header('Location: timeclock.php');
            exit;
        }
    } elseif ($action === 'out') {
        $stmt = $pdo->prepare("UPDATE time_entries SET clock_out = ? WHERE user_id = ? AND clock_out IS NULL");
        $stmt->execute([date('Y-m-d H:i:s'), $uid]);
        if ($stmt->rowCount() > 0) {
            log_activity($pdo, $uid, 'Clocked out');
            $_SESSION['tc_notice'] = 'Clocked out at ' . date('g:i A') . '.';
        }
        header('Location: timeclock.php');
        exit;
    } elseif ($action === 'edit') {
        $entry_id = (int)($_POST['entry_id'] ?? 0);
        $new_in   = parse_dt($_POST['clock_in'] ?? '');
        $new_out  = parse_dt($_POST['clock_out'] ?? '');
        $remark   = trim($_POST['remark'] ?? '');

        // staff can only change their own entries
        $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ? AND user_id = ?");
        $stmt->execute([$entry_id, $uid]);
        $old = $stmt->fetch();

        if (!$old) {
            $error = 'Entry not found.';
        } elseif (!$new_in) {
            $error = 'Please enter a valid clock in time.';
        } elseif ($new_out === false) {
            $error = 'Clock out time is not valid.';
        } elseif ($new_out !== null && $new_out <= $new_in) {
            $error = 'Clock out must be after clock in.';
        } elseif ($new_in > date('Y-m-d H:i:s') || ($new_out !== null && $new_out > date('Y-m-d H:i:s'))) {
            $error = 'Times cannot be in the future.';
        } elseif (strlen($remark) < 5) {
            $error = 'Please write a remark (at least 5 characters) explaining why you are changing the time.';
        } elseif (strlen($remark) > 255) {
            $error = 'Remark is too long (255 characters max).';
        } else {
            $pdo->prepare("UPDATE time_entries SET clock_in = ?, clock_out = ? WHERE id = ?")->execute([$new_in, $new_out, $entry_id]);
            $pdo->prepare(
                "INSERT INTO time_edits (entry_id, old_in, old_out, new_in, new_out, remark) VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([$entry_id, $old['clock_in'], $old['clock_out'], $new_in, $new_out, $remark]);
            log_activity($pdo, $uid, 'Edited time entry #' . $entry_id . ': ' . $remark);
            $_SESSION['tc_notice'] = 'Time updated. Your remark was saved.';
            header('Location: timeclock.php');
            exit;
        }
        $_GET['edit'] = $entry_id;   // show the form again with the error
    }
}

$stmt = $pdo->prepare("SELECT * FROM time_entries WHERE user_id = ? ORDER BY clock_in DESC LIMIT 30");
$stmt->execute([$uid]);
$entries = $stmt->fetchAll();

$open = false;
foreach ($entries as $en) {
    if ($en['clock_out'] === null) { $open = $en; break; }
}

$edit_id = (int)($_GET['edit'] ?? 0);
$edit = null;
foreach ($entries as $en) {
    if ((int)$en['id'] === $edit_id) { $edit = $en; }
}

// edit history for the shown entries
$history = [];
if ($entries) {
    $ids = array_map(fn($x) => (int)$x['id'], $entries);
    $rows = $pdo->query("SELECT * FROM time_edits WHERE entry_id IN (" . implode(',', $ids) . ") ORDER BY id DESC")->fetchAll();
    foreach ($rows as $r) { $history[$r['entry_id']][] = $r; }
}

function hours($in, $out) {
    if ($out === null) return '-';
    $mins = (int)round((strtotime($out) - strtotime($in)) / 60);
    return floor($mins / 60) . 'h ' . ($mins % 60) . 'm';
}
function fmt($d) { return $d ? date('M j, g:i A', strtotime($d)) : '-'; }
function inp($d) { return $d ? date('Y-m-d\TH:i', strtotime($d)) : ''; }

$page_title = 'Time Clock';
include 'header.php';
?>
<h1>Time clock</h1>
<?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="card">
    <?php if ($open): ?>
        <p>You clocked in at <strong><?= e(fmt($open['clock_in'])) ?></strong>.</p>
        <form method="post" action="timeclock.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="out">
            <button type="submit">Clock out</button>
        </form>
    <?php else: ?>
        <p>You are not clocked in.</p>
        <form method="post" action="timeclock.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="in">
            <button type="submit">Clock in</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($edit): ?>
<div class="card">
    <h2>Change time for entry #<?= (int)$edit['id'] ?></h2>
    <p class="meta">A remark is required. The old times and your reason are kept in the history.</p>
    <form method="post" action="timeclock.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="entry_id" value="<?= (int)$edit['id'] ?>">
        <div class="two-col">
            <div>
                <label for="clock_in">Clock in</label>
                <input type="datetime-local" id="clock_in" name="clock_in" value="<?= e(inp($_POST['clock_in'] ?? $edit['clock_in'])) ?>" required>
            </div>
            <div>
                <label for="clock_out">Clock out</label>
                <input type="datetime-local" id="clock_out" name="clock_out" value="<?= e(inp($_POST['clock_out'] ?? $edit['clock_out'])) ?>">
            </div>
        </div>
        <label for="remark">Remark (why are you changing it?)</label>
        <textarea id="remark" name="remark" rows="3" maxlength="255" required><?= e($_POST['remark'] ?? '') ?></textarea>
        <p><button type="submit">Save change</button> <a href="timeclock.php">Cancel</a></p>
    </form>
</div>
<?php endif; ?>

<h2>My recent entries</h2>
<?php if (!$entries): ?>
    <div class="card">No time entries yet.</div>
<?php else: ?>
<div class="table-wrap">
<table>
    <tr><th>Clock in</th><th>Clock out</th><th>Total</th><th></th></tr>
    <?php foreach ($entries as $en): ?>
    <tr>
        <td><?= e(fmt($en['clock_in'])) ?></td>
        <td><?= e($en['clock_out'] ? fmt($en['clock_out']) : 'still clocked in') ?></td>
        <td><?= e(hours($en['clock_in'], $en['clock_out'])) ?></td>
        <td><a href="timeclock.php?edit=<?= (int)$en['id'] ?>">Change time</a></td>
    </tr>
    <?php foreach ($history[$en['id']] ?? [] as $h): ?>
    <tr>
        <td colspan="4" class="meta">
            Changed on <?= e(fmt($h['created_at'])) ?>:
            <?= e(fmt($h['old_in'])) ?> &ndash; <?= e(fmt($h['old_out'])) ?>
            &rarr; <?= e(fmt($h['new_in'])) ?> &ndash; <?= e(fmt($h['new_out'])) ?>.
            Remark: <?= e($h['remark']) ?>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php endforeach; ?>
</table>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
