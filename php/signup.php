<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

/*
 * Do NOT redirect away when a session already exists. If someone opens the
 * signup page in a browser that is still signed in (a shared computer, for
 * example), they must still be able to create their own account. A successful
 * signup below replaces the session with the new user.
 */
$current = current_user();

$conn = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $firstName = post('first_name');
    $lastName = post('last_name');
    $email = strtolower(post('email'));
    $password = (string) ($_POST['password'] ?? '');
    $major = post('major');

    if ($firstName === '') {
        $errors[] = 'First name is required.';
    }
    if ($lastName === '') {
        $errors[] = 'Last name is required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($errors === []) {
        $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();

        if ($stmt->get_result()->fetch_assoc()) {
            $errors[] = 'That email is already registered.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $role = 'member';

            $stmt = $conn->prepare(
                'INSERT INTO users (first_name, last_name, email, password_hash, major, role)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('ssssss', $firstName, $lastName, $email, $hash, $major, $role);
            $stmt->execute();

            session_regenerate_id(true);
            $_SESSION['user_id'] = $conn->insert_id;

            flash('Account created. Welcome!');
            redirect('home.php');
        }
    }
}

page_header('Sign up');
?>

<div class="card">
    <?php if ($current): ?>
        <p class="flash ok">
            You are signed in as
            <strong><?= e($current['first_name'] . ' ' . $current['last_name']) ?></strong>
            (<?= e($current['email']) ?>). Creating a new account will switch
            this browser to the new account.
        </p>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <p class="flash error"><?= e($error) ?></p>
    <?php endforeach; ?>

    <form method="post" action="signup.php">
        <?= csrf_field() ?>

        <label for="first_name">First name *</label>
        <input type="text" id="first_name" name="first_name" required
               value="<?= e($_POST['first_name'] ?? '') ?>">

        <label for="last_name">Last name *</label>
        <input type="text" id="last_name" name="last_name" required
               value="<?= e($_POST['last_name'] ?? '') ?>">

        <label for="email">Email *</label>
        <input type="email" id="email" name="email" required
               value="<?= e($_POST['email'] ?? '') ?>">

        <label for="password">Password * (8+ characters)</label>
        <input type="password" id="password" name="password" required>

        <label for="major">Major</label>
        <select id="major" name="major">
            <option value="cs">Computer Science</option>
            <option value="cn">Computer Networks</option>
            <option value="cis">Computer Information Systems</option>
            <option value="ce">Computer Engineering</option>
        </select>

        <button type="submit">Create account</button>
    </form>

    <p class="muted">Already have an account? <a href="signin.php">Sign in</a>.</p>
</div>

<?php page_footer(); ?>
