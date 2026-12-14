<?php
require_once __DIR__ . '/security.php';
http_response_code(404);
$page_title = 'Page not found';
include 'header.php';
?>
<div class="card">
    <h1>Page not found</h1>
    <p>That page doesn't exist or was moved.</p>
    <p><a class="btn" href="index.php">Back to the help desk</a></p>
</div>
<?php include 'footer.php'; ?>
