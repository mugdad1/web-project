<?php
declare(strict_types=1);

/**
 * Task board.
 *
 *   crud.php?team=5  -> one team's board. The team admin can add/edit/delete
 *                       every task; a member only sees tasks assigned to them.
 *   crud.php         -> "My tasks" across every team the user belongs to.
 *
 * Tasks belong to exactly one team, so the board is always team-scoped.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];
$actorName = user_full_name($user);
$isGlobalAdmin = ($user['role'] ?? '') === 'admin';

$teamId = (int) ($_GET['team'] ?? $_POST['team'] ?? 0);
$team = null;
$canManage = false;
$myRole = null;

if ($teamId > 0) {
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
    $canManage = $access['can_manage'];
    $myRole = $access['role'];
}

$myTeams = user_teams($conn, $userId);
$myTeamIds = array_map(static fn (array $t): int => (int) $t['id'], $myTeams);
$adminTeams = array_values(array_filter(
    $myTeams,
    static fn (array $t): bool => $t['role'] === 'admin'
));

/* ---------- POST actions ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = (string) ($_POST['action'] ?? '');

    $taskId = (int) ($_POST['id'] ?? 0);
    $task = null;

    if ($taskId > 0) {
        $stmt = $conn->prepare(
            'SELECT i.id, i.team_id, i.name, i.status, i.priority, i.progress,
                    i.assignee, i.assignee_id, t.name AS team_name
             FROM items i
             LEFT JOIN teams t ON t.id = i.team_id
             WHERE i.id = ? LIMIT 1'
        );
        $stmt->bind_param('i', $taskId);
        $stmt->execute();
        $task = $stmt->get_result()->fetch_assoc();
    }

    $targetTeamId = $task ? (int) $task['team_id'] : $teamId;
    $targetCanManage = $targetTeamId > 0 && can_manage_team($conn, $targetTeamId, $user);

    if ($action === 'create' || $action === 'update') {
        if (!$canManage || $team === null) {
            flash('Only the team admin can add or edit tasks.', 'error');
            redirect($teamId > 0 ? 'crud.php?team=' . $teamId : 'crud.php');
        }

        if ($action === 'update' && (!$task || (int) $task['team_id'] !== $teamId)) {
            flash('Task not found in this team.', 'error');
            redirect('crud.php?team=' . $teamId);
        }

        $name = post('name');
        $description = post('description');
        $due = post('due_date');
        $status = post('status');
        $priority = post('priority');
        $assigneeId = (int) post('assignee_id');

        $errors = [];

        if ($name === '') {
            $errors[] = 'Task title is required.';
        } elseif (mb_strlen($name) > 120) {
            $errors[] = 'Task title is too long (max 120 characters).';
        }
        if (mb_strlen($description) > 2000) {
            $errors[] = 'Description is too long (max 2000 characters).';
        }
        if (!in_array($status, ['todo', 'progress', 'done'], true)) {
            $errors[] = 'Choose a valid status.';
        }
        if (!in_array($priority, ['low', 'medium', 'high'], true)) {
            $errors[] = 'Choose a valid priority.';
        }
        if ($due !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $due);

            if (!$date || $date->format('Y-m-d') !== $due) {
                $errors[] = 'Use a valid due date in YYYY-MM-DD format.';
            }
        }
        $assigneeName = null;

        if ($assigneeId > 0) {
            $stmt = $conn->prepare(
                'SELECT u.first_name, u.last_name
                 FROM team_members tm
                 JOIN users u ON u.id = tm.user_id
                 WHERE tm.team_id = ? AND tm.user_id = ? LIMIT 1'
            );
            $stmt->bind_param('ii', $teamId, $assigneeId);
            $stmt->execute();
            $person = $stmt->get_result()->fetch_assoc();

            if (!$person) {
                $errors[] = 'Choose an assignee from this team.';
            } else {
                $assigneeName = trim($person['first_name'] . ' ' . $person['last_name']);
            }
        }

        // Progress follows the status. A task that is still in progress keeps
        // whatever percentage it already had; the board and task page are
        // where the percentage is fine-tuned.
        if ($status === 'done') {
            $progress = 100;
        } elseif ($status === 'todo') {
            $progress = 0;
        } elseif ($action === 'update' && $task !== null) {
            $progress = task_status_progress('progress', (int) $task['progress']);
        } else {
            $progress = 50;
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash($error, 'error');
            }
            redirect('crud.php?team=' . $teamId . ($action === 'update' ? '&edit=' . $taskId : '') . '#add');
        }

        $dueValue = $due === '' ? null : $due;
        $assigneeValue = $assigneeId > 0 ? $assigneeId : null;

        if ($action === 'create') {
            $stmt = $conn->prepare(
                'INSERT INTO items
                    (team_id, name, due_date, description, status, priority,
                     assignee, assignee_id, progress)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param(
                'issssssii',
                $teamId,
                $name,
                $dueValue,
                $description,
                $status,
                $priority,
                $assigneeName,
                $assigneeValue,
                $progress
            );
            $stmt->execute();
            $newTaskId = (int) $conn->insert_id;

            if ($assigneeValue !== null && (int) $assigneeValue !== $userId) {
                notify_user(
                    $conn,
                    (int) $assigneeValue,
                    $actorName . ' assigned you the task "' . $name . '" in "'
                        . (string) ($team['name'] ?? 'the team') . '".',
                    'task.php?id=' . $newTaskId
                );
            }

            flash('Task created.');
            redirect('crud.php?team=' . $teamId);
        }

        $oldAssigneeId = (int) ($task['assignee_id'] ?? 0);

        $stmt = $conn->prepare(
            'UPDATE items
             SET name = ?, due_date = ?, description = ?, status = ?, priority = ?,
                 assignee = ?, assignee_id = ?, progress = ?
             WHERE id = ? AND team_id = ?'
        );
        $stmt->bind_param(
            'ssssssiiii',
            $name,
            $dueValue,
            $description,
            $status,
            $priority,
            $assigneeName,
            $assigneeValue,
            $progress,
            $taskId,
            $teamId
        );
        $stmt->execute();

        if (
            $assigneeValue !== null
            && (int) $assigneeValue !== $oldAssigneeId
            && (int) $assigneeValue !== $userId
        ) {
            notify_user(
                $conn,
                (int) $assigneeValue,
                $actorName . ' assigned you the task "' . $name . '" in "'
                    . (string) ($team['name'] ?? 'the team') . '".',
                'task.php?id=' . $taskId
            );
        }

        flash($stmt->affected_rows > 0 ? 'Task updated.' : 'No changes were saved.');
        redirect('crud.php?team=' . $teamId);
    }

    if ($action === 'assign') {
        if (!$task) {
            flash('Task not found.', 'error');
            redirect($teamId > 0 ? 'crud.php?team=' . $teamId : 'crud.php');
        }

        if (!$targetCanManage) {
            flash('Only the team admin can assign tasks.', 'error');
            redirect('crud.php?team=' . $targetTeamId);
        }

        $assigneeId = (int) post('assignee_id');
        $assigneeName = null;

        if ($assigneeId > 0) {
            $stmt = $conn->prepare(
                'SELECT u.first_name, u.last_name
                 FROM team_members tm
                 JOIN users u ON u.id = tm.user_id
                 WHERE tm.team_id = ? AND tm.user_id = ? LIMIT 1'
            );
            $stmt->bind_param('ii', $targetTeamId, $assigneeId);
            $stmt->execute();
            $person = $stmt->get_result()->fetch_assoc();

            if (!$person) {
                flash('Choose an assignee from this team.', 'error');
                redirect('crud.php?team=' . $targetTeamId);
            }

            $assigneeName = trim($person['first_name'] . ' ' . $person['last_name']);
        }

        $assigneeValue = $assigneeId > 0 ? $assigneeId : null;
        $stmt = $conn->prepare('UPDATE items SET assignee = ?, assignee_id = ? WHERE id = ?');
        $stmt->bind_param('sii', $assigneeName, $assigneeValue, $taskId);
        $stmt->execute();

        if (
            $assigneeValue !== null
            && (int) $assigneeValue !== $userId
            && (int) $assigneeValue !== (int) ($task['assignee_id'] ?? 0)
        ) {
            notify_user(
                $conn,
                (int) $assigneeValue,
                $actorName . ' assigned you the task "' . (string) ($task['name'] ?? '')
                    . '" in "' . (string) ($task['team_name'] ?? 'the team') . '".',
                'task.php?id=' . $taskId
            );
        }

        flash($assigneeId > 0 ? 'Task assigned to ' . $assigneeName . '.' : 'Task is now unassigned.');
        redirect('crud.php?team=' . $targetTeamId);
    }

    if ($action === 'status') {
        $status = post('status');

        if (!$task || !in_array($status, ['todo', 'progress', 'done'], true)) {
            flash('Task not found.', 'error');
            redirect($teamId > 0 ? 'crud.php?team=' . $teamId : 'crud.php');
        }

        $isAssignee = (int) ($task['assignee_id'] ?? 0) === $userId;
        $isTeamMember = (int) $task['team_id'] > 0
            && team_role($conn, (int) $task['team_id'], $userId) !== null;

        if (!$targetCanManage && !($isAssignee && $isTeamMember)) {
            flash('You can only change the status of your own tasks.', 'error');
            redirect('crud.php?team=' . $targetTeamId);
        }

        $progress = task_status_progress($status, (int) ($task['progress'] ?? 0));

        $stmt = $conn->prepare('UPDATE items SET status = ?, progress = ? WHERE id = ?');
        $stmt->bind_param('sii', $status, $progress, $taskId);
        $stmt->execute();

        notify_task_progress(
            $conn,
            $task,
            $userId,
            $actorName,
            'changed the status to ' . task_status_label($status) . ' for'
        );

        flash($status === 'done' ? 'Task marked complete.' : 'Task status updated.');
        redirect('crud.php?team=' . $targetTeamId);
    }

    if ($action === 'progress') {
        $value = max(0, min(100, (int) post('progress')));

        if (!$task) {
            flash('Task not found.', 'error');
            redirect($teamId > 0 ? 'crud.php?team=' . $teamId : 'crud.php');
        }

        $isAssignee = (int) ($task['assignee_id'] ?? 0) === $userId;
        $isTeamMember = (int) $task['team_id'] > 0
            && team_role($conn, (int) $task['team_id'], $userId) !== null;

        if (!$targetCanManage && !($isAssignee && $isTeamMember)) {
            flash('You can only change the progress of your own tasks.', 'error');
            redirect('crud.php?team=' . $targetTeamId);
        }

        $newStatus = $value >= 100 ? 'done' : ($value <= 0 ? 'todo' : 'progress');

        $stmt = $conn->prepare('UPDATE items SET progress = ?, status = ? WHERE id = ?');
        $stmt->bind_param('isi', $value, $newStatus, $taskId);
        $stmt->execute();

        notify_task_progress(
            $conn,
            $task,
            $userId,
            $actorName,
            'updated progress to ' . $value . '% on'
        );

        flash('Progress updated to ' . $value . '%.');
        redirect('crud.php?team=' . $targetTeamId);
    }

    if ($action === 'delete') {
        if (!$targetCanManage) {
            flash('Only the team admin can delete tasks.', 'error');
            redirect('crud.php?team=' . $targetTeamId);
        }

        $stmt = $conn->prepare('DELETE FROM items WHERE id = ? AND team_id = ?');
        $stmt->bind_param('ii', $taskId, $targetTeamId);
        $stmt->execute();

        flash($stmt->affected_rows > 0 ? 'Task deleted.' : 'Task not found.');
        redirect('crud.php?team=' . $targetTeamId);
    }

    redirect($teamId > 0 ? 'crud.php?team=' . $teamId : 'crud.php');
}

/* ---------- edit form data ---------- */

$editing = null;

if ($canManage && isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];

    if ($editId > 0) {
        $stmt = $conn->prepare(
            'SELECT id, name, due_date, description, status, priority,
                    assignee, assignee_id, progress
             FROM items WHERE id = ? AND team_id = ? LIMIT 1'
        );
        $stmt->bind_param('ii', $editId, $teamId);
        $stmt->execute();
        $editing = $stmt->get_result()->fetch_assoc() ?: null;
    }
}

/* ---------- SELECT ---------- */

if ($teamId > 0) {
    if ($canManage) {
        $stmt = $conn->prepare(
            'SELECT id, name, due_date, description, status, priority,
                    assignee, assignee_id, progress
             FROM items
             WHERE team_id = ?
             ORDER BY FIELD(status, "progress", "todo", "done"), due_date IS NULL, due_date, id DESC'
        );
        $stmt->bind_param('i', $teamId);
    } else {
        $stmt = $conn->prepare(
            'SELECT id, name, due_date, description, status, priority,
                    assignee, assignee_id, progress
             FROM items
             WHERE team_id = ? AND assignee_id = ?
             ORDER BY FIELD(status, "progress", "todo", "done"), due_date IS NULL, due_date, id DESC'
        );
        $stmt->bind_param('ii', $teamId, $userId);
    }

    $stmt->execute();
    $tasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} else {
    if ($myTeamIds === []) {
        $tasks = [];
    } else {
        $placeholders = implode(',', array_fill(0, count($myTeamIds), '?'));
        $types = 'i' . str_repeat('i', count($myTeamIds));
        $params = array_merge([$userId], $myTeamIds);

        $stmt = $conn->prepare(
            'SELECT i.id, i.team_id, i.name, i.due_date, i.description, i.status,
                    i.priority, i.assignee, i.assignee_id, i.progress, t.name AS team_name
             FROM items i
             JOIN teams t ON t.id = i.team_id
             WHERE i.assignee_id = ? AND i.team_id IN (' . $placeholders . ')
             ORDER BY FIELD(i.status, "progress", "todo", "done"),
                      i.due_date IS NULL, i.due_date, i.id DESC'
        );
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $tasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

$counts = ['todo' => 0, 'progress' => 0, 'done' => 0];
$overdue = 0;

foreach ($tasks as $task) {
    $status = (string) ($task['status'] ?? 'todo');
    $counts[$status] = ($counts[$status] ?? 0) + 1;

    if ($status !== 'done' && !empty($task['due_date'])) {
        $days = (int) (new DateTimeImmutable('today'))
            ->diff(new DateTimeImmutable($task['due_date']))
            ->format('%r%a');

        if ($days < 0) {
            $overdue++;
        }
    }
}

$allTaskCount = count($tasks);
$q = trim((string) ($_GET['q'] ?? ''));

if ($q !== '') {
    $tasks = array_values(array_filter(
        $tasks,
        static function (array $task) use ($q): bool {
            $haystack = ($task['name'] ?? '') . ' ' . ($task['description'] ?? '')
                . ' ' . ($task['assignee'] ?? '') . ' ' . ($task['team_name'] ?? '');

            return mb_stripos($haystack, $q, 0, 'UTF-8') !== false;
        }
    ));
}

$activeTasks = array_values(array_filter(
    $tasks,
    static fn (array $task): bool => ($task['status'] ?? 'todo') !== 'done'
));
$completedTasks = array_values(array_filter(
    $tasks,
    static fn (array $task): bool => ($task['status'] ?? 'todo') === 'done'
));

$pageTitle = $team !== null ? 'Tasks · ' . $team['name'] : 'My tasks';
page_header($pageTitle, $user);

$members = $team !== null ? team_members($conn, $teamId) : [];
$memberIds = array_map(static fn (array $m): int => (int) $m['user_id'], $members);
$selectedAssignee = $editing !== null
    ? (int) ($editing['assignee_id'] ?? 0)
    : (in_array($userId, $memberIds, true) ? $userId : 0);
?>

<section class="hero">
    <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
    <h2><?= $team !== null ? e($team['name']) : 'My tasks' ?></h2>
    <p>
        <?php if ($team !== null): ?>
            <?= $canManage
                ? 'Everything in this team. Add tasks, assign them and follow progress.'
                : 'The tasks your team admin assigned to you.' ?>
        <?php elseif ($adminTeams !== []): ?>
            Everything assigned to you across your teams. Open a team you manage
            to see every task in it.
        <?php else: ?>
            Everything assigned to you across your teams.
        <?php endif; ?>
    </p>
</section>

<?php if ($team === null && $myTeams !== []): ?>
    <div class="card-head">
        <h3>Jump to a team</h3>
        <a href="teams.php">All my teams &rarr;</a>
    </div>
    <ul class="team-grid">
        <?php foreach ($myTeams as $t): ?>
            <li class="team-card">
                <div class="team-card-head">
                    <span class="team-mark" aria-hidden="true"><?= e(strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></span>
                    <div>
                        <strong><a href="crud.php?team=<?= (int) $t['id'] ?>"><?= e($t['name']) ?></a></strong>
                        <small>
                            <?= e($t['role']) ?> &middot;
                            <?= (int) (($isGlobalAdmin || $t['role'] === 'admin') ? $t['tasks'] : $t['my_tasks']) ?> tasks
                        </small>
                    </div>
                </div>
                <div class="row">
                    <a class="btn btn-small" href="crud.php?team=<?= (int) $t['id'] ?>">Open tasks</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<ul class="stats">
    <li>Total tasks <strong><?= $allTaskCount ?></strong></li>
    <li>In progress <strong><?= $counts['progress'] ?></strong></li>
    <li>Complete <strong><?= $counts['done'] ?></strong></li>
    <li>Overdue <strong><?= $overdue ?></strong></li>
</ul>

<div class="home-grid">
    <div class="home-col">
        <section class="card" aria-labelledby="task-list-heading">
            <div class="card-head">
                <h3 id="task-list-heading">
                    Task list (<?= $allTaskCount ?><?php if ($q !== ''): ?>, <?= count($tasks) ?> matching<?php endif; ?>)
                </h3>
                <?php if ($team !== null && $canManage): ?>
                    <a href="crud.php?team=<?= $teamId ?>#add">Add a task &rarr;</a>
                <?php endif; ?>
            </div>

            <form class="task-search" method="get" action="crud.php">
                <?php if ($team !== null): ?>
                    <input type="hidden" name="team" value="<?= $teamId ?>">
                <?php endif; ?>
                <label class="sr-only" for="q">Search tasks</label>
                <input type="search" id="q" name="q" class="search-pill"
                       placeholder="Search tasks, assignee..." value="<?= e($q) ?>">
                <button class="btn btn-small btn-secondary" type="submit">Search</button>
                <?php if ($q !== ''): ?>
                    <a class="btn btn-small btn-secondary"
                       href="crud.php<?= $team !== null ? '?team=' . $teamId : '' ?>">Clear</a>
                <?php endif; ?>
            </form>

            <?php if ($tasks === []): ?>
                <p class="empty">
                    <?php if ($team === null && $myTeams === []): ?>
                        You are not in a team yet. <a href="new_team.php">Create one</a> first.
                    <?php elseif ($q !== ''): ?>
                        No tasks match that search.
                    <?php elseif ($team !== null && !$canManage): ?>
                        Nothing is assigned to you in this team yet.
                    <?php elseif ($team === null): ?>
                        Nothing is assigned to you yet. Your team admin adds the tasks.
                    <?php else: ?>
                        No tasks yet. Add the first one.
                    <?php endif; ?>
                </p>
            <?php elseif ($activeTasks === []): ?>
                <p class="empty">All matching tasks are completed — see Completed tasks below.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table data-task-table>
                        <thead>
                            <tr>
                                <th>Task</th>
                                <?php if ($team === null): ?><th>Team</th><?php endif; ?>
                                <th>Assignee</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Due</th>
                                <th>Progress</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeTasks as $task): ?>
                                <?php
                                $status = (string) ($task['status'] ?? 'todo');
                                $priority = (string) ($task['priority'] ?? 'medium');
                                $pct = task_progress($task);
                                [$dueClass, $dueLabel] = task_due_pill($task['due_date'] ?? null);
                                $isMine = (int) ($task['assignee_id'] ?? 0) === $userId;
                                $taskCanManage = $canManage;
                                $rowTeamId = (int) ($task['team_id'] ?? $teamId);
                                $searchText = mb_strtolower(
                                    (string) (($task['name'] ?? '') . ' '
                                        . ($task['description'] ?? '') . ' '
                                        . ($task['assignee'] ?? '') . ' '
                                        . ($task['team_name'] ?? '')),
                                    'UTF-8'
                                );
                                ?>
                                <tr data-search="<?= e($searchText) ?>">
                                    <td>
                                        <a href="task.php?id=<?= (int) $task['id'] ?>">
                                            <strong><?= e($task['name']) ?></strong>
                                        </a>
                                        <?php if (!empty($task['description'])): ?>
                                            <div class="muted"><?= e($task['description']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($team === null): ?>
                                        <td>
                                            <a href="crud.php?team=<?= $rowTeamId ?>">
                                                <?= e((string) ($task['team_name'] ?? '')) ?>
                                            </a>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <?php if ($taskCanManage): ?>
                                            <form class="inline-form" method="post" action="crud.php">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="team" value="<?= $rowTeamId ?>">
                                                <input type="hidden" name="action" value="assign">
                                                <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                                <label class="sr-only" for="a-<?= (int) $task['id'] ?>">Assignee</label>
                                                <select id="a-<?= (int) $task['id'] ?>" name="assignee_id"
                                                        style="max-width:150px">
                                                    <option value="0">Unassigned</option>
                                                    <?php foreach ($members as $member): ?>
                                                        <option value="<?= (int) $member['user_id'] ?>"
                                                            <?= (int) ($task['assignee_id'] ?? 0) === (int) $member['user_id'] ? 'selected' : '' ?>>
                                                            <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button class="btn btn-small btn-secondary" type="submit">Assign</button>
                                            </form>
                                        <?php else: ?>
                                            <?= e((string) ($task['assignee'] ?? '')) ?: '—' ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="priority <?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span></td>
                                    <td><span class="status <?= e(task_status_class($status)) ?>"><?= e(task_status_label($status)) ?></span></td>
                                    <td>
                                        <span class="pill <?= e($dueClass) ?>"><?= e($dueLabel) ?></span>
                                        <?php if (!empty($task['due_date'])): ?>
                                            <div class="muted"><?= e(date('d M Y', strtotime($task['due_date']))) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="progress-bar">
                                            <div class="progress-track">
                                                <div class="progress-fill <?= $pct >= 100 ? 'is-done' : '' ?>"
                                                     style="width: <?= $pct ?>%"></div>
                                            </div>
                                            <span class="progress-value"><?= $pct ?>%</span>
                                        </div>

                                        <?php if ($taskCanManage || $isMine): ?>
                                            <form class="inline-form" method="post" action="crud.php"
                                                  style="margin-top:6px">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="team" value="<?= $rowTeamId ?>">
                                                <input type="hidden" name="action" value="progress">
                                                <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                                <label class="sr-only" for="p-<?= (int) $task['id'] ?>">Progress</label>
                                                <input type="number" id="p-<?= (int) $task['id'] ?>"
                                                       name="progress" min="0" max="100" step="5"
                                                       value="<?= $pct ?>" style="width:72px">
                                                <button class="btn btn-small btn-secondary" type="submit">Set</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="row">
                                            <?php if ($taskCanManage): ?>
                                                <a class="btn btn-small btn-secondary"
                                                   href="crud.php?team=<?= $rowTeamId ?>&edit=<?= (int) $task['id'] ?>#add">Edit</a>
                                            <?php endif; ?>

                                            <?php if ($taskCanManage || $isMine): ?>
                                                <form method="post" action="crud.php">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="team" value="<?= $rowTeamId ?>">
                                                    <input type="hidden" name="action" value="status">
                                                    <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                                    <input type="hidden" name="status" value="<?= $status === 'done' ? 'todo' : 'done' ?>">
                                                    <button class="btn btn-small" type="submit">
                                                        <?= $status === 'done' ? 'Reopen' : 'Done' ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($taskCanManage): ?>
                                                <form method="post" action="crud.php"
                                                      data-confirm="Delete this task?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="team" value="<?= $rowTeamId ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                                    <button class="btn btn-small btn-danger" type="submit">Delete</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($completedTasks !== []): ?>
            <section class="card completed-tasks" aria-labelledby="completed-tasks-heading" data-task-group>
                <div class="card-head">
                    <h3 id="completed-tasks-heading">Completed tasks (<?= count($completedTasks) ?>)</h3>
                </div>
                <div class="table-wrap">
                    <table data-task-table>
                        <thead>
                            <tr>
                                <th>Task</th>
                                <?php if ($team === null): ?><th>Team</th><?php endif; ?>
                                <th>Assignee</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($completedTasks as $task): ?>
                                <?php
                                $status = (string) ($task['status'] ?? 'done');
                                $priority = (string) ($task['priority'] ?? 'medium');
                                $isMine = (int) ($task['assignee_id'] ?? 0) === $userId;
                                $taskCanManage = $canManage;
                                $rowTeamId = (int) ($task['team_id'] ?? $teamId);
                                $searchText = mb_strtolower(
                                    (string) (($task['name'] ?? '') . ' '
                                        . ($task['description'] ?? '') . ' '
                                        . ($task['assignee'] ?? '') . ' '
                                        . ($task['team_name'] ?? '')),
                                    'UTF-8'
                                );
                                ?>
                                <tr class="is-completed" data-search="<?= e($searchText) ?>">
                                    <td>
                                        <a class="task-done-title" href="task.php?id=<?= (int) $task['id'] ?>">
                                            <strong><?= e($task['name']) ?></strong>
                                        </a>
                                        <?php if (!empty($task['description'])): ?>
                                            <div class="muted"><?= e($task['description']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($team === null): ?>
                                        <td>
                                            <a href="crud.php?team=<?= $rowTeamId ?>">
                                                <?= e((string) ($task['team_name'] ?? '')) ?>
                                            </a>
                                        </td>
                                    <?php endif; ?>
                                    <td><?= e((string) ($task['assignee'] ?? '')) ?: '—' ?></td>
                                    <td><span class="priority <?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span></td>
                                    <td><span class="status done"><?= e(task_status_label($status)) ?></span></td>
                                    <td>
                                        <div class="row">
                                            <?php if ($taskCanManage): ?>
                                                <a class="btn btn-small btn-secondary"
                                                   href="crud.php?team=<?= $rowTeamId ?>&edit=<?= (int) $task['id'] ?>#add">Edit</a>
                                            <?php endif; ?>
                                            <?php if ($taskCanManage || $isMine): ?>
                                                <form method="post" action="crud.php">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="team" value="<?= $rowTeamId ?>">
                                                    <input type="hidden" name="action" value="status">
                                                    <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                                    <input type="hidden" name="status" value="todo">
                                                    <button class="btn btn-small" type="submit">Reopen</button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($taskCanManage): ?>
                                                <form method="post" action="crud.php"
                                                      data-confirm="Delete this task?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="team" value="<?= $rowTeamId ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                                    <button class="btn btn-small btn-danger" type="submit">Delete</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <div class="home-col">
        <?php if ($team !== null && $canManage): ?>
            <section class="card" id="add" aria-labelledby="task-form-heading">
                <div class="card-head">
                    <h3 id="task-form-heading">
                        <?= $editing ? 'Edit task #' . (int) $editing['id'] : 'Add a task' ?>
                    </h3>
                    <?php if ($editing): ?>
                        <a href="crud.php?team=<?= $teamId ?>">Cancel edit</a>
                    <?php endif; ?>
                </div>

                <form method="post" action="crud.php?team=<?= $teamId ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="team" value="<?= $teamId ?>">
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?>
                        <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
                    <?php endif; ?>

                    <label for="name">Title *</label>
                    <input type="text" id="name" name="name" required maxlength="120"
                           placeholder="e.g. Build the landing page"
                           value="<?= e($editing['name'] ?? '') ?>">

                    <label for="description">Description</label>
                    <textarea id="description" name="description" maxlength="2000"
                              placeholder="What needs to be done?"><?= e($editing['description'] ?? '') ?></textarea>

                    <label for="assignee_id">Assignee</label>
                    <select id="assignee_id" name="assignee_id">
                        <option value="0">Unassigned</option>
                        <?php foreach ($members as $member): ?>
                            <option value="<?= (int) $member['user_id'] ?>"
                                <?= $selectedAssignee === (int) $member['user_id'] ? 'selected' : '' ?>>
                                <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                                (<?= e($member['role']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="due_date">Due date</label>
                    <input type="date" id="due_date" name="due_date"
                           value="<?= e($editing['due_date'] ?? '') ?>">

                    <label for="priority">Priority</label>
                    <select id="priority" name="priority">
                        <?php foreach (['low', 'medium', 'high'] as $priority): ?>
                            <option value="<?= $priority ?>"
                                <?= ($editing['priority'] ?? 'medium') === $priority ? 'selected' : '' ?>>
                                <?= e(ucfirst($priority)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <?php foreach (['todo', 'progress', 'done'] as $status): ?>
                            <option value="<?= $status ?>"
                                <?= ($editing['status'] ?? 'todo') === $status ? 'selected' : '' ?>>
                                <?= e(task_status_label($status)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="form-actions">
                        <button class="btn" type="submit">
                            <?= $editing ? 'Save changes' : 'Create task' ?>
                        </button>
                        <?php if ($editing): ?>
                            <a class="btn btn-secondary" href="crud.php?team=<?= $teamId ?>">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>
        <?php elseif ($team !== null): ?>
            <section class="card">
                <h3>How this team works</h3>
                <p class="muted">
                    Your team admin adds tasks and assigns them to you. You can
                    change the status of your own tasks and add notes on the task
                    page. Only the admin can edit or delete tasks.
                </p>
                <?php if ($canManage): ?>
                    <p><a class="btn btn-secondary" href="team.php?id=<?= $teamId ?>">Team page &rarr;</a></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="card" aria-labelledby="help-heading">
            <h3 id="help-heading">Team workflow</h3>
            <ul class="quick-actions">
                <li><span>To do</span><span class="status todo">Todo</span></li>
                <li><span>In progress</span><span class="status progress">Working</span></li>
                <li><span>Complete</span><span class="status done">Done</span></li>
            </ul>
            <p class="muted">
                Click a task title to open its details, change status and add notes.
            </p>
        </section>
    </div>
</div>

<?php page_footer(); ?>
