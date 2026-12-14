<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

// already signed in? go to the right home page instead of showing the form
if (is_logged_in()) {
    header('Location: ' . (is_staff() ? 'staff.php' : 'dashboard.php'));
    exit;
}
require_once __DIR__ . '/verification.php';

$errors = [];
$first_name = '';
$last_name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $first_name = trim($_POST['first_name'] ?? '');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $last_name  = trim($_POST['last_name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if ($first_name === '' || strlen($first_name) > 50) {
            $errors[] = 'Please enter your first name (50 characters max).';
        }
        if ($last_name === '' || strlen($last_name) > 50) {
            $errors[] = 'Please enter your last name (50 characters max).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (password_error($password) !== '') {
            $errors[] = password_error($password);
        }

        // hidden "website" box: people can't see it, bots fill it in
        if (trim($_POST['website'] ?? '') !== '') {
            $errors[] = 'Could not create the account.';
        }
        if (!$errors && is_disposable_email($email)) {
            $errors[] = 'Please use your real school or personal email. Temporary email services are not accepted.';
        }
        // Gmail aliases (dots or a +tag) reach the same inbox, so they count as an existing account
        if (!$errors) {
            $key = email_key($email);
            $gm = $pdo->query("SELECT email FROM users WHERE email LIKE '%@gmail.com' OR email LIKE '%@googlemail.com'")->fetchAll();
            foreach ($gm as $g) {
                if ($g['email'] !== $email && email_key($g['email']) === $key) {
                    $errors[] = 'That email is already registered.';
                    break;
                }
            }
        }
        // at most 3 sign-ups per hour from one internet address (success = 2 marks a sign-up in login_attempts)
        if (!$errors) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND success = 2 AND created_at > (NOW() - INTERVAL 1 HOUR)");
            $stmt->execute([$ip]);
            if ((int)$stmt->fetchColumn() >= 3) {
                $errors[] = 'Too many sign-ups from this connection. Please try again in an hour.';
            }
        }

        if (!$errors) {
            $stmt = $pdo->prepare("SELECT id, role, email_verified FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $existing = $stmt->fetch();
            // a verified account (or any staff account) is taken; an unverified student signup can be claimed again
            if ($existing && ($existing['email_verified'] || $existing['role'] !== 'student')) {
                $errors[] = 'That email is already registered.';
            } else {
                // the database has one name column, so we store "First Last"
                $name = $first_name . ' ' . $last_name;
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $uid = 0;
                try {
                    if ($existing) {
                        $pdo->prepare("UPDATE users SET name = ?, password_hash = ? WHERE id = ?")->execute([$name, $hash, $existing['id']]);
                        $uid = (int)$existing['id'];
                    } else {
                        // role is NOT taken from the form - everyone who registers is a student
                        $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')")->execute([$name, $email, $hash]);
                        $uid = (int)$pdo->lastInsertId();
                    }
                } catch (PDOException $ex) {
                    // two people registering the same email at the same moment: the UNIQUE index stops the second one
                    $errors[] = 'That email is already registered.';
                }
                if (!$errors && $uid > 0) {
                    $pdo->prepare("INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, 2)")->execute([$email, $ip]);
                    // the account only works after the emailed code is entered
                    start_email_check($pdo, $uid, $email);
                    header('Location: verify_email.php');
                    exit;
                }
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
        <div class="two-col">
            <div>
                <label for="first_name">First name</label>
                <input type="text" id="first_name" name="first_name" maxlength="50" autocomplete="given-name" value="<?= e($first_name) ?>" required>
            </div>
            <div>
                <label for="last_name">Last name</label>
                <input type="text" id="last_name" name="last_name" maxlength="50" autocomplete="family-name" value="<?= e($last_name) ?>" required>
            </div>
        </div>
        <div style="position:absolute;left:-9999px" aria-hidden="true">
            <label for="website">Leave this empty</label>
            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>
        <label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="150" autocomplete="username" value="<?= e($email) ?>" required>
        <label for="password">Password</label>
        <div class="pw-wrap">
            <input type="password" id="password" name="password" autocomplete="new-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password"></button>
        </div>
        <p><button type="submit">Register</button></p>
    </form>
    <p class="meta">Already have an account? <a href="login.php">Log in</a></p>
</div>
<?php include 'footer.php'; ?>
