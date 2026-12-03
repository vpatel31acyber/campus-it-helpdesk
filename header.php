<?php
// header.php - top of every page. Set $page_title before including.
require_once __DIR__ . '/security.php';
$page_title = $page_title ?? 'Campus IT Help Desk';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title) ?> | Campus IT Help Desk</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <script>
        // Runs before the page paints so dark mode doesn't flash white first
        try { var t = localStorage.getItem('theme'); if (t) { document.documentElement.setAttribute('data-theme', t); } } catch (e) {}
    </script>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<header class="site-header">
    <div class="wrap nav">
        <a class="brand" href="index.php">Campus IT Help Desk</a>
        <nav>
            <?php if (is_logged_in()): ?>
                <?php if (is_staff()): ?>
                    <a href="staff.php">Staff Queue</a>
                    <a href="activity.php">Activity</a>
                    <a href="resets.php">Resets</a>
                    <a href="timeclock.php">Time Clock</a>
                <?php else: ?>
                    <a href="dashboard.php">My Tickets</a>
                    <a href="new_ticket.php">New Ticket</a>
                <?php endif; ?>
                <a href="kb.php">Help Articles</a>
                <span class="bell-wrap">
                    <button type="button" id="bellBtn" class="icon-btn" aria-label="Notifications">&#128276;<span id="bellCount" class="bell-count" hidden>0</span></button>
                    <div id="bellPanel" class="bell-panel" hidden></div>
                </span>
                <a class="who" href="profile.php"><?= e($_SESSION['name'] ?? '') ?></a>
                <a href="logout.php">Log out</a>
            <?php else: ?>
                <a href="login.php">Log in</a>
                <a href="register.php">Register</a>
            <?php endif; ?>
            <button type="button" id="themeBtn" class="icon-btn" aria-label="Toggle dark mode">&#9680;</button>
        </nav>
    </div>
</header>
<main class="wrap">
