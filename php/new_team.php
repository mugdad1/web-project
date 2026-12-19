<?php
declare(strict_types=1);

/**
 * Create a team. Any signed-in user may own several teams; the creator
 * becomes the team admin and can add more members later from team.php.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $name = post('name');
    $memberEmail = strtolower(post('member_email'));
    $memberRole = post('member_role');

    if (!in_array($memberRole, ['admin', 'member'], true)) {
        $memberRole = 'member';
    }

    if ($name === '') {
        $errors[] = 'Team name is required.';
    } elseif (mb_strlen($name) > 120) {
        $errors[] = 'Team name is too long (max 120 characters).';
    }

    $member = null;

    if ($memberEmail !== '') {
        if (!filter_var($memberEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($memberEmail) > 190) {
            $errors[] = 'Enter a valid member email, or leave it empty.';
        } elseif ($memberEmail === strtolower((string) $user['email'])) {
            $errors[] = 'You are already the team owner; leave the member field empty.';
        } else {
            $stmt = $conn->prepare(
                'SELECT id, first_name, last_name, email FROM users WHERE email = ? LIMIT 1'
            );
            $stmt->bind_param('s', $memberEmail);
            $stmt->execute();
            $member = $stmt->get_result()->fetch_assoc();

            if (!$member) {
                $errors[] = 'No account uses that member email. Ask them to sign up first.';
            }
        }
    }

    if ($errors === []) {
        $conn->begin_transaction();

        try {
            $createdBy = (int) $user['id'];

            $stmt = $conn->prepare('INSERT INTO teams (name, created_by) VALUES (?, ?)');
            $stmt->bind_param('si', $name, $createdBy);
            $stmt->execute();

            $teamId = (int) $conn->insert_id;
            $creatorRole = 'admin';

            $stmt = $conn->prepare(
                'INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)'
            );
            $stmt->bind_param('iis', $teamId, $createdBy, $creatorRole);
            $stmt->execute();

            if ($member !== null) {
                $memberId = (int) $member['id'];

                $stmt = $conn->prepare(
                    'INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)'
                );
                $stmt->bind_param('iis', $teamId, $memberId, $memberRole);
                $stmt->execute();
            }

            ensure_default_channels($conn, $teamId);

            $conn->commit();

            // Tell the person who was added at creation time.
            if ($member !== null) {
                notify_user(
                    $conn,
                    (int) $member['id'],
                    user_full_name($user) . ' added you to the team "' . $name . '".',
                    'team.php?id=' . $teamId
                );

                try {
                    send_mail(
                        (string) $member['email'],
                        'You were added to team: ' . $name,
                        user_full_name($user) . ' added you to the team "'
                        . $name . '".' . "\n\nOpen the team here:\n"
                        . app_url('team.php?id=' . $teamId)
                    );
                } catch (Throwable $e) {
                    // A mail problem must not block creating the team.
                }
            }

            flash('Team created.');
            redirect('team.php?id=' . $teamId);
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = 'The team could not be created.';
        }
    }
}

$teams = user_teams($conn, (int) $user['id']);

page_header('New Team', $user);
?>

<section class="settings-card" aria-labelledby="new-team-heading">
    <div class="card-head">
        <h3 id="new-team-heading">Create a Team</h3>
        <a href="teams.php">My teams &rarr;</a>
    </div>

    <?php foreach ($errors as $error): ?>
        <p class="flash error"><?= e($error) ?></p>
    <?php endforeach; ?>

    <form method="post" action="new_team.php">
        <?= csrf_field() ?>

        <label for="name">Team Name *</label>
        <input type="text" id="name" name="name" required maxlength="120"
               placeholder="e.g. Team Alpha"
               value="<?= e($_POST['name'] ?? '') ?>">

        <label for="member_email">Add a member (optional)</label>
        <input type="email" id="member_email" name="member_email" maxlength="190"
               placeholder="name@email.com"
               value="<?= e($_POST['member_email'] ?? '') ?>">

        <label for="member_role">Member role</label>
        <select id="member_role" name="member_role">
            <option value="member" <?= ($_POST['member_role'] ?? 'member') === 'member' ? 'selected' : '' ?>>Member</option>
            <option value="admin" <?= ($_POST['member_role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option>
        </select>

        <p class="muted">
            The person must already have an account. You can add or remove more
            members later on the team page.
        </p>

        <div class="form-actions">
            <button class="btn" type="submit">Create Team</button>
            <a class="btn btn-secondary" href="teams.php">Cancel</a>
        </div>
    </form>
</section>

<section aria-labelledby="my-teams-heading">
    <div class="card-head">
        <h3 id="my-teams-heading">My teams (<?= count($teams) ?>)</h3>
    </div>
    <?php if ($teams === []): ?>
        <p class="empty">No teams yet.</p>
    <?php else: ?>
        <ul class="member-list">
            <?php foreach ($teams as $team): ?>
                <li>
                    <span>
                        <a href="team.php?id=<?= (int) $team['id'] ?>">
                            <strong><?= e($team['name']) ?></strong>
                        </a>
                        <span class="muted"><?= (int) $team['members'] ?> member<?= (int) $team['members'] === 1 ? '' : 's' ?></span>
                    </span>
                    <span class="tag"><?= e($team['role']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php page_footer(); ?>
