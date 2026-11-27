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
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<header class="site-header">
    <div class="wrap nav">
        <a class="brand" href="index.php">Campus IT Help Desk</a>
        <nav>
            <?php if (is_logged_in()): ?>
                <?php if (is_staff()): ?>
                    <a href="staff.php">Staff Queue</a>
                <?php else: ?>
                    <a href="dashboard.php">My Tickets</a>
                    <a href="new_ticket.php">New Ticket</a>
                <?php endif; ?>
                <span class="who"><?= e($_SESSION['name'] ?? '') ?></span>
                <a href="logout.php">Log out</a>
            <?php else: ?>
                <a href="login.php">Log in</a>
                <a href="register.php">Register</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="wrap">
