<?php
declare(strict_types=1);

/**
 * Profile: my info, my task stats across teams, and every team I belong to.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];

$stmt = $conn->prepare(
    'SELECT i.id, i.team_id, i.status, i.progress
     FROM items i
     JOIN team_members tm ON tm.team_id = i.team_id AND tm.user_id = ?
     WHERE i.assignee_id = ?'
);
$stmt->bind_param('ii', $userId, $userId);
$stmt->execute();
$myTasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$assigned = count($myTasks);
$done = 0;
$progress = 0;

foreach ($myTasks as $task) {
    $status = (string) $task['status'];

    if ($status === 'done') {
        $done++;
    } elseif ($status === 'progress') {
        $progress++;
    }
}

$completion = $assigned > 0 ? (int) round($done / $assigned * 100) : 0;
$initial = strtoupper(mb_substr((string) $user['first_name'], 0, 1));
$teams = user_teams($conn, $userId);
$isGlobalAdmin = ($user['role'] ?? '') === 'admin';

page_header('My Profile', $user);
?>

<section class="profile-header" aria-labelledby="profile-name-heading">
    <div class="profile-identity">
        <span class="profile-avatar" aria-hidden="true"><?= e($initial) ?></span>
        <div>
            <h2 id="profile-name-heading"><?= e(user_full_name($user)) ?></h2>
            <p>
                <span class="status <?= $user['role'] === 'admin' ? 'done' : 'todo' ?>"><?= e($user['role']) ?></span>
                &middot; <?= e($user['major'] === null || $user['major'] === '' ? 'No major' : major_label($user['major'])) ?>
            </p>
            <p><strong>Email:</strong> <?= e($user['email']) ?></p>
        </div>
    </div>
    <a class="btn" href="edit_profile.php">Edit Profile</a>
</section>

<section aria-labelledby="my-task-stats-heading">
    <div class="card-head">
        <h3 id="my-task-stats-heading">My task statistics</h3>
        <a href="crud.php">View my tasks &rarr;</a>
    </div>
    <ul class="profile-stats">
        <li>Assigned <strong><?= $assigned ?></strong></li>
        <li>Completed <strong><?= $done ?></strong></li>
        <li>In Progress <strong><?= $progress ?></strong></li>
        <li>Completion <strong><?= $completion ?>%</strong></li>
    </ul>
</section>

<section aria-labelledby="my-info-heading">
    <div class="card-head">
        <h3 id="my-info-heading">My Info</h3>
    </div>
    <div class="table-wrap">
        <table>
            <tbody>
                <tr><th scope="row">Name</th><td><?= e(user_full_name($user)) ?></td></tr>
                <tr><th scope="row">Email</th><td><?= e($user['email']) ?></td></tr>
                <tr><th scope="row">Major</th><td><?= e($user['major'] === null || $user['major'] === '' ? '—' : major_label($user['major'])) ?></td></tr>
                <tr><th scope="row">Role</th><td><?= e($user['role']) ?></td></tr>
            </tbody>
        </table>
    </div>
</section>

<section aria-labelledby="my-teams-heading">
    <div class="card-head">
        <h3 id="my-teams-heading">My teams (<?= count($teams) ?>)</h3>
        <a href="new_team.php">New team &rarr;</a>
    </div>

    <?php if ($teams === []): ?>
        <p class="empty">You are not in a team yet. <a href="new_team.php">Create one</a>.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Team</th>
                        <th>My role</th>
                        <th>Members</th>
                        <th>My tasks</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teams as $team): ?>
                        <?php $canManageTeam = $isGlobalAdmin || $team['role'] === 'admin'; ?>
                        <tr>
                            <td>
                                <?php if ($canManageTeam): ?>
                                    <a href="team.php?id=<?= (int) $team['id'] ?>">
                                        <strong><?= e($team['name']) ?></strong>
                                    </a>
                                <?php else: ?>
                                    <strong><?= e($team['name']) ?></strong>
                                <?php endif; ?>
                            </td>
                            <td><span class="tag"><?= e($team['role']) ?></span></td>
                            <td><?= (int) $team['members'] ?></td>
                            <td><?= (int) $team['my_tasks'] ?></td>
                            <td>
                                <div class="row">
                                    <a class="btn btn-small" href="crud.php?team=<?= (int) $team['id'] ?>">Tasks</a>
                                    <a class="btn btn-small btn-secondary" href="chat.php?team=<?= (int) $team['id'] ?>">Chat</a>
                                    <?php if ($canManageTeam): ?>
                                        <a class="btn btn-small btn-secondary" href="team.php?id=<?= (int) $team['id'] ?>">Manage</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="muted">You can leave any team from the Teams page. The team admin gets an email.</p>
    <?php endif; ?>
</section>

<?php page_footer(); ?>
