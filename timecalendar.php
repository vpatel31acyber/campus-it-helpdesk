<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if (!is_staff()) {
    http_response_code(403);
    die('Staff only.');
}

date_default_timezone_set('America/Los_Angeles');
$uid = (int)$_SESSION['user_id'];
$manager = is_manager();

// month shown, ?m=2026-12
$m = $_GET['m'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) $m = date('Y-m');
$first = strtotime($m . '-01');
$prev = date('Y-m', strtotime('-1 month', $first));
$next = date('Y-m', strtotime('+1 month', $first));
$days_in = (int)date('t', $first);

// calendar starts on the Monday of the first week and ends on the Sunday of the last week
$grid_start = strtotime('monday this week', $first);
$last = strtotime($m . '-' . $days_in);
$grid_end = strtotime('sunday this week', $last);

$from = date('Y-m-d 00:00:00', $grid_start);
$to   = date('Y-m-d 00:00:00', strtotime('+1 day', $grid_end));

if ($manager) {
    $stmt = $pdo->prepare(
        "SELECT e.user_id, e.clock_in, e.clock_out, u.name FROM time_entries e JOIN users u ON u.id = e.user_id
         WHERE e.clock_in >= ? AND e.clock_in < ? ORDER BY e.clock_in"
    );
    $stmt->execute([$from, $to]);
} else {
    $stmt = $pdo->prepare(
        "SELECT e.user_id, e.clock_in, e.clock_out, u.name FROM time_entries e JOIN users u ON u.id = e.user_id
         WHERE e.user_id = ? AND e.clock_in >= ? AND e.clock_in < ? ORDER BY e.clock_in"
    );
    $stmt->execute([$uid, $from, $to]);
}

$day = [];     // [date][user_id] => minutes
$names = [];
$month_total = [];
foreach ($stmt->fetchAll() as $r) {
    $end = $r['clock_out'] ?? date('Y-m-d H:i:s');
    $mins = max(0, (int)round((strtotime($end) - strtotime($r['clock_in'])) / 60));
    $d = substr($r['clock_in'], 0, 10);
    $day[$d][$r['user_id']] = ($day[$d][$r['user_id']] ?? 0) + $mins;
    $names[$r['user_id']] = $r['name'];
    if (substr($d, 0, 7) === $m) {
        $month_total[$r['user_id']] = ($month_total[$r['user_id']] ?? 0) + $mins;
    }
}
function lab($mins) { $mins = (int)$mins; return floor($mins / 60) . 'h ' . str_pad($mins % 60, 2, '0', STR_PAD_LEFT) . 'm'; }

$page_title = 'Hours calendar';
include 'header.php';
?>
<style>
.cal { width: 100%; border-collapse: collapse; table-layout: fixed; }
.cal th, .cal td { border: 1px solid var(--line); vertical-align: top; padding: 4px 6px; font-size: .85rem; }
.cal td { height: 90px; }
.cal .num { font-weight: bold; color: var(--muted); }
.cal .out { background: var(--soft); color: var(--muted); }
.cal .today { outline: 2px solid var(--red); outline-offset: -2px; }
.cal .p { display: block; margin-top: 2px; }
.cal .wk { background: var(--soft); }
.cal .over { color: var(--red); font-weight: bold; }
.cal-nav { display: flex; gap: 12px; align-items: center; margin-bottom: 10px; }
@media (max-width: 800px) { .cal-wrap { overflow-x: auto; } .cal { min-width: 760px; } }
</style>
<h1>Hours calendar</h1>
<p class="meta"><?= $manager ? 'Hours worked by every employee, day by day.' : 'Your hours, day by day.' ?> The limit is 40 hours a week (Monday to Sunday). <a href="timeclock.php">Back to time clock</a><?= $manager ? ' &middot; <a href="teamhours.php">Weekly hours and all activity</a>' : '' ?></p>

<div class="cal-nav">
    <a href="timecalendar.php?m=<?= e($prev) ?>">&larr; <?= e(date('M Y', strtotime($prev . '-01'))) ?></a>
    <strong><?= e(date('F Y', $first)) ?></strong>
    <a href="timecalendar.php?m=<?= e($next) ?>"><?= e(date('M Y', strtotime($next . '-01'))) ?> &rarr;</a>
</div>

<div class="cal-wrap">
<table class="cal">
    <tr><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th><th>Sun</th><th>Week total</th></tr>
    <?php for ($w = $grid_start; $w <= $grid_end; $w = strtotime('+7 days', $w)): ?>
    <?php $week = []; ?>
    <tr>
        <?php for ($i = 0; $i < 7; $i++):
            $t = strtotime("+$i days", $w);
            $d = date('Y-m-d', $t);
            $in_month = date('Y-m', $t) === $m;
            foreach ($day[$d] ?? [] as $u => $mins) { $week[$u] = ($week[$u] ?? 0) + $mins; }
        ?>
        <td class="<?= $in_month ? '' : 'out' ?><?= $d === date('Y-m-d') ? ' today' : '' ?>">
            <span class="num"><?= (int)date('j', $t) ?></span>
            <?php foreach ($day[$d] ?? [] as $u => $mins): ?>
                <span class="p"><?= e($names[$u]) ?>: <?= e(lab($mins)) ?></span>
            <?php endforeach; ?>
        </td>
        <?php endfor; ?>
        <td class="wk">
            <?php foreach ($week as $u => $mins): ?>
                <span class="p <?= $mins > 2400 ? 'over' : '' ?>"><?= e($names[$u]) ?>: <?= e(lab($mins)) ?> / 40h</span>
            <?php endforeach; ?>
        </td>
    </tr>
    <?php endfor; ?>
</table>
</div>

<h2>Month totals</h2>
<?php if (!$month_total): ?>
    <div class="card">No hours in <?= e(date('F Y', $first)) ?>.</div>
<?php else: ?>
<div class="table-wrap">
<table>
    <tr><th>Name</th><th>Hours in <?= e(date('F', $first)) ?></th></tr>
    <?php arsort($month_total); foreach ($month_total as $u => $mins): ?>
    <tr><td><?= e($names[$u]) ?></td><td><?= e(lab($mins)) ?></td></tr>
    <?php endforeach; ?>
</table>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
