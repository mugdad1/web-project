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
$isGlobalAdmin = ($user['role'] ?? '') === 'admin';

$teamId = (int) ($_GET['team'] ?? 0);

/*
 * No team selected: show my dashboard across every team I belong to. This is
 * what a member lands on, so their teams and their tasks are always visible.
 */
if ($teamId === 0) {
    $teamIds = array_map(static fn (array $t): int => (int) $t['id'], $teams);
    $myTasks = [];

    if ($teamIds !== []) {
        $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
        $types = 'i' . str_repeat('i', count($teamIds));
        $params = array_merge([$userId], $teamIds);

        $stmt = $conn->prepare(
            'SELECT i.id, i.team_id, i.name, i.due_date, i.status, i.priority,
                    i.progress, t.name AS team_name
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
    $priorityCounts = ['high' => 0, 'medium' => 0, 'low' => 0];
    $overdue = 0;
    $dueSoon = 0;

    foreach ($myTasks as $task) {
        $status = (string) ($task['status'] ?? 'todo');
        $counts[$status] = ($counts[$status] ?? 0) + 1;

        $priority = (string) ($task['priority'] ?? 'medium');
        if (isset($priorityCounts[$priority])) {
            $priorityCounts[$priority]++;
        }

        if ($status !== 'done' && !empty($task['due_date'])) {
            $days = (int) (new DateTimeImmutable('today'))
                ->diff(new DateTimeImmutable($task['due_date']))
                ->format('%r%a');

            if ($days < 0) {
                $overdue++;
            } elseif ($days <= 7) {
                $dueSoon++;
            }
        }
    }

    $total = count($myTasks);
    $overall = $total > 0 ? (int) round($counts['done'] / $total * 100) : 0;
    $doneDeg = $total > 0 ? (int) round($counts['done'] / $total * 360) : 0;
    $progressDeg = $total > 0 ? (int) round($counts['progress'] / $total * 360) : 0;
    $pie = $total > 0
        ? 'conic-gradient(var(--ok) 0deg ' . $doneDeg . 'deg, '
            . 'var(--warn) ' . $doneDeg . 'deg ' . ($doneDeg + $progressDeg) . 'deg, '
            . 'var(--border) ' . ($doneDeg + $progressDeg) . 'deg 360deg)'
        : 'conic-gradient(var(--border) 0deg 360deg)';

    page_header('My dashboard', $user);
    ?>

    <section class="hero">
        <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
        <h2>My dashboard</h2>
        <p>Your tasks and teams, all in one place.</p>
    </section>

    <ul class="stats">
        <li>Assigned to me <strong><?= $total ?></strong></li>
        <li>To do <strong><?= $counts['todo'] ?></strong></li>
        <li>In progress <strong><?= $counts['progress'] ?></strong></li>
        <li>Complete <strong><?= $counts['done'] ?></strong></li>
        <li>Overdue <strong><?= $overdue ?></strong></li>
        <li>Due soon (7 days) <strong><?= $dueSoon ?></strong></li>
        <li>High priority <strong><?= $priorityCounts['high'] ?></strong></li>
    </ul>

    <?php if ($teams === []): ?>
        <p class="empty">
            You are not in a team yet.
            <a href="new_team.php">Create your first team</a> or ask a team admin to add you.
        </p>
    <?php else: ?>
        <div class="home-grid">
            <div class="home-col">
                <section class="card" aria-labelledby="my-tasks-heading">
                    <div class="card-head">
                        <h3 id="my-tasks-heading">My tasks across teams (<?= $total ?>)</h3>
                        <a href="crud.php">Open all &rarr;</a>
                    </div>

                    <?php if ($myTasks === []): ?>
                        <p class="empty">Nothing is assigned to you yet. Your team admin adds the tasks.</p>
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
                                            <td>
                                                <a href="dashboard.php?team=<?= (int) $task['team_id'] ?>">
                                                    <?= e($task['team_name']) ?>
                                                </a>
                                            </td>
                                            <td><span class="status <?= e(task_status_class($status)) ?>"><?= e(task_status_label($status)) ?></span></td>
                                            <td><span class="pill <?= e($dueClass) ?>"><?= e($dueLabel) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section aria-labelledby="dash-teams-heading">
                    <div class="card-head">
                        <h3 id="dash-teams-heading">My teams (<?= count($teams) ?>)</h3>
                        <a href="teams.php">All my teams &rarr;</a>
                    </div>

                    <ul class="team-grid">
                        <?php foreach ($teams as $t): ?>
                            <li class="team-card">
                                <div class="team-card-head">
                                    <span class="team-mark" aria-hidden="true"><?= e(strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></span>
                                    <div>
                                        <strong><a href="dashboard.php?team=<?= (int) $t['id'] ?>"><?= e($t['name']) ?></a></strong>
                                        <small><?= e($t['role']) ?> &middot; <?= (int) $t['members'] ?> members</small>
                                    </div>
                                </div>
                                <p class="team-counts">
                                    <?php if ($isGlobalAdmin || $t['role'] === 'admin'): ?>
                                        <span><strong><?= (int) $t['tasks'] ?></strong> tasks</span>
                                        <span><strong><?= (int) $t['my_tasks'] ?></strong> mine</span>
                                    <?php else: ?>
                                        <span><strong><?= (int) $t['my_tasks'] ?></strong> tasks</span>
                                    <?php endif; ?>
                                </p>
                                <div class="row">
                                    <a class="btn btn-small" href="dashboard.php?team=<?= (int) $t['id'] ?>">Dashboard</a>
                                    <a class="btn btn-small btn-secondary" href="crud.php?team=<?= (int) $t['id'] ?>">Tasks</a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            </div>

            <div class="home-col">
                <section class="chart-card" aria-labelledby="my-completion-heading">
                    <div class="card-head">
                        <h3 id="my-completion-heading">My completion</h3>
                    </div>
                    <div class="pie-wrap">
                        <div class="pie" role="img"
                             aria-label="My completion: <?= $overall ?> percent"
                             style="background: <?= e($pie) ?>">
                            <span class="pie-center"><strong><?= $overall ?>%</strong><small>complete</small></span>
                        </div>
                        <ul class="pie-legend">
                            <li><span class="legend-dot done"></span>Complete <strong><?= $counts['done'] ?></strong></li>
                            <li><span class="legend-dot progress"></span>In progress <strong><?= $counts['progress'] ?></strong></li>
                            <li><span class="legend-dot todo"></span>To do <strong><?= $counts['todo'] ?></strong></li>
                        </ul>
                    </div>
                </section>

                <section class="chart-card" aria-labelledby="my-priority-heading" style="margin-bottom:18px">
                    <div class="card-head">
                        <h3 id="my-priority-heading">Tasks by priority</h3>
                    </div>
                    <ul class="stat-bars">
                        <?php foreach (['high', 'medium', 'low'] as $priorityKey): ?>
                            <?php $priorityPct = $total > 0 ? (int) round($priorityCounts[$priorityKey] / $total * 100) : 0; ?>
                            <li>
                                <span><?= e(ucfirst($priorityKey)) ?></span>
                                <div class="progress">
                                    <div class="progress-track">
                                        <div class="progress-fill priority-fill <?= e($priorityKey) ?>" style="width: <?= $priorityPct ?>%"></div>
                                    </div>
                                    <span class="progress-value"><?= (int) $priorityCounts[$priorityKey] ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <section class="card" aria-labelledby="dash-quick-heading">
                    <h3 id="dash-quick-heading">Quick actions</h3>
                    <ul class="quick-actions">
                        <li><span>My tasks</span><a class="btn btn-small btn-secondary" href="crud.php">Open</a></li>
                        <li><span>Team chat</span><a class="btn btn-small btn-secondary" href="chat.php">Open</a></li>
                        <li><span>Create a team</span><a class="btn btn-small btn-secondary" href="new_team.php">New</a></li>
                        <li><span>My teams</span><a class="btn btn-small btn-secondary" href="teams.php">View</a></li>
                    </ul>
                </section>
            </div>
        </div>
    <?php endif; ?>

    <?php
    page_footer();
    exit;
}

$access = team_access($conn, $teamId, $user);

if ($access === null) {
    http_response_code(404);
    page_header('Team not found', $user);
    ?>
    <div class="card">
        <p class="flash error">That team does not exist, or you are not a member of it.</p>
        <p><a href="dashboard.php">Back to my dashboard</a></p>
    </div>
    <?php
    page_footer();
    exit;
}

$team = $access['team'];
$canManage = $access['can_manage'];
$completionTitle = $canManage ? 'Project completion' : 'Your completion';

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
$priorityCounts = ['high' => 0, 'medium' => 0, 'low' => 0];
$overdue = 0;
$dueSoon = 0;

foreach ($tasks as $task) {
    $status = (string) ($task['status'] ?? 'todo');
    $counts[$status] = ($counts[$status] ?? 0) + 1;

    $priority = (string) ($task['priority'] ?? 'medium');
    if (isset($priorityCounts[$priority])) {
        $priorityCounts[$priority]++;
    }

    if ($status !== 'done' && !empty($task['due_date'])) {
        $days = (int) (new DateTimeImmutable('today'))
            ->diff(new DateTimeImmutable($task['due_date']))
            ->format('%r%a');

        if ($days < 0) {
            $overdue++;
        } elseif ($days <= 7) {
            $dueSoon++;
        }
    }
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

$memberStats = [];
$unassignedCount = 0;

if ($canManage) {
    $stmt = $conn->prepare(
        'SELECT u.id, u.first_name, u.last_name, tm.role,
                COUNT(i.id) AS assigned,
                COALESCE(SUM(i.status = \'done\'), 0) AS done
         FROM team_members tm
         JOIN users u ON u.id = tm.user_id
         LEFT JOIN items i ON i.team_id = tm.team_id AND i.assignee_id = tm.user_id
         WHERE tm.team_id = ?
         GROUP BY u.id, u.first_name, u.last_name, tm.role
         ORDER BY u.first_name, u.last_name'
    );
    $stmt->bind_param('i', $teamId);
    $stmt->execute();
    $memberStats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS c FROM items WHERE team_id = ? AND assignee_id IS NULL'
    );
    $stmt->bind_param('i', $teamId);
    $stmt->execute();
    $unassignedCount = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
}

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

<?php if ($teams !== []): ?>
    <div class="card-head">
        <h3>Switch team</h3>
        <a href="dashboard.php">My dashboard &rarr;</a>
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

<ul class="stats" style="margin-bottom:18px">
    <li>Total tasks <strong><?= $total ?></strong></li>
    <li>To do <strong><?= $counts['todo'] ?></strong></li>
    <li>In progress <strong><?= $counts['progress'] ?></strong></li>
    <li>Complete <strong><?= $counts['done'] ?></strong></li>
    <li>Overdue <strong><?= $overdue ?></strong></li>
    <li>Due soon (7 days) <strong><?= $dueSoon ?></strong></li>
    <li>High priority <strong><?= $priorityCounts['high'] ?></strong></li>
    <?php if ($canManage): ?>
        <li>Unassigned <strong><?= $unassignedCount ?></strong></li>
    <?php endif; ?>
</ul>

<div class="dash-split">
<section class="chart-card" aria-labelledby="completion-heading">
    <div class="card-head">
        <h3 id="completion-heading"><?= e($completionTitle) ?></h3>
        <a href="crud.php?team=<?= $teamId ?>">
            <?= $canManage ? 'Manage tasks' : 'Open tasks' ?> &rarr;
        </a>
    </div>
    <div class="pie-wrap">
        <div class="pie" id="project-pie" role="img"
             aria-label="<?= e($completionTitle . ': ' . $percent . ' percent') ?>"
             style="background: <?= e($pie) ?>">
            <span class="pie-center"><strong><?= $percent ?>%</strong><small>complete</small></span>
        </div>
        <ul class="pie-legend">
            <li><span class="legend-dot done"></span>Complete <strong><?= $counts['done'] ?></strong></li>
            <li><span class="legend-dot progress"></span>In progress <strong><?= $counts['progress'] ?></strong></li>
            <li><span class="legend-dot todo"></span>To do <strong><?= $counts['todo'] ?></strong></li>
        </ul>
    </div>
    <p class="muted" style="margin-top:10px">
        Completion = tasks marked done &divide; all tasks shown.
    </p>
</section>

<section class="card" aria-labelledby="priority-heading">
    <div class="card-head">
        <h3 id="priority-heading">Tasks by priority</h3>
    </div>
    <ul class="stat-bars">
        <?php foreach (['high', 'medium', 'low'] as $priorityKey): ?>
            <?php $priorityPct = $total > 0 ? (int) round($priorityCounts[$priorityKey] / $total * 100) : 0; ?>
            <li>
                <span><?= e(ucfirst($priorityKey)) ?></span>
                <div class="progress">
                    <div class="progress-track">
                        <div class="progress-fill priority-fill <?= e($priorityKey) ?>" style="width: <?= $priorityPct ?>%"></div>
                    </div>
                    <span class="progress-value"><?= (int) $priorityCounts[$priorityKey] ?></span>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <p class="muted" style="margin-top:12px">
        <?= $overdue ?> overdue &middot; <?= $dueSoon ?> due within 7 days.
    </p>
</section>
</div>

<?php if ($canManage): ?>
<section class="card" aria-labelledby="member-completion-heading" style="margin-bottom:18px">
    <div class="card-head">
        <h3 id="member-completion-heading">Completion by member</h3>
    </div>
    <?php if ($memberStats === []): ?>
        <p class="empty">No members in this team yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Role</th>
                        <th>Assigned</th>
                        <th>Done</th>
                        <th>Completion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($memberStats as $member): ?>
                        <?php
                        $assigned = (int) $member['assigned'];
                        $memberDone = (int) $member['done'];
                        $memberPct = $assigned > 0
                            ? (int) round($memberDone / $assigned * 100)
                            : 0;
                        ?>
                        <tr>
                            <td><?= e(trim($member['first_name'] . ' ' . $member['last_name'])) ?></td>
                            <td><span class="tag"><?= e($member['role']) ?></span></td>
                            <td><?= $assigned ?></td>
                            <td><?= $memberDone ?></td>
                            <td>
                                <div class="progress">
                                    <div class="progress-track">
                                        <div class="progress-fill <?= $memberPct >= 100 ? 'is-done' : '' ?>"
                                             style="width: <?= $memberPct ?>%"></div>
                                    </div>
                                    <span class="progress-value"><?= $memberPct ?>%</span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($unassignedCount > 0): ?>
            <p class="muted">
                <?= $unassignedCount ?> unassigned
                task<?= $unassignedCount === 1 ? '' : 's' ?> not included in member rates.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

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
