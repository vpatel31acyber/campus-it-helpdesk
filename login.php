<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare("SELECT id, name, password_hash, role FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);   // new session id after login (stops session fixation)
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['role']    = $user['role'];
            header('Location: ' . ($user['role'] === 'staff' ? 'staff.php' : 'dashboard.php'));
            exit;
        }
        // Same message for wrong email or wrong password, so attackers can't tell which one exists
        $error = 'Wrong email or password.';
    }
}

$page_title = 'Log in';
include 'header.php';
?>
<div class="card narrow">
    <h1>Log in</h1>
    <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-ok">Account created. You can log in now.</div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="login.php">
        <?= csrf_field() ?>
        <label for="email">Email</label>
        <input type="email" id="email" name="email" required>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>
        <p><button type="submit">Log in</button></p>
    </form>
    <p class="meta">No account? <a href="register.php">Register</a></p>
</div>
<?php include 'footer.php'; ?>
