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

    $firstName = post('first_name');
    $lastName = post('last_name');
    $email = strtolower(post('email'));
    $major = post('major');

    if ($firstName === '') {
        $errors[] = 'First name is required.';
    } elseif (mb_strlen($firstName) > 80) {
        $errors[] = 'First name is too long (max 80 characters).';
    }
    if ($lastName === '') {
        $errors[] = 'Last name is required.';
    } elseif (mb_strlen($lastName) > 80) {
        $errors[] = 'Last name is too long (max 80 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $errors[] = 'Enter a valid email address.';
    }
    if (!in_array($major, ['cs', 'cn', 'cis', 'ce'], true)) {
        $errors[] = 'Choose a valid major.';
    }

    if ($errors === []) {
        $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $stmt->bind_param('si', $email, $user['id']);
        $stmt->execute();

        if ($stmt->get_result()->fetch_assoc()) {
            $errors[] = 'That email is already used by another account.';
        }
    }

    if ($errors === []) {
        $stmt = $conn->prepare(
            'UPDATE users SET first_name = ?, last_name = ?, email = ?, major = ? WHERE id = ?'
        );
        $stmt->bind_param('ssssi', $firstName, $lastName, $email, $major, $user['id']);
        $stmt->execute();

        // Keep the display name stored on assigned tasks in sync.
        $fullName = trim($firstName . ' ' . $lastName);
        $stmt = $conn->prepare('UPDATE items SET assignee = ? WHERE assignee_id = ?');
        $stmt->bind_param('si', $fullName, $user['id']);
        $stmt->execute();

        flash('Profile updated.');
        redirect('profile.php');
    }
}

page_header('Edit Profile', $user);
?>

<section class="settings-card" aria-labelledby="edit-info-heading">
    <div class="card-head">
        <h3 id="edit-info-heading">Edit Your Info</h3>
        <a href="profile.php">Back to profile &rarr;</a>
    </div>

    <?php foreach ($errors as $error): ?>
        <p class="flash error"><?= e($error) ?></p>
    <?php endforeach; ?>

    <form method="post" action="edit_profile.php">
        <?= csrf_field() ?>

        <label for="first_name">First Name</label>
        <input type="text" id="first_name" name="first_name" required maxlength="80"
               value="<?= e($_POST['first_name'] ?? $user['first_name']) ?>">

        <label for="last_name">Last Name</label>
        <input type="text" id="last_name" name="last_name" required maxlength="80"
               value="<?= e($_POST['last_name'] ?? $user['last_name']) ?>">

        <label for="major">Major</label>
        <select id="major" name="major">
            <?php
            $majors = [
                'cs' => 'Computer Science',
                'cn' => 'Computer Networks',
                'cis' => 'Computer Information Systems',
                'ce' => 'Computer Engineering',
            ];
            $selectedMajor = (string) ($_POST['major'] ?? $user['major'] ?? 'cs');
            if (!isset($majors[$selectedMajor])) {
                $userMajor = (string) ($user['major'] ?? '');
                $selectedMajor = isset($majors[$userMajor]) ? $userMajor : 'cs';
            }
            ?>
            <?php foreach ($majors as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $selectedMajor === $value ? 'selected' : '' ?>>
                    <?= e($label) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" required maxlength="190"
               value="<?= e($_POST['email'] ?? $user['email']) ?>">

        <div class="form-actions">
            <input type="submit" value="Save changes">
            <a class="btn btn-secondary" href="profile.php">Cancel</a>
        </div>
    </form>

    <p class="muted">Want to change your password? <a href="settings.php">Open settings</a>.</p>
</section>

<?php page_footer(); ?>
