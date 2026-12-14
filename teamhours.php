<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if (!is_manager()) {
    http_response_code(403);
    die('Managers only.');
}

date_default_timezone_set('America/Los_Angeles');
const LIMIT = 2400;

function lab($mins) { $mins = (int)$mins; return floor($mins / 60) . 'h ' . str_pad($mins % 60, 2, '0', STR_PAD_LEFT) . 'm'; }
function valid_date($s) { return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) !== false; }

// date range: ?from=YYYY-MM-DD&to=YYYY-MM-DD (default is the current week)
$today = strtotime(date('Y-m-d'));
$from_ts = valid_date($_GET['from'] ?? null) ? strtotime($_GET['from']) : strtotime('monday this week', $today);
$to_ts   = valid_date($_GET['to'] ?? null)   ? strtotime($_GET['to'])   : strtotime('sunday this week', $today);
if ($to_ts < $from_ts) { $tmp = $from_ts; $from_ts = $to_ts; $to_ts = $tmp; }
if ($to_ts - $from_ts > 366 * 86400) $to_ts = strtotime('+366 days', $from_ts);
$from_s = date('Y-m-d', $from_ts);
$to_s   = date('Y-m-d', $to_ts);
$days = (int)round(($to_ts - $from_ts) / 86400) + 1;

$team = $pdo->query("SELECT id, name, role FROM users WHERE role IN ('staff','manager') ORDER BY FIELD(role,'manager','staff'), name")->fetchAll();
$names = [];
foreach ($team as $t) { $names[(int)$t['id']] = $t['name']; }
$pick = (int)($_GET['u'] ?? 0);
if ($pick && !isset($names[$pick])) $pick = 0;
$shown_team = array_values(array_filter($team, fn($t) => !$pick || (int)$t['id'] === $pick));

$stmt = $pdo->prepare("SELECT id, user_id, clock_in, clock_out FROM time_entries WHERE clock_in >= ? AND clock_in < ? ORDER BY clock_in DESC");
$stmt->execute([$from_s . ' 00:00:00', date('Y-m-d', strtotime('+1 day', $to_ts)) . ' 00:00:00']);

$now = date('Y-m-d H:i:s');
$day = []; $wk = []; $tot = []; $shifts = 0; $shift_rows = [];
foreach ($stmt->fetchAll() as $r) {
    $u = (int)$r['user_id'];
    if ($pick && $u !== $pick) continue;
    $mins = max(0, (int)round((strtotime($r['clock_out'] ?? $now) - strtotime($r['clock_in'])) / 60));
    $d = substr($r['clock_in'], 0, 10);
    $m = date('Y-m-d', strtotime('monday this week', strtotime($d)));
    $day[$u][$d] = ($day[$u][$d] ?? 0) + $mins;
    $wk[$u][$m]  = ($wk[$u][$m] ?? 0) + $mins;
    $tot[$u]     = ($tot[$u] ?? 0) + $mins;
    $shifts++;
    $shift_rows[] = ['id' => (int)$r['id'], 'u' => $u, 'in' => $r['clock_in'], 'out' => $r['clock_out'], 'mins' => $mins];
}
$grand = array_sum($tot);
$max_tot = $tot ? max($tot) : 0;

$open_rows = $pdo->query(
    "SELECT u.name, MAX(e.clock_in) AS since FROM time_entries e JOIN users u ON u.id = e.user_id
     WHERE e.clock_out IS NULL GROUP BY u.id, u.name ORDER BY since"
)->fetchAll();
$open_now = count($open_rows);

$act = $pdo->prepare(
    "SELECT a.created_at, a.action, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
     WHERE a.created_at >= ? AND a.created_at < ? AND (a.action LIKE 'Clocked%' OR a.action LIKE 'Edited time%')
     ORDER BY a.created_at DESC, a.id DESC LIMIT 400"
);
$act->execute([$from_s . ' 00:00:00', date('Y-m-d', strtotime('+1 day', $to_ts)) . ' 00:00:00']);
$activity = array_values(array_filter($act->fetchAll(), fn($a) => !$pick || ($a['name'] ?? '') === $names[$pick]));

function link_to($f, $t, $u) { return 'teamhours.php?from=' . $f . '&to=' . $t . ($u ? '&u=' . $u : ''); }
$mon_now = strtotime('monday this week', $today);
$presets = [
    'This week'    => [date('Y-m-d', $mon_now), date('Y-m-d', strtotime('+6 days', $mon_now))],
    'Last week'    => [date('Y-m-d', strtotime('-7 days', $mon_now)), date('Y-m-d', strtotime('-1 day', $mon_now))],
    'Last 30 days' => [date('Y-m-d', strtotime('-29 days', $today)), date('Y-m-d', $today)],
    'Last 2 months'=> [date('Y-m-d', strtotime('-60 days', $today)), date('Y-m-d', $today)],
];
$span = $days <= 7;
$shift_days = $days;

$page_title = 'Team hours';
include 'header.php';
?>
<style>
.th-top { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; margin-bottom: 14px; }
.th-top h1 { margin: 0; }
.th-sub { margin: 4px 0 0; }
.pills { display: flex; flex-wrap: wrap; gap: 8px; }
.pill { padding: 6px 14px; border-radius: 999px; border: 1px solid var(--line); background: var(--card); color: var(--ink); text-decoration: none; font-size: .85rem; }
.pill:hover, .pill.on { border-color: var(--red); color: var(--red); }
.pill.on { background: var(--soft); font-weight: 600; }
.filter { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px; margin-bottom: 16px; }
.filter label { display: block; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); margin-bottom: 4px; }
.filter input, .filter select { width: auto; min-width: 150px; }
.stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
.stat { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px; border-top: 3px solid var(--red); }
.stat.click { font: inherit; color: inherit; text-align: left; cursor: pointer; width: 100%; }
.stat.click:hover, .stat.click.on { border-color: var(--red); background: var(--soft); }
.hide { display: none; }
.stat b { display: block; font-size: 1.5rem; line-height: 1.2; }
.stat span { color: var(--muted); font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; }
.panel { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 6px 14px 12px; margin-bottom: 16px; overflow-x: auto; }
.panel h2 { font-size: 1rem; margin: 12px 0 8px; }
.hrs { width: 100%; border-collapse: collapse; }
.hrs th, .hrs td { padding: 9px 10px; border-bottom: 1px solid var(--line); text-align: left; white-space: nowrap; font-size: .88rem; }
.hrs th { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); font-weight: 600; }
.hrs tr:last-child td { border-bottom: 0; }
.hrs tbody tr:hover td { background: var(--soft); }
.hrs td.zero { color: var(--muted); }
.hrs td.over { color: var(--red); font-weight: 700; }
.hrs td.tot { font-weight: 700; }
.who { display: flex; align-items: center; gap: 10px; font-weight: 600; }
.av { width: 28px; height: 28px; border-radius: 50%; background: var(--red); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; flex: none; }
.badge-red { display: inline-block; background: var(--red); color: #fff; font-size: .68rem; font-weight: 700; letter-spacing: .03em; padding: 2px 8px; border-radius: 999px; margin-left: 6px; text-transform: uppercase; vertical-align: middle; }
.bar { background: var(--soft); border: 1px solid var(--line); border-radius: 6px; height: 8px; min-width: 100px; overflow: hidden; margin-top: 4px; }
.bar > span { display: block; height: 100%; background: linear-gradient(90deg, #2e9e5b, #3fc27a); }
.bar > span.full { background: linear-gradient(90deg, var(--red-dark), var(--red)); }
.act td, .act th { padding: 6px 10px; font-size: .85rem; border-bottom: 1px solid var(--line); text-align: left; }
.act th { font-size: .72rem; text-transform: uppercase; color: var(--muted); letter-spacing: .04em; }
.scroll-y { max-height: 360px; overflow-y: auto; }
</style>

<div class="th-top">
    <div>
        <h1>Team hours</h1>
        <p class="meta th-sub">Weekly hours for every employee. The limit is 40 hours a week. <a href="timeclock.php">Time clock</a> &middot; <a href="timecalendar.php">Month calendar</a></p>
    </div>
    <div class="pills">
        <?php foreach ($presets as $label => [$pf, $pt]): ?>
            <a class="pill <?= ($pf === $from_s && $pt === $to_s) ? 'on' : '' ?>" href="<?= e(link_to($pf, $pt, $pick)) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<form method="get" action="teamhours.php" class="filter">
    <div><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from_s) ?>"></div>
    <div><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to_s) ?>"></div>
    <div>
        <label for="u">Employee</label>
        <select id="u" name="u">
            <option value="0">Everyone</option>
            <?php foreach ($team as $t): ?>
                <option value="<?= (int)$t['id'] ?>" <?= $pick === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit">Show hours</button>
</form>

<div class="stats">
    <div class="stat"><b><?= e(lab($grand)) ?></b><span>Total hours</span></div>
    <button type="button" class="stat click" data-open="shiftsPanel"><b><?= (int)$shifts ?></b><span>Shifts &#9662;</span></button>
    <div class="stat"><b><?= e(lab($shown_team ? $grand / count($shown_team) : 0)) ?></b><span>Average per person</span></div>
    <button type="button" class="stat click" data-open="nowPanel"><b><?= (int)$open_now ?></b><span>Clocked in now &#9662;</span></button>
</div>

<div class="panel hide" id="nowPanel">
    <h2>Clocked in right now</h2>
    <?php if (!$open_rows): ?>
        <p class="meta">Nobody is clocked in.</p>
    <?php else: ?>
    <table class="hrs">
        <tr><th>Employee</th><th>Since</th><th>So far</th></tr>
        <?php foreach ($open_rows as $o): ?>
        <tr>
            <td><span class="who"><span class="av"><?= e(strtoupper(substr($o['name'], 0, 1))) ?></span><?= e($o['name']) ?></span></td>
            <td><?= e(date('D M j, g:i A', strtotime($o['since']))) ?></td>
            <td><?= e(lab((time() - strtotime($o['since'])) / 60)) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>

<div class="panel hide" id="shiftsPanel">
    <h2>Shifts in these dates (<?= (int)$shifts ?>)</h2>
    <?php if (!$shift_rows): ?>
        <p class="meta">No shifts in these dates.</p>
    <?php else: ?>
    <div class="scroll-y">
    <table class="hrs">
        <tr><th>Date</th><th>Employee</th><th>Time</th><th>Total</th><th></th></tr>
        <?php foreach (array_slice($shift_rows, 0, 500) as $sr): ?>
        <tr>
            <td><?= e(date('D M j', strtotime($sr['in']))) ?></td>
            <td><?= e($names[$sr['u']] ?? '?') ?></td>
            <td><?= e(date('g:i A', strtotime($sr['in']))) ?> &ndash; <?= $sr['out'] ? e(date('g:i A', strtotime($sr['out']))) : '<em>now</em>' ?></td>
            <td><?= e(lab($sr['mins'])) ?></td>
            <td><a href="timeclock.php?edit=<?= (int)$sr['id'] ?>">Change</a></td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <h2><?= e(date('M j, Y', $from_ts)) ?> &ndash; <?= e(date('M j, Y', $to_ts)) ?> (<?= (int)$days ?> day<?= $days === 1 ? '' : 's' ?>)</h2>
    <?php if ($span): ?>
    <table class="hrs">
        <thead><tr>
            <th>Employee</th>
            <?php for ($i = 0; $i < $days; $i++): ?><th><?= e(date('D j', strtotime("+$i days", $from_ts))) ?></th><?php endfor; ?>
            <th>Total</th>
        </tr></thead>
        <tbody>
        <?php foreach ($shown_team as $t): $u = (int)$t['id']; $tm = $tot[$u] ?? 0; ?>
        <tr>
            <td><span class="who"><span class="av"><?= e(strtoupper(substr($t['name'], 0, 1))) ?></span><?= e($t['name']) ?></span></td>
            <?php for ($i = 0; $i < $days; $i++): $v = $day[$u][date('Y-m-d', strtotime("+$i days", $from_ts))] ?? 0; ?>
                <td class="<?= $v ? '' : 'zero' ?>"><?= $v ? e(lab($v)) : '-' ?></td>
            <?php endfor; ?>
            <td class="tot <?= $tm >= LIMIT ? 'over' : '' ?>">
                <?= e(lab($tm)) ?> <span class="meta">/ 40h</span><?= $tm >= LIMIT ? ' <span class="badge-red">40h limit reached</span>' : '' ?>
                <div class="bar"><span class="<?= $tm >= LIMIT ? 'full' : '' ?>" style="width: <?= min(100, round($tm / LIMIT * 100)) ?>%"></span></div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <?php $weeks = []; for ($w = strtotime('monday this week', $from_ts); $w <= $to_ts; $w = strtotime('+7 days', $w)) { $weeks[] = $w; } ?>
    <table class="hrs">
        <thead><tr>
            <th>Employee</th>
            <?php foreach ($weeks as $w): ?><th>Wk <?= e(date('M j', $w)) ?></th><?php endforeach; ?>
            <th>Total</th>
        </tr></thead>
        <tbody>
        <?php foreach ($shown_team as $t): $u = (int)$t['id']; $tm = $tot[$u] ?? 0; ?>
        <tr>
            <td><span class="who"><span class="av"><?= e(strtoupper(substr($t['name'], 0, 1))) ?></span><?= e($t['name']) ?></span></td>
            <?php foreach ($weeks as $w): $v = $wk[$u][date('Y-m-d', $w)] ?? 0; ?>
                <td class="<?= $v >= LIMIT ? 'over' : ($v ? '' : 'zero') ?>"><?= $v ? e(lab($v)) : '-' ?><?= $v >= LIMIT ? ' &#9888;' : '' ?></td>
            <?php endforeach; ?>
            <td class="tot">
                <?= e(lab($tm)) ?>
                <div class="bar"><span style="width: <?= $max_tot ? round($tm / $max_tot * 100) : 0 ?>%"></span></div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="meta">Each column is one week (Monday to Sunday). Only days inside the chosen dates are counted.</p>
    <?php endif; ?>
</div>

<div class="panel">
    <h2>Clock activity (<?= count($activity) ?>)</h2>
    <?php if (!$activity): ?>
        <p class="meta">Nothing logged for these dates.</p>
    <?php else: ?>
    <div class="scroll-y">
    <table class="act" style="width: 100%">
        <tr><th>When</th><th>Who</th><th>What</th></tr>
        <?php foreach ($activity as $a): ?>
        <tr><td><?= e(substr($a['created_at'], 5, 11)) ?></td><td><?= e($a['name'] ?? 'Deleted account') ?></td><td><?= e($a['action']) ?></td></tr>
        <?php endforeach; ?>
    </table>
    </div>
    <?php endif; ?>
</div>
<script>
document.querySelectorAll('.stat.click').forEach(function (card) {
    card.addEventListener('click', function () {
        var panel = document.getElementById(card.dataset.open);
        var show = panel.classList.contains('hide');
        document.querySelectorAll('.panel[id]').forEach(function (p) { p.classList.add('hide'); });
        document.querySelectorAll('.stat.click').forEach(function (c) { c.classList.remove('on'); });
        if (show) { panel.classList.remove('hide'); card.classList.add('on'); panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
    });
});
</script>
<?php include 'footer.php'; ?>
