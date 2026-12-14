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

// work limit: 40 hours per week (Monday to Sunday), counted by the day the shift started
const WEEK_LIMIT_MIN = 2400;

function week_mins($pdo, $user_id, $ts, $skip_id = 0) {
    $start = date('Y-m-d 00:00:00', strtotime('monday this week', $ts));
    $end   = date('Y-m-d 00:00:00', strtotime('+7 days', strtotime($start)));
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, clock_in, clock_out)), 0) FROM time_entries
         WHERE user_id = ? AND clock_out IS NOT NULL AND id <> ? AND clock_in >= ? AND clock_in < ?"
    );
    $stmt->execute([$user_id, $skip_id, $start, $end]);
    return (int)$stmt->fetchColumn();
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
        } elseif (week_mins($pdo, $uid, time()) >= WEEK_LIMIT_MIN) {
            $error = 'You have reached the 40 hour limit for this week. You can clock in again on Monday.';
        } else {
            $pdo->prepare("INSERT INTO time_entries (user_id, clock_in) VALUES (?, ?)")->execute([$uid, date('Y-m-d H:i:s')]);
            log_activity($pdo, $uid, 'Clocked in');
            $_SESSION['tc_notice'] = 'Clocked in at ' . date('g:i A') . '.';
            header('Location: timeclock.php');
            exit;
        }
    } elseif ($action === 'out') {
        $stmt = $pdo->prepare("SELECT id, clock_in FROM time_entries WHERE user_id = ? AND clock_out IS NULL ORDER BY id DESC LIMIT 1");
        $stmt->execute([$uid]);
        $cur = $stmt->fetch();
        if ($cur) {
            $out_ts = time();
            $left = max(0, WEEK_LIMIT_MIN - week_mins($pdo, $uid, strtotime($cur['clock_in'])));
            $capped = false;
            if (($out_ts - strtotime($cur['clock_in'])) / 60 > $left) {   // would go past 40 hours
                $out_ts = strtotime($cur['clock_in']) + $left * 60;
                $capped = true;
            }
            $pdo->prepare("UPDATE time_entries SET clock_out = ? WHERE id = ?")->execute([date('Y-m-d H:i:s', $out_ts), $cur['id']]);
            log_activity($pdo, $uid, $capped ? 'Clocked out (stopped at the 40 hour weekly limit)' : 'Clocked out');
            $_SESSION['tc_notice'] = $capped
                ? 'Clocked out. Your time was stopped at ' . date('g:i A', $out_ts) . ' because 40 hours a week is the limit.'
                : 'Clocked out at ' . date('g:i A') . '.';
        }
        header('Location: timeclock.php');
        exit;
    } elseif ($action === 'edit') {
        $entry_id = (int)($_POST['entry_id'] ?? 0);
        $new_in   = parse_dt($_POST['clock_in'] ?? '');
        $new_out  = parse_dt($_POST['clock_out'] ?? '');
        $remark   = trim($_POST['remark'] ?? '');

        // staff can only change their own entries; a manager can change anyone's
        if (is_manager()) {
            $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ?");
            $stmt->execute([$entry_id]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ? AND user_id = ?");
            $stmt->execute([$entry_id, $uid]);
        }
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
        } elseif ($new_out !== null
                  && week_mins($pdo, (int)$old['user_id'], strtotime($new_in), $entry_id) + (int)round((strtotime($new_out) - strtotime($new_in)) / 60) > WEEK_LIMIT_MIN) {
            $error = 'That would make more than 40 hours in one week, which is the limit for employees.';
        } elseif (strlen($remark) < 5) {
            $error = 'Please write a remark (at least 5 characters) explaining why you are changing the time.';
        } elseif (strlen($remark) > 255) {
            $error = 'Remark is too long (255 characters max).';
        } else {
            // when a manager changes someone else's time, the history says who did it
            if ((int)$old['user_id'] !== $uid) {
                $remark = substr('[Changed by manager ' . ($_SESSION['name'] ?? '') . '] ' . $remark, 0, 255);
            }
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

$stmt = $pdo->prepare("SELECT * FROM time_entries WHERE user_id = ? ORDER BY clock_in DESC LIMIT 10");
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
$edit_owner = '';
if (is_manager() && $edit_id > 0 && !$edit) {
    $stmt = $pdo->prepare("SELECT e.*, u.name AS owner_name FROM time_entries e JOIN users u ON u.id = e.user_id WHERE e.id = ?");
    $stmt->execute([$edit_id]);
    $found = $stmt->fetch();
    if ($found) { $edit = $found; $edit_owner = $found['owner_name']; }
}

// edit history for the shown entries
$history = [];
if ($entries) {
    $ids = array_map(fn($x) => (int)$x['id'], $entries);
    $rows = $pdo->query("SELECT * FROM time_edits WHERE entry_id IN (" . implode(',', $ids) . ") ORDER BY id DESC")->fetchAll();
    foreach ($rows as $r) { $history[$r['entry_id']][] = $r; }
}

// manager only: every staff account, who is clocked in right now, and everyone's recent entries (view only)
$team = []; $team_entries = []; $team_edits = [];
if (is_manager()) {
    $week_start = date('Y-m-d 00:00:00', strtotime('monday this week'));
    $stmt = $pdo->prepare(
        "SELECT u.id, u.name, u.email, u.role, u.email_verified, u.created_at,
                (SELECT e.clock_in FROM time_entries e WHERE e.user_id = u.id AND e.clock_out IS NULL ORDER BY e.id DESC LIMIT 1) AS open_in,
                (SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, e.clock_in, e.clock_out)), 0) FROM time_entries e
                  WHERE e.user_id = u.id AND e.clock_out IS NOT NULL AND e.clock_in >= ?) AS week_mins
         FROM users u WHERE u.role IN ('staff', 'manager') ORDER BY FIELD(u.role, 'manager', 'staff'), u.name"
    );
    $stmt->execute([$week_start]);
    $team = $stmt->fetchAll();
    $team_entries = $pdo->query(
        "SELECT e.id, e.clock_in, e.clock_out, u.name FROM time_entries e JOIN users u ON u.id = e.user_id
         ORDER BY e.clock_in DESC LIMIT 40"
    )->fetchAll();
    if ($team_entries) {
        $tids = array_map(fn($x) => (int)$x['id'], $team_entries);
        foreach ($pdo->query("SELECT * FROM time_edits WHERE entry_id IN (" . implode(',', $tids) . ") ORDER BY id DESC")->fetchAll() as $r) {
            $team_edits[$r['entry_id']][] = $r;
        }
    }
}
$my_week = week_mins($pdo, $uid, time());
function mins_label($m) { $m = (int)$m; return floor($m / 60) . 'h ' . ($m % 60) . 'm'; }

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
<p><a href="timecalendar.php">Hours calendar</a></p>
<?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="card">
    <p class="meta">This week: <strong><?= e(mins_label($my_week)) ?></strong> of 40h
        (<?= e(mins_label(max(0, WEEK_LIMIT_MIN - $my_week))) ?> left). Employees can work at most 40 hours a week.</p>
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

<?php if (is_manager()): ?>
<h2>Staff accounts</h2>
<p><a class="btn" href="teamhours.php">Weekly hours and all activity</a></p>
<p class="meta">Open Weekly hours to see every shift, pick dates, and change anyone's times. Every change keeps the old times and a remark.</p>
<div class="table-wrap">
<table>
    <tr><th>Name</th><th>Email</th><th>Role</th><th>Right now</th><th>This week</th></tr>
    <?php foreach ($team as $m): ?>
    <tr>
        <td><?= e($m['name']) ?></td>
        <td><?= e($m['email']) ?></td>
        <td><?= e($m['role'] === 'manager' ? 'Manager' : 'IT staff') ?></td>
        <td><?= $m['open_in'] ? 'Clocked in since ' . e(fmt($m['open_in'])) : 'Clocked out' ?></td>
        <td><?= e(mins_label($m['week_mins'])) ?> / 40h<?= (int)$m['week_mins'] >= WEEK_LIMIT_MIN ? ' (limit reached)' : '' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
</div>

<?php endif; ?>

<?php if ($edit): ?>
<div class="card">
    <h2>Change time for entry #<?= (int)$edit['id'] ?><?= $edit_owner !== '' ? ' (' . e($edit_owner) . ')' : '' ?></h2>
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

<h2>My last 10 entries</h2>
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
