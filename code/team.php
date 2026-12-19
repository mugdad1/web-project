<?php
declare(strict_types=1);

/**
 * One team: members, tasks and the controls a team admin needs.
 *
 * ClickUp-style rules:
 *   - every user can own several teams
 *   - the creator is the team admin
 *   - a team admin adds/removes members and owns the team's tasks
 *   - a member can leave at any time; the admins get an email about it
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];
$teamId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$access = team_access($conn, $teamId, $user);

if ($access === null) {
    http_response_code(404);
    page_header('Team not found', $user);
    ?>
    <div class="card">
        <p class="flash error">That team does not exist, or you are not a member of it.</p>
        <p><a href="teams.php">Back to my teams</a></p>
    </div>
    <?php
    page_footer();
    exit;
}

$team = $access['team'];
$myRole = $access['role'];
$canManage = $access['can_manage'];
$isOwner = can_own_team($conn, $teamId, $user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if (!$canManage && $action !== 'leave') {
        flash('Only a team admin can do that.', 'error');
        redirect('teams.php');
    }

    if ($action === 'rename') {
        $name = post('name');

        if ($name === '') {
            flash('Team name is required.', 'error');
        } elseif (mb_strlen($name) > 120) {
            flash('Team name is too long (max 120 characters).', 'error');
        } else {
            $stmt = $conn->prepare('UPDATE teams SET name = ? WHERE id = ?');
            $stmt->bind_param('si', $name, $teamId);
            $stmt->execute();
            flash('Team renamed.');
        }

        redirect('team.php?id=' . $teamId);
    }

    if ($action === 'add_member') {
        $email = strtolower(post('email'));
        $role = post('role');

        if (!in_array($role, ['admin', 'member'], true)) {
            $role = 'member';
        }

        // Only the owner may hand out admin rights.
        if (!$isOwner) {
            $role = 'member';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            flash('Enter a valid email address.', 'error');
        } else {
            $stmt = $conn->prepare(
                'SELECT id, first_name, last_name, email FROM users WHERE email = ? LIMIT 1'
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $person = $stmt->get_result()->fetch_assoc();

            if (!$person) {
                flash('No account uses that email. Ask them to sign up first.', 'error');
            } elseif (team_role($conn, $teamId, (int) $person['id']) !== null) {
                flash('That person is already in the team.', 'error');
            } else {
                $memberId = (int) $person['id'];

                $stmt = $conn->prepare(
                    'INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)'
                );
                $stmt->bind_param('iis', $teamId, $memberId, $role);
                $stmt->execute();

                notify_user(
                    $conn,
                    $memberId,
                    user_full_name($user) . ' added you to the team "' . $team['name'] . '".',
                    'team.php?id=' . $teamId
                );

                // Tell the new member by email.
                try {
                    send_mail(
                        (string) $person['email'],
                        'You were added to team: ' . $team['name'],
                        user_full_name($user) . ' added you to the team "'
                        . $team['name'] . '".' . "\n\nOpen the team here:\n"
                        . app_url('team.php?id=' . $teamId)
                    );
                } catch (Throwable $e) {
                    // A mail problem must not block adding the member.
                }

                $name = trim($person['first_name'] . ' ' . $person['last_name']);
                flash($name . ' was added to the team.');
            }
        }

        redirect('team.php?id=' . $teamId);
    }

    if ($action === 'set_role') {
        $memberId = (int) ($_POST['user_id'] ?? 0);
        $role = post('role');

        if (!$isOwner) {
            flash('Only the team owner can change roles.', 'error');
            redirect('team.php?id=' . $teamId);
        }

        if ($memberId === (int) ($team['created_by'] ?? 0)) {
            flash('The team owner’s role cannot be changed.', 'error');
            redirect('team.php?id=' . $teamId);
        }

        if (!in_array($role, ['admin', 'member'], true)) {
            $role = 'member';
        }

        $current = team_role($conn, $teamId, $memberId);

        if ($current === null) {
            flash('That person is not in this team.', 'error');
        } elseif (
            $current === 'admin'
            && $role === 'member'
            && team_admin_count($conn, $teamId) <= 1
        ) {
            flash('A team needs at least one admin. Make someone else admin first.', 'error');
        } else {
            $stmt = $conn->prepare(
                'UPDATE team_members SET role = ? WHERE team_id = ? AND user_id = ?'
            );
            $stmt->bind_param('sii', $role, $teamId, $memberId);
            $stmt->execute();

            if ($memberId !== $userId && $current !== $role) {
                notify_user(
                    $conn,
                    $memberId,
                    user_full_name($user) . ' changed your role in "' . $team['name']
                        . '" to ' . $role . '.',
                    'team.php?id=' . $teamId
                );
            }

            flash('Member role updated.');
        }

        redirect('team.php?id=' . $teamId);
    }

    if ($action === 'remove_member') {
        $memberId = (int) ($_POST['user_id'] ?? 0);
        $current = team_role($conn, $teamId, $memberId);

        if ($memberId === $userId) {
            // Removing yourself is "leave", which also emails the admins.
            flash('Use Leave team to remove yourself.', 'error');
            redirect('team.php?id=' . $teamId);
        }

        if ($memberId === (int) ($team['created_by'] ?? 0)) {
            flash('The team owner cannot be removed.', 'error');
        } elseif ($current === 'admin' && !$isOwner) {
            flash('Only the team owner can remove another team admin.', 'error');
        } elseif ($current === null) {
            flash('That person is not in this team.', 'error');
        } elseif ($current === 'admin' && team_admin_count($conn, $teamId) <= 1) {
            flash('You cannot remove the last team admin. Make someone else admin first.', 'error');
        } else {
            $stmt = $conn->prepare(
                'DELETE FROM team_members WHERE team_id = ? AND user_id = ?'
            );
            $stmt->bind_param('ii', $teamId, $memberId);
            $stmt->execute();

            $stmt = $conn->prepare(
                'UPDATE items SET assignee_id = NULL, assignee = NULL
                 WHERE team_id = ? AND assignee_id = ?'
            );
            $stmt->bind_param('ii', $teamId, $memberId);
            $stmt->execute();

            flash('Member removed from the team.');
        }

        redirect('team.php?id=' . $teamId);
    }

    if ($action === 'leave') {
        $current = team_role($conn, $teamId, $userId);
        $memberCount = count(team_members($conn, $teamId));

        if ($current === null) {
            flash('You are not a member of this team.', 'error');
        } elseif ($userId === (int) ($team['created_by'] ?? 0) && $memberCount > 1) {
            flash('You own this team. Delete it instead of leaving, or ask a site admin for help.', 'error');
        } elseif (
            $current === 'admin'
            && team_admin_count($conn, $teamId) <= 1
            && $memberCount > 1
        ) {
            flash('You are the last admin. Make someone else admin before leaving.', 'error');
        } else {
            $stmt = $conn->prepare(
                'DELETE FROM team_members WHERE team_id = ? AND user_id = ?'
            );
            $stmt->bind_param('ii', $teamId, $userId);
            $stmt->execute();

            $stmt = $conn->prepare(
                'UPDATE items SET assignee_id = NULL, assignee = NULL
                 WHERE team_id = ? AND assignee_id = ?'
            );
            $stmt->bind_param('ii', $teamId, $userId);
            $stmt->execute();

            if ($memberCount <= 1) {
                // Nobody is left, so do not keep an empty team around.
                $stmt = $conn->prepare('DELETE FROM teams WHERE id = ?');
                $stmt->bind_param('i', $teamId);
                $stmt->execute();
                flash('You left and the empty team was deleted.');
                redirect('teams.php');
            }

            // Tell every other team admin that this person left.
            $leaverName = user_full_name($user);
            $leaverEmail = (string) $user['email'];

            foreach (team_admin_emails($conn, $teamId) as $admin) {
                if (strcasecmp((string) $admin['email'], $leaverEmail) === 0) {
                    continue;
                }

                try {
                    send_mail(
                        (string) $admin['email'],
                        'Team member left: ' . $team['name'],
                        $leaverName . ' left your team "' . $team['name'] . '".'
                    );
                } catch (Throwable $e) {
                    // A mail problem must never block leaving the team.
                }
            }

            flash('You left the team. The team admin was notified.');
            redirect('teams.php');
        }

        redirect('team.php?id=' . $teamId);
    }

    if ($action === 'delete') {
        if (!$isOwner) {
            flash('Only the team owner can delete the team.', 'error');
            redirect('team.php?id=' . $teamId);
        }

        $stmt = $conn->prepare('DELETE FROM teams WHERE id = ?');
        $stmt->bind_param('i', $teamId);
        $stmt->execute();

        flash('Team deleted.');
        redirect('teams.php');
    }

    redirect('team.php?id=' . $teamId);
}

if (!$canManage) {
    flash('The team management page is only available to team admins.', 'error');
    redirect('teams.php');
}

$members = team_members($conn, $teamId);

$stmt = $conn->prepare(
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(status = "done"), 0) AS done,
            COALESCE(SUM(status = "progress"), 0) AS progress,
            COALESCE(SUM(status = "todo"), 0) AS todo
     FROM items WHERE team_id = ?' . ($canManage ? '' : ' AND assignee_id = ?')
);

if ($canManage) {
    $stmt->bind_param('i', $teamId);
} else {
    $stmt->bind_param('ii', $teamId, $userId);
}

$stmt->execute();
$counts = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare(
    'SELECT id, name, status, priority, assignee, due_date
     FROM items
     WHERE team_id = ?' . ($canManage ? '' : ' AND assignee_id = ?') . '
     ORDER BY FIELD(status, "progress", "todo", "done"), due_date IS NULL, due_date, id DESC
     LIMIT 8'
);

if ($canManage) {
    $stmt->bind_param('i', $teamId);
} else {
    $stmt->bind_param('ii', $teamId, $userId);
}

$stmt->execute();
$recentTasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$activeRecentTasks = array_values(array_filter(
    $recentTasks,
    static fn (array $task): bool => ($task['status'] ?? 'todo') !== 'done'
));
$completedRecentTasks = array_values(array_filter(
    $recentTasks,
    static fn (array $task): bool => ($task['status'] ?? 'todo') === 'done'
));

$initial = strtoupper(mb_substr((string) $team['name'], 0, 1));

page_header('Team · ' . $team['name'], $user);
?>

<section class="profile-header" aria-labelledby="team-name-heading">
    <div class="profile-identity">
        <span class="profile-avatar" aria-hidden="true"><?= e($initial) ?></span>
        <div>
            <h2 id="team-name-heading"><?= e($team['name']) ?></h2>
            <p>
                <span class="tag"><?= e($myRole ?? 'global admin') ?></span>
                &middot; <?= count($members) ?> member<?= count($members) === 1 ? '' : 's' ?>
                &middot; created <?= e(date('d M Y', strtotime($team['created_at']))) ?>
            </p>
        </div>
    </div>
    <div class="row">
        <a class="btn" href="crud.php?team=<?= $teamId ?>"><?= $canManage ? 'Team tasks' : 'My tasks' ?></a>
        <a class="btn btn-secondary" href="chat.php?team=<?= $teamId ?>">Team chat</a>
    </div>
</section>

<ul class="stats">
    <li>Total tasks <strong><?= (int) $counts['total'] ?></strong></li>
    <li>In progress <strong><?= (int) $counts['progress'] ?></strong></li>
    <li>Complete <strong><?= (int) $counts['done'] ?></strong></li>
    <li>To do <strong><?= (int) $counts['todo'] ?></strong></li>
</ul>

<?php if ($canManage): ?>
<section class="settings-card" aria-labelledby="rename-heading">
    <div class="card-head">
        <h3 id="rename-heading">Team settings</h3>
    </div>
    <form class="inline-form" method="post" action="team.php?id=<?= $teamId ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="rename">
        <label class="sr-only" for="team-name">Team name</label>
        <input type="text" id="team-name" name="name" required maxlength="120"
               value="<?= e($team['name']) ?>">
        <button class="btn" type="submit">Rename team</button>
    </form>
</section>
<?php endif; ?>

<section aria-labelledby="members-heading">
    <div class="card-head">
        <h3 id="members-heading">Members (<?= count($members) ?>)</h3>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Email</th>
                    <th>Role</th>
                    <?php if ($canManage): ?><th>Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $member): ?>
                    <?php
                    $memberId = (int) $member['user_id'];
                    $isMe = $memberId === $userId;
                    $isOwnerMember = $memberId === (int) ($team['created_by'] ?? 0);
                    $isLastAdmin = $member['role'] === 'admin'
                        && team_admin_count($conn, $teamId) <= 1;
                    ?>
                    <tr>
                        <td>
                            <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                            <?php if ($isMe): ?><span class="tag">you</span><?php endif; ?>
                        </td>
                        <td><?= e($member['email']) ?></td>
                        <td>
                            <?php if ($isOwner && !$isOwnerMember): ?>
                                <form class="inline-form" method="post"
                                      action="team.php?id=<?= $teamId ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="set_role">
                                    <input type="hidden" name="user_id" value="<?= $memberId ?>">
                                    <label class="sr-only" for="role-<?= $memberId ?>">Role</label>
                                    <select id="role-<?= $memberId ?>" name="role">
                                        <option value="member" <?= $member['role'] === 'member' ? 'selected' : '' ?>>Member</option>
                                        <option value="admin" <?= $member['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                    </select>
                                    <button class="btn btn-small btn-secondary" type="submit">Save</button>
                                </form>
                            <?php else: ?>
                                <span class="tag"><?= e($member['role']) ?></span>
                            <?php endif; ?>
                        </td>
                        <?php if ($canManage): ?>
                            <td>
                                <?php if ($isMe): ?>
                                    <span class="muted">You</span>
                                <?php elseif ($isOwnerMember): ?>
                                    <span class="muted">Owner</span>
                                <?php elseif ($isLastAdmin): ?>
                                    <span class="muted">Last admin</span>
                                <?php else: ?>
                                    <form method="post" action="team.php?id=<?= $teamId ?>"
                                          data-confirm="Remove this member from the team?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="remove_member">
                                        <input type="hidden" name="user_id" value="<?= $memberId ?>">
                                        <button class="btn btn-small btn-danger" type="submit">Remove</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($canManage): ?>
        <div class="settings-card">
            <div class="card-head">
                <h3>Add a member</h3>
            </div>
            <p class="muted">
                They must already have an account. They join immediately. You can
                remove members at any time; only the team owner can change roles.
            </p>
            <form class="inline-form" method="post" action="team.php?id=<?= $teamId ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_member">
                <label class="sr-only" for="member-email">Email</label>
                <input type="email" id="member-email" name="email" required
                       placeholder="name@email.com">
                <?php if ($isOwner): ?>
                    <label class="sr-only" for="member-role">Role</label>
                    <select id="member-role" name="role">
                        <option value="member">Member</option>
                        <option value="admin">Admin</option>
                    </select>
                <?php endif; ?>
                <button class="btn" type="submit">Add member</button>
            </form>
        </div>
    <?php endif; ?>
</section>

<section aria-labelledby="recent-tasks-heading">
    <div class="card-head">
        <h3 id="recent-tasks-heading"><?= $canManage ? 'Team tasks' : 'My tasks in this team' ?></h3>
        <a href="crud.php?team=<?= $teamId ?>">Open task board &rarr;</a>
    </div>

    <?php if ($recentTasks === []): ?>
        <p class="empty">
            <?= $canManage ? 'No tasks in this team yet.' : 'Nothing is assigned to you in this team yet.' ?>
            <?php if ($canManage): ?>
                <a href="crud.php?team=<?= $teamId ?>#add">Add the first task</a>.
            <?php endif; ?>
        </p>
    <?php elseif ($activeRecentTasks === []): ?>
        <p class="empty">All tasks in this view are completed.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>Assignee</th>
                        <th>Priority</th>
                        <th>Due</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeRecentTasks as $task): ?>
                        <?php
                        $status = (string) ($task['status'] ?? 'todo');
                        $priority = (string) ($task['priority'] ?? 'medium');
                        [$dueClass, $dueLabel] = task_due_pill($task['due_date'] ?? null);
                        ?>
                        <tr>
                            <td><a href="task.php?id=<?= (int) $task['id'] ?>"><?= e($task['name']) ?></a></td>
                            <td><?= e((string) ($task['assignee'] ?? '')) ?: '—' ?></td>
                            <td><span class="priority <?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span></td>
                            <td><span class="pill <?= e($dueClass) ?>"><?= e($dueLabel) ?></span></td>
                            <td><span class="status <?= e(task_status_class($status)) ?>"><?= e(task_status_label($status)) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($completedRecentTasks !== []): ?>
        <h4 class="completed-heading">Completed tasks (<?= count($completedRecentTasks) ?>)</h4>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>Assignee</th>
                        <th>Priority</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($completedRecentTasks as $task): ?>
                        <?php $priority = (string) ($task['priority'] ?? 'medium'); ?>
                        <tr class="is-completed">
                            <td>
                                <a class="task-done-title" href="task.php?id=<?= (int) $task['id'] ?>">
                                    <?= e($task['name']) ?>
                                </a>
                            </td>
                            <td><?= e((string) ($task['assignee'] ?? '')) ?: '—' ?></td>
                            <td><span class="priority <?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span></td>
                            <td><span class="status done">Complete</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="settings-card" aria-labelledby="danger-heading">
    <div class="card-head">
        <h3 id="danger-heading">Leave or delete</h3>
    </div>

    <?php if ($myRole !== null): ?>
        <form method="post" action="team.php?id=<?= $teamId ?>"
              data-confirm="Leave this team? The admin will be emailed.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="leave">
            <button class="btn btn-secondary" type="submit">Leave team</button>
        </form>
    <?php endif; ?>

    <?php if ($isOwner): ?>
        <form method="post" action="team.php?id=<?= $teamId ?>"
              data-confirm="Delete this team for everyone? This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <button class="btn btn-danger" type="submit">Delete team</button>
        </form>
    <?php endif; ?>
</section>

<?php page_footer(); ?>
