<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

if (current_user()) {
    redirect('home.php');
}

$conn = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $email = strtolower(post('email'));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = $conn->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];

        flash('Welcome back.');
        redirect('home.php');
    }

    flash('Email or password is incorrect.', 'error');
    redirect('signin.php');
}

page_header('Sign in');
?>

<div class="card">
    <form method="post" action="signin.php">
        <?= csrf_field() ?>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" required>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>

        <button type="submit">Sign in</button>
    </form>

    <p>
        <a class="button-link" href="forgot.php">Reset password</a>
    </p>

    <p class="muted">
        No account? <a href="signup.php">Sign up</a>.
    </p>
</div>

<?php page_footer(); ?>
