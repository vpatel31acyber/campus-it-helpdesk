<?php
// auth.php - include at the top of any page that needs a logged-in user.
require_once __DIR__ . '/security.php';

if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}
