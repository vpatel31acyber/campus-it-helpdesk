<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $name     = trim($_POST['name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($name === '' || strlen($name) > 100) {
            $errors[] = 'Please enter your name (100 characters max).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = 'That email is already registered.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                // role is NOT taken from the form - everyone who registers is a student
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')");
                $stmt->execute([$name, $email, $hash]);
                header('Location: login.php?registered=1');
                exit;
            }
        }
    }
}

$page_title = 'Register';
include 'header.php';
?>
<div class="card narrow">
    <h1>Create an account</h1>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>
    <form method="post" action="register.php">
        <?= csrf_field() ?>
        <label for="name">Full name</label>
        <input type="text" id="name" name="name" maxlength="100" value="<?= e($name) ?>" required>
        <label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="150" value="<?= e($email) ?>" required>
        <label for="password">Password (8+ characters)</label>
        <input type="password" id="password" name="password" minlength="8" required>
        <p><button type="submit">Register</button></p>
    </form>
    <p class="meta">Already have an account? <a href="login.php">Log in</a></p>
</div>
<?php include 'footer.php'; ?>
