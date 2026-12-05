<?php
declare(strict_types=1);

/**
 * Team dashboard: completion, task cards and the team task table.
 * A team admin sees the whole team; a member sees their assigned work.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];
$teams = user_teams($conn, $userId);

$teamId = (int) ($_GET['team'] ?? 0);

if ($teamId === 0 && $teams !== []) {
    $teamId = (int) $teams[0]['id'];
}

$access = $teamId > 0 ? team_access($conn, $teamId, $user) : null;

if ($access === null) {
    page_header('Dashboard', $user);
    ?>
    <section class="hero">
        <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
        <h2>Dashboard</h2>
        <p>Create a team to see its dashboard.</p>
    </section>
    <p class="empty">
        You are not in a team yet. <a href="new_team.php">Create your first team</a>.
    </p>
    <?php
    page_footer();
    exit;
}

$team = $access['team'];
$canManage = $access['can_manage'];

if ($canManage) {
    $stmt = $conn->prepare(
        'SELECT id, name, due_date, status, priority, assignee, progress
         FROM items
         WHERE team_id = ?
         ORDER BY FIELD(status, "progress", "todo", "done"), due_date IS NULL, due_date, id DESC'
    );
    $stmt->bind_param('i', $teamId);
} else {
    $stmt = $conn->prepare(
        'SELECT id, name, due_date, status, priority, assignee, progress
         FROM items
         WHERE team_id = ? AND assignee_id = ?
         ORDER BY FIELD(status, "progress", "todo", "done"), due_date IS NULL, due_date, id DESC'
    );
    $stmt->bind_param('ii', $teamId, $userId);
}

$stmt->execute();
$tasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$counts = ['todo' => 0, 'progress' => 0, 'done' => 0];

foreach ($tasks as $task) {
    $status = (string) ($task['status'] ?? 'todo');
    $counts[$status] = ($counts[$status] ?? 0) + 1;
}

$total = count($tasks);
$percent = $total > 0 ? (int) round($counts['done'] / $total * 100) : 0;
$doneDeg = $total > 0 ? (int) round($counts['done'] / $total * 360) : 0;
$progressDeg = $total > 0 ? (int) round($counts['progress'] / $total * 360) : 0;

$pie = $total > 0
    ? 'conic-gradient(var(--ok) 0deg ' . $doneDeg . 'deg, '
        . 'var(--warn) ' . $doneDeg . 'deg ' . ($doneDeg + $progressDeg) . 'deg, '
        . 'var(--border) ' . ($doneDeg + $progressDeg) . 'deg 360deg)'
    : 'conic-gradient(var(--border) 0deg 360deg)';

page_header('Dashboard · ' . $team['name'], $user);
?>

<section class="hero">
    <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
    <h2><?= e($team['name']) ?> dashboard</h2>
    <p>
        <?= $canManage
            ? 'See where every team task stands and what needs attention.'
            : 'Your assigned work in this team.' ?>
    </p>
</section>

<?php if (count($teams) > 1): ?>
    <div class="card-head">
        <h3>Switch team</h3>
        <a href="teams.php">All my teams &rarr;</a>
    </div>
    <ul class="channel-list" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px">
        <?php foreach ($teams as $t): ?>
            <li>
                <a class="btn btn-small <?= (int) $t['id'] === $teamId ? '' : 'btn-secondary' ?>"
                   href="dashboard.php?team=<?= (int) $t['id'] ?>"><?= e($t['name']) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="chart-card" aria-labelledby="completion-heading">
    <div class="card-head">
        <h3 id="completion-heading">Project completion</h3>
        <a href="crud.php?team=<?= $teamId ?>">Manage tasks &rarr;</a>
    </div>
    <div class="pie-wrap">
        <div class="pie" id="project-pie" role="img"
             aria-label="Team completion: <?= $percent ?> percent"
             style="background: <?= e($pie) ?>">
            <span class="pie-center"><strong><?= $percent ?>%</strong><small>complete</small></span>
        </div>
        <ul class="pie-legend">
            <li><span class="legend-dot done"></span>Complete <strong><?= $counts['done'] ?></strong></li>
            <li><span class="legend-dot progress"></span>In progress <strong><?= $counts['progress'] ?></strong></li>
            <li><span class="legend-dot todo"></span>To do <strong><?= $counts['todo'] ?></strong></li>
        </ul>
    </div>
</section>

<section aria-labelledby="dash-tasks-heading">
    <div class="card-head">
        <h3 id="dash-tasks-heading">Task cards</h3>
        <?php if ($canManage): ?>
            <a href="crud.php?team=<?= $teamId ?>#add">Add a task &rarr;</a>
        <?php endif; ?>
    </div>

    <?php if ($total === 0): ?>
        <p class="empty">
            <?= $canManage ? 'No tasks in this team yet.' : 'Nothing assigned to you in this team yet.' ?>
        </p>
    <?php else: ?>
        <ul class="task-cards">
            <?php foreach ($tasks as $task): ?>
                <?php
                $status = (string) ($task['status'] ?? 'todo');
                $priority = (string) ($task['priority'] ?? 'medium');
                ?>
                <li class="task-card <?= $status === 'done' ? 'is-complete' : '' ?>">
                    <span class="task-check" aria-hidden="true"></span>
                    <div>
                        <strong><a href="task.php?id=<?= (int) $task['id'] ?>"><?= e($task['name']) ?></a></strong>
                        <small>
                            <?= e((string) ($task['assignee'] ?? '')) ?: 'Unassigned' ?>
                            &middot;
                            <?= e(task_due_pill($task['due_date'] ?? null)[1]) ?>
                        </small>
                    </div>
                    <span class="priority <?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span>
                    <span class="status <?= e(task_status_class($status)) ?>"><?= e(task_status_label($status)) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section aria-labelledby="task-list-heading">
    <div class="card-head">
        <h3 id="task-list-heading">Task list</h3>
        <a href="team.php?id=<?= $teamId ?>">Team page &rarr;</a>
    </div>

    <?php if ($total === 0): ?>
        <p class="empty">Nothing to show yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>Assignee</th>
                        <th>Priority</th>
                        <th>Progress</th>
                        <th>Due</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tasks as $task): ?>
                        <?php
                        $status = (string) ($task['status'] ?? 'todo');
                        $priority = (string) ($task['priority'] ?? 'medium');
                        $pct = task_progress($task);
                        [$dueClass, $dueLabel] = task_due_pill($task['due_date'] ?? null);
                        ?>
                        <tr>
                            <td><a href="task.php?id=<?= (int) $task['id'] ?>"><?= e($task['name']) ?></a></td>
                            <td><?= e((string) ($task['assignee'] ?? '')) ?: '—' ?></td>
                            <td><span class="priority <?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span></td>
                            <td>
                                <div class="progress">
                                    <div class="progress-track">
                                        <div class="progress-fill <?= $pct >= 100 ? 'is-done' : '' ?>"
                                             style="width: <?= $pct ?>%"></div>
                                    </div>
                                    <span class="progress-value"><?= $pct ?>%</span>
                                </div>
                            </td>
                            <td><span class="pill <?= e($dueClass) ?>"><?= e($dueLabel) ?></span></td>
                            <td><span class="status <?= e(task_status_class($status)) ?>"><?= e(task_status_label($status)) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php page_footer(); ?>
