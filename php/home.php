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
$overdue = 0;
$progressSum = 0;

foreach ($myTasks as $task) {
    $status = (string) ($task['status'] ?? 'todo');
    $counts[$status] = ($counts[$status] ?? 0) + 1;
    $progressSum += task_progress($task);

    if ($status !== 'done' && !empty($task['due_date'])) {
        $days = (int) (new DateTimeImmutable('today'))
            ->diff(new DateTimeImmutable($task['due_date']))
            ->format('%r%a');

        if ($days < 0) {
            $overdue++;
        }
    }
}

$total = count($myTasks);
$overall = $total > 0 ? (int) round($progressSum / $total) : 0;

page_header('Home', $user);
?>

<section class="hero">
    <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
    <h2>Welcome back, <?= e($firstName) ?></h2>
    <p>Your work across every team, in one place.</p>
</section>

<ul class="stats">
    <li>Assigned to me <strong><?= $total ?></strong></li>
    <li>In progress <strong><?= $counts['progress'] ?></strong></li>
    <li>Complete <strong><?= $counts['done'] ?></strong></li>
    <li>Overdue <strong><?= $overdue ?></strong></li>
</ul>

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
                            <?php foreach ($myTasks as $task): ?>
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
                                <a href="team.php?id=<?= (int) $team['id'] ?>"><strong><?= e($team['name']) ?></strong></a>
                                <span class="muted"><?= (int) $team['members'] ?> members &middot; <?= (int) $team['tasks'] ?> tasks</span>
                            </span>
                            <span class="tag"><?= e($team['role']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <div class="home-col">
        <section class="card" aria-labelledby="progress-heading">
            <div class="card-head">
                <h3 id="progress-heading">My progress</h3>
            </div>
            <div class="progress" style="margin-top:8px">
                <div class="progress-track">
                    <div class="progress-fill <?= $overall >= 100 ? 'is-done' : '' ?>" style="width: <?= $overall ?>%"></div>
                </div>
                <span class="progress-value"><?= $overall ?>%</span>
            </div>
            <p class="muted">Average progress across your assigned tasks.</p>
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
