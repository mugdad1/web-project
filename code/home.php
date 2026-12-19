<?php
declare(strict_types=1);

/**
 * Signed-in home: my work across every team I belong to, plus my teams.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];
$firstName = (string) ($user['first_name'] ?? '');
$isGlobalAdmin = ($user['role'] ?? '') === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'notification_read') {
        $notificationId = (int) ($_POST['id'] ?? 0);
        $stmt = $conn->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?'
        );
        $stmt->bind_param('ii', $notificationId, $userId);
        $stmt->execute();
    } elseif ($action === 'notifications_read_all') {
        $stmt = $conn->prepare(
            'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
    }

    redirect('home.php');
}

$teams = user_teams($conn, $userId);
$teamIds = array_map(static fn (array $t): int => (int) $t['id'], $teams);

if ($teamIds === []) {
    $myTasks = [];
} else {
    $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
    $types = 'i' . str_repeat('i', count($teamIds));
    $params = array_merge([$userId], $teamIds);

    $stmt = $conn->prepare(
        'SELECT i.id, i.team_id, i.name, i.due_date, i.status, i.priority,
                i.assignee, i.progress, t.name AS team_name
         FROM items i
         JOIN teams t ON t.id = i.team_id
         WHERE i.assignee_id = ? AND i.team_id IN (' . $placeholders . ')
         ORDER BY FIELD(i.status, "progress", "todo", "done"),
                  i.due_date IS NULL, i.due_date, i.id DESC'
    );
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $myTasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$counts = ['todo' => 0, 'progress' => 0, 'done' => 0];

foreach ($myTasks as $task) {
    $status = (string) ($task['status'] ?? 'todo');
    $counts[$status] = ($counts[$status] ?? 0) + 1;
}

$total = count($myTasks);
$activeMyTasks = array_values(array_filter(
    $myTasks,
    static fn (array $task): bool => ($task['status'] ?? 'todo') !== 'done'
));
$completedMyTasks = array_values(array_filter(
    $myTasks,
    static fn (array $task): bool => ($task['status'] ?? 'todo') === 'done'
));
$overall = $total > 0 ? (int) round($counts['done'] / $total * 100) : 0;

$stmt = $conn->prepare(
    'SELECT id, message, link, is_read, created_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 15'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare(
    'SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$unread = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);

page_header('Home', $user);
?>

<section class="hero">
    <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
    <h2>Welcome back, <?= e($firstName) ?></h2>
    <p>Your work across every team, in one place.</p>
</section>

<div class="home-grid">
    <div class="home-col">
        <section class="card" aria-labelledby="my-work-heading">
            <div class="card-head">
                <h3 id="my-work-heading">My tasks (<?= $total ?>)</h3>
                <a href="crud.php">Open all &rarr;</a>
            </div>

            <?php if ($myTasks === []): ?>
                <p class="empty">
                    <?php if ($teams === []): ?>
                        You are not in a team yet. <a href="new_team.php">Create your first team</a>.
                    <?php else: ?>
                        Nothing is assigned to you right now.
                    <?php endif; ?>
                </p>
            <?php elseif ($activeMyTasks === []): ?>
                <p class="empty">Everything assigned to you is completed.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Task</th>
                                <th>Team</th>
                                <th>Status</th>
                                <th>Due</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeMyTasks as $task): ?>
                                <?php
                                $status = (string) ($task['status'] ?? 'todo');
                                [$dueClass, $dueLabel] = task_due_pill($task['due_date'] ?? null);
                                ?>
                                <tr>
                                    <td><a href="task.php?id=<?= (int) $task['id'] ?>"><?= e($task['name']) ?></a></td>
                                    <td><a href="crud.php?team=<?= (int) $task['team_id'] ?>"><?= e($task['team_name']) ?></a></td>
                                    <td><span class="status <?= e(task_status_class($status)) ?>"><?= e(task_status_label($status)) ?></span></td>
                                    <td><span class="pill <?= e($dueClass) ?>"><?= e($dueLabel) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($completedMyTasks !== []): ?>
                <h4 class="completed-heading">Completed tasks (<?= count($completedMyTasks) ?>)</h4>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Task</th>
                                <th>Team</th>
                                <th>Status</th>
                                <th>Due</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($completedMyTasks as $task): ?>
                                <tr class="is-completed">
                                    <td>
                                        <a class="task-done-title" href="task.php?id=<?= (int) $task['id'] ?>">
                                            <?= e($task['name']) ?>
                                        </a>
                                    </td>
                                    <td><a href="crud.php?team=<?= (int) $task['team_id'] ?>"><?= e($task['team_name']) ?></a></td>
                                    <td><span class="status done">Complete</span></td>
                                    <td>
                                        <?= !empty($task['due_date'])
                                            ? e(date('d M Y', strtotime((string) $task['due_date'])))
                                            : '—' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card" aria-labelledby="my-teams-heading">
            <div class="card-head">
                <h3 id="my-teams-heading">My teams (<?= count($teams) ?>)</h3>
                <a href="teams.php">All teams &rarr;</a>
            </div>

            <?php if ($teams === []): ?>
                <p class="empty"><a href="new_team.php">Create a team</a> to get started.</p>
            <?php else: ?>
                <ul class="member-list">
                    <?php foreach ($teams as $team): ?>
                        <li>
                            <span>
                                <?php if ($isGlobalAdmin || $team['role'] === 'admin'): ?>
                                    <a href="team.php?id=<?= (int) $team['id'] ?>"><strong><?= e($team['name']) ?></strong></a>
                                <?php else: ?>
                                    <strong><?= e($team['name']) ?></strong>
                                <?php endif; ?>
                                <span class="muted">
                                    <?= (int) $team['members'] ?> members &middot;
                                    <?php if ($isGlobalAdmin || $team['role'] === 'admin'): ?>
                                        <?= (int) $team['tasks'] ?> tasks
                                    <?php else: ?>
                                        <?= (int) $team['my_tasks'] ?> my tasks
                                    <?php endif; ?>
                                </span>
                            </span>
                            <span class="tag"><?= e($team['role']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <div class="home-col">
        <section class="card" aria-labelledby="notifications-heading">
            <div class="card-head">
                <h3 id="notifications-heading">
                    Notifications
                    <?php if ($unread > 0): ?><span class="tag"><?= $unread ?> new</span><?php endif; ?>
                </h3>
                <div class="row">
                    <a href="notifications.php">View all &rarr;</a>
                    <?php if ($unread > 0): ?>
                        <form method="post" action="home.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="notifications_read_all">
                            <button class="linklike" type="submit">Mark all read</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($notifications === []): ?>
                <p class="empty">No notifications yet. Team invites, assignments and updates will appear here.</p>
            <?php else: ?>
                <ul class="notifications">
                    <?php foreach ($notifications as $notification): ?>
                        <li class="<?= (int) $notification['is_read'] === 1 ? 'is-read' : '' ?>">
                            <div>
                                <?php if (!empty($notification['link'])): ?>
                                    <a href="notification.php?id=<?= (int) $notification['id'] ?>">
                                        <?= e($notification['message']) ?>
                                    </a>
                                <?php else: ?>
                                    <?= e($notification['message']) ?>
                                <?php endif; ?>
                                <br>
                                <small class="muted">
                                    <?= e(date('d M H:i', strtotime($notification['created_at']))) ?>
                                </small>
                            </div>
                            <?php if ((int) $notification['is_read'] === 0): ?>
                                <form method="post" action="home.php">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="notification_read">
                                    <input type="hidden" name="id" value="<?= (int) $notification['id'] ?>">
                                    <button class="btn btn-small btn-secondary" type="submit">Mark read</button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card" aria-labelledby="progress-heading">
            <div class="card-head">
                <h3 id="progress-heading">My progress</h3>
            </div>
            <div class="progress-bar" style="margin-top:8px">
                <div class="progress-track">
                    <div class="progress-fill <?= $overall >= 100 ? 'is-done' : '' ?>" style="width: <?= $overall ?>%"></div>
                </div>
                <span class="progress-value"><?= $overall ?>%</span>
            </div>
            <p class="muted">Assigned tasks marked complete.</p>
        </section>

        <section class="card" aria-labelledby="quick-heading">
            <h3 id="quick-heading">Quick actions</h3>
            <ul class="quick-actions">
                <li>
                    <span>Create a team</span>
                    <a class="btn btn-small btn-secondary" href="new_team.php">New team</a>
                </li>
                <li>
                    <span>My tasks</span>
                    <a class="btn btn-small btn-secondary" href="crud.php">Open</a>
                </li>
                <li>
                    <span>Team chat</span>
                    <a class="btn btn-small btn-secondary" href="chat.php">Open</a>
                </li>
                <li>
                    <span>My profile</span>
                    <a class="btn btn-small btn-secondary" href="profile.php">View</a>
                </li>
            </ul>
        </section>

        <section class="card" aria-labelledby="account-heading">
            <h3 id="account-heading">Account</h3>
            <p>
                <strong><?= e(user_full_name($user)) ?></strong><br>
                <?= e((string) $user['email']) ?><br>
                <span class="tag"><?= e((string) $user['role']) ?></span>
            </p>
            <p class="muted">
                <a href="edit_profile.php">Edit profile</a> &middot;
                <a href="settings.php">Settings</a>
            </p>
        </section>
    </div>
</div>

<?php page_footer(); ?>
