<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$conn = db();
$error = null;

$token = $_POST['token'] ?? $_GET['token'] ?? '';
$token = is_string($token) ? trim($token) : '';

$reset = null;

if ($token !== '') {
    $tokenHash = hash('sha256', $token);

    $stmt = $conn->prepare(
        'SELECT id, user_id
         FROM password_resets
         WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
         LIMIT 1'
    );
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $reset = $stmt->get_result()->fetch_assoc();
}

if (!$reset) {
    page_header('Reset password');
    ?>
    <div class="card">
        <p class="flash error">This reset link is invalid or has expired.</p>
        <p><a href="forgot.php">Request a new link</a></p>
    </div>
    <?php
    page_footer();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $userId = (int) $reset['user_id'];

        $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $hash, $userId);
        $stmt->execute();

        $resetId = (int) $reset['id'];
        $stmt = $conn->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?');
        $stmt->bind_param('i', $resetId);
        $stmt->execute();

        flash('Password updated. Sign in with the new password.');
        redirect('signin.php');
    }
}

page_header('Choose a new password');
?>

<div class="card">
    <?php if ($error !== null): ?>
        <p class="flash error"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="post" action="reset.php">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <label for="password">New password (8+ characters)</label>
        <input type="password" id="password" name="password" required>

        <label for="confirm">Confirm new password</label>
        <input type="password" id="confirm" name="confirm" required>

        <button type="submit">Save new password</button>
    </form>
</div>

<?php page_footer(); ?>
