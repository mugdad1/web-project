<?php
declare(strict_types=1);

/**
 * Task details. A task belongs to a team, so only that team's members (and a
 * site admin) may open it. The assignee may change status/priority and add
 * notes; the team admin may do everything.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];
$actorName = user_full_name($user);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $conn->prepare(
    'SELECT i.id, i.team_id, i.name, i.due_date, i.description, i.status,
            i.priority, i.assignee, i.assignee_id, i.progress, i.created_at, i.updated_at,
            t.name AS team_name
     FROM items i
     LEFT JOIN teams t ON t.id = i.team_id
     WHERE i.id = ? LIMIT 1'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$task = $stmt->get_result()->fetch_assoc();

if (!$task || !can_view_task($conn, $task, $user)) {
    http_response_code(404);
    page_header('Task not found', $user);
    ?>
    <div class="card">
        <p class="flash error">That task does not exist, or it belongs to a team you are not in.</p>
        <p><a href="crud.php">Back to my tasks</a></p>
    </div>
    <?php
    page_footer();
    exit;
}

$taskTeamId = (int) ($task['team_id'] ?? 0);
$canManage = $taskTeamId > 0 && can_manage_team($conn, $taskTeamId, $user);
$isAssignee = (int) ($task['assignee_id'] ?? 0) === $userId;
$canWork = $canManage || $isAssignee;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'status' && $canWork) {
        $status = post('status');

        if (in_array($status, ['todo', 'progress', 'done'], true)) {
            $progress = task_status_progress($status, (int) ($task['progress'] ?? 0));

            $stmt = $conn->prepare('UPDATE items SET status = ?, progress = ? WHERE id = ?');
            $stmt->bind_param('sii', $status, $progress, $id);
            $stmt->execute();

            notify_task_progress(
                $conn,
                $task,
                $userId,
                $actorName,
                'changed the status to ' . task_status_label($status) . ' for'
            );

            flash('Status updated.');
        } else {
            flash('Choose a valid status.', 'error');
        }
    } elseif ($action === 'priority' && $canManage) {
        $priority = post('priority');

        if (in_array($priority, ['low', 'medium', 'high'], true)) {
            $stmt = $conn->prepare('UPDATE items SET priority = ? WHERE id = ?');
            $stmt->bind_param('si', $priority, $id);
            $stmt->execute();

            flash('Priority updated.');
        } else {
            flash('Choose a valid priority.', 'error');
        }
    } elseif ($action === 'finish' && $canWork) {
        $stmt = $conn->prepare("UPDATE items SET status = 'done', progress = 100 WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();

        notify_task_progress($conn, $task, $userId, $actorName, 'completed');

        flash('Task finished.');
    } elseif ($action === 'progress' && $canWork) {
        $value = max(0, min(100, (int) post('progress')));
        $newStatus = $value >= 100 ? 'done' : ($value <= 0 ? 'todo' : 'progress');

        $stmt = $conn->prepare('UPDATE items SET progress = ?, status = ? WHERE id = ?');
        $stmt->bind_param('isi', $value, $newStatus, $id);
        $stmt->execute();

        notify_task_progress(
            $conn,
            $task,
            $userId,
            $actorName,
            'updated progress to ' . $value . '% on'
        );

        flash('Progress updated to ' . $value . '%.');
    } elseif ($action === 'assignee' && $canManage) {
        $assigneeId = (int) post('assignee_id');
        $assigneeName = null;

        if ($assigneeId > 0) {
            $stmt = $conn->prepare(
                'SELECT u.first_name, u.last_name
                 FROM team_members tm
                 JOIN users u ON u.id = tm.user_id
                 WHERE tm.team_id = ? AND tm.user_id = ? LIMIT 1'
            );
            $stmt->bind_param('ii', $taskTeamId, $assigneeId);
            $stmt->execute();
            $person = $stmt->get_result()->fetch_assoc();

            if (!$person) {
                flash('Choose an assignee from this team.', 'error');
                redirect('task.php?id=' . $id);
            }

            $assigneeName = trim($person['first_name'] . ' ' . $person['last_name']);
        }

        $assigneeValue = $assigneeId > 0 ? $assigneeId : null;
        $stmt = $conn->prepare('UPDATE items SET assignee = ?, assignee_id = ? WHERE id = ?');
        $stmt->bind_param('sii', $assigneeName, $assigneeValue, $id);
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
                'task.php?id=' . $id
            );
        }

        flash($assigneeId > 0 ? 'Task assigned to ' . $assigneeName . '.' : 'Task is now unassigned.');
    } elseif ($action === 'note') {
        $body = post('body');

        if ($body === '') {
            flash('Write something before adding a note.', 'error');
        } elseif (mb_strlen($body) > 2000) {
            flash('Note is too long (max 2000 characters).', 'error');
        } else {
            $stmt = $conn->prepare(
                'INSERT INTO task_notes (item_id, user_id, body) VALUES (?, ?, ?)'
            );
            $stmt->bind_param('iis', $id, $userId, $body);
            $stmt->execute();

            notify_task_note($conn, $task, $userId, $actorName);

            flash('Note added.');
        }
    } else {
        flash('You cannot do that with this task.', 'error');
    }

    redirect('task.php?id=' . $id);
}

/* Re-read after POST redirect never reaches here, but refresh values. */
$stmt = $conn->prepare(
    'SELECT i.id, i.team_id, i.name, i.due_date, i.description, i.status,
            i.priority, i.assignee, i.assignee_id, i.progress, i.created_at, i.updated_at,
            t.name AS team_name
     FROM items i
     LEFT JOIN teams t ON t.id = i.team_id
     WHERE i.id = ? LIMIT 1'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$task = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare(
    'SELECT n.id, n.body, n.created_at, u.first_name, u.last_name
     FROM task_notes n
     JOIN users u ON u.id = n.user_id
     WHERE n.item_id = ?
     ORDER BY n.created_at DESC, n.id DESC'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$notes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$teamMembers = [];

if ($taskTeamId > 0) {
    $stmt = $conn->prepare(
        'SELECT u.id, u.first_name, u.last_name, tm.role
         FROM team_members tm
         JOIN users u ON u.id = tm.user_id
         WHERE tm.team_id = ?
         ORDER BY u.first_name, u.last_name'
    );
    $stmt->bind_param('i', $taskTeamId);
    $stmt->execute();
    $teamMembers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$status = (string) ($task['status'] ?? 'todo');
$priority = (string) ($task['priority'] ?? 'medium');
$pct = task_progress($task);
[$dueClass, $dueLabel] = task_due_pill($task['due_date'] ?? null);

page_header('Task details', $user);
?>

<section class="task-summary card" aria-labelledby="task-title">
    <div class="card-head">
        <h2 id="task-title"><?= e($task['name']) ?></h2>
        <a href="crud.php?team=<?= $taskTeamId ?>">Back to task board &rarr;</a>
    </div>

    <?php if (!empty($task['team_name'])): ?>
        <p class="muted">
            Team:
            <?php if ($canManage): ?>
                <a href="team.php?id=<?= $taskTeamId ?>"><?= e($task['team_name']) ?></a>
            <?php else: ?>
                <?= e($task['team_name']) ?>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($task['description'])): ?>
        <p><?= nl2br(e($task['description'])) ?></p>
    <?php endif; ?>

    <ul class="task-meta">
        <li>Status <span class="status <?= e(task_status_class($status)) ?>"><?= e(task_status_label($status)) ?></span></li>
        <li>Assigned to <strong><?= e((string) ($task['assignee'] ?? '')) ?: 'Unassigned' ?></strong></li>
        <li>Priority <span class="priority <?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span></li>
        <li>Due <strong><?= e($dueLabel) ?></strong></li>
        <li>Created <strong><?= e(date('d M Y', strtotime($task['created_at']))) ?></strong></li>
    </ul>

    <div class="progress-bar" style="margin-top:16px">
        <div class="progress-track">
            <div class="progress-fill <?= $pct >= 100 ? 'is-done' : '' ?>" style="width: <?= $pct ?>%"></div>
        </div>
        <span class="progress-value"><?= $pct ?>%</span>
    </div>

    <?php if ($canWork): ?>
        <div class="task-editors">
            <?php if ($canManage): ?>
                <form class="task-editor" method="post" action="task.php?id=<?= $id ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assignee">
                    <label for="task-assignee">Assignee</label>
                    <select id="task-assignee" name="assignee_id">
                        <option value="0">Unassigned</option>
                        <?php foreach ($teamMembers as $member): ?>
                            <option value="<?= (int) $member['id'] ?>"
                                <?= (int) ($task['assignee_id'] ?? 0) === (int) $member['id'] ? 'selected' : '' ?>>
                                <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-actions">
                        <button class="btn btn-small" type="submit">Save assignee</button>
                    </div>
                </form>
            <?php endif; ?>

            <form class="task-editor" method="post" action="task.php?id=<?= $id ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="status">
                <label for="task-status-select">Change status</label>
                <select id="task-status-select" name="status">
                    <?php foreach (['todo', 'progress', 'done'] as $option): ?>
                        <option value="<?= $option ?>" <?= $status === $option ? 'selected' : '' ?>>
                            <?= e(task_status_label($option)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-actions">
                    <button class="btn btn-small" type="submit">Save status</button>
                </div>
            </form>

            <?php if ($canManage): ?>
                <form class="task-editor" method="post" action="task.php?id=<?= $id ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="priority">
                    <label for="task-priority">Change priority</label>
                    <select id="task-priority" name="priority">
                        <?php foreach (['low', 'medium', 'high'] as $option): ?>
                            <option value="<?= $option ?>" <?= $priority === $option ? 'selected' : '' ?>>
                                <?= e(ucfirst($option)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-actions">
                        <button class="btn btn-small" type="submit">Save priority</button>
                    </div>
                </form>
            <?php endif; ?>

            <form class="task-editor" method="post" action="task.php?id=<?= $id ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="progress">
                <label for="task-progress">Progress (%)</label>
                <input type="number" id="task-progress" name="progress"
                       min="0" max="100" step="5" value="<?= $pct ?>">
                <div class="form-actions">
                    <button class="btn btn-small" type="submit">Save progress</button>
                </div>
            </form>
        </div>

        <div class="task-actions">
            <?php if ($status !== 'done'): ?>
                <form method="post" action="task.php?id=<?= $id ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="finish">
                    <button class="btn" type="submit">Finish task</button>
                </form>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <a class="btn btn-secondary"
                   href="crud.php?team=<?= $taskTeamId ?>&edit=<?= $id ?>#add">Edit in task board</a>
                <a class="btn btn-secondary"
                   href="team.php?id=<?= $taskTeamId ?>">Add or remove members</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<section aria-labelledby="notes-heading">
    <div class="card-head">
        <h3 id="notes-heading">Notes (<?= count($notes) ?>)</h3>
    </div>

    <?php if ($notes === []): ?>
        <p class="empty">No notes yet.</p>
    <?php else: ?>
        <ul class="note-list">
            <?php foreach ($notes as $note): ?>
                <li class="note-item">
                    <div class="note-head">
                        <p class="note-author">
                            <strong><?= e($note['first_name'] . ' ' . $note['last_name']) ?></strong>
                            <span class="muted"><?= e(date('d M Y H:i', strtotime($note['created_at']))) ?></span>
                        </p>
                    </div>
                    <div class="note-text"><?= nl2br(e($note['body'])) ?></div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form class="note-form" method="post" action="task.php?id=<?= $id ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="note">
        <label for="note-text">Add a note</label>
        <textarea id="note-text" name="body" rows="3" required maxlength="2000"
                  placeholder="Write an update for this task..."></textarea>
        <div class="form-actions">
            <button class="btn" type="submit">Add note</button>
        </div>
    </form>
</section>

<?php page_footer(); ?>
