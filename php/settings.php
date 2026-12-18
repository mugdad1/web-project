<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $stmt = $conn->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $user['id']);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row || !password_verify($current, $row['password_hash'])) {
            $errors[] = 'Your current password is not correct.';
        }
        if (strlen($new) < 8) {
            $errors[] = 'The new password must be at least 8 characters.';
        }
        if ($new !== $confirm) {
            $errors[] = 'The new passwords do not match.';
        }

        if ($errors === []) {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->bind_param('si', $hash, $user['id']);
            $stmt->execute();

            flash('Password changed.');
            redirect('settings.php');
        }
    }
}

page_header('Settings', $user);
?>

<section class="settings-card" aria-labelledby="appearance-heading">
    <div class="card-head">
        <h3 id="appearance-heading">Appearance</h3>
    </div>
    <p>Choose how the site looks. Your choice is saved in this browser.</p>

    <div class="theme-switch" role="group" aria-label="Colour theme">
        <button type="button" class="theme-btn" data-theme-btn="light" aria-pressed="true">Light</button>
        <button type="button" class="theme-btn" data-theme-btn="dark" aria-pressed="false">Dark</button>
    </div>

    <p class="demo-note">Current theme: <strong id="theme-label">Light</strong></p>
</section>

<section class="settings-card" aria-labelledby="account-heading">
    <div class="card-head">
        <h3 id="account-heading">Account</h3>
    </div>
    <p>
        Signed in as <strong><?= e($user['email']) ?></strong>
        (<?= e($user['role']) ?>).
        <a href="edit_profile.php">Edit profile</a>.
    </p>

    <?php foreach ($errors as $error): ?>
        <p class="flash error"><?= e($error) ?></p>
    <?php endforeach; ?>

    <form method="post" action="settings.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">

        <label for="current_password">Current password</label>
        <input type="password" id="current_password" name="current_password" required>

        <label for="new_password">New password (8+ characters)</label>
        <input type="password" id="new_password" name="new_password" required>

        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" required>

        <div class="form-actions">
            <button class="btn" type="submit">Change password</button>
        </div>
    </form>
</section>

<?php page_footer(); ?>
