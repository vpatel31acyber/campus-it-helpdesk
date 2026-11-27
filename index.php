<?php
require_once __DIR__ . '/security.php';
// Logged-in users go straight to their own page
if (is_logged_in()) {
    header('Location: ' . (is_staff() ? 'staff.php' : 'dashboard.php'));
    exit;
}
$page_title = 'Welcome';
include 'header.php';
?>
<section class="hero">
    <h1>Campus IT Help Desk</h1>
    <p>Having trouble with Wi-Fi, your campus account, or a lab computer? Submit a ticket and the IT team will reply here.</p>
    <a class="btn" href="register.php">Create an account</a>
    <a class="btn btn-light" href="login.php">Log in</a>
</section>
<?php include 'footer.php'; ?>
