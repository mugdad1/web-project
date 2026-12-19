<?php
declare(strict_types=1);

/**
 * Admin overview and user management for the stored data.
 *
 * The page is protected with HTTP Basic Authentication: open the URL and the
 * browser asks for a username and password. The credentials are checked
 * against the users table with password_verify(), and the account must have
 * role = 'admin'. No hard-coded password lives in this file.
 *
 * This is the built-in PHP prompt described in the course:
 *   header('WWW-Authenticate: Basic realm="...")   -> 401 + popup
 *   $_SERVER['PHP_AUTH_USER'] / PHP_AUTH_PW        -> what the user typed
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

header('Cache-Control: no-store, private');

// Some FastCGI setups put the header in HTTP_AUTHORIZATION instead of
// filling PHP_AUTH_USER / PHP_AUTH_PW. Normalise both cases.
if (!isset($_SERVER['PHP_AUTH_USER'])) {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    if (stripos($header, 'Basic ') === 0) {
        $decoded = base64_decode(substr($header, 6), true);

        if ($decoded !== false && str_contains($decoded, ':')) {
            [$basicUser, $basicPass] = explode(':', $decoded, 2);
            $_SERVER['PHP_AUTH_USER'] = $basicUser;
            $_SERVER['PHP_AUTH_PW'] = $basicPass;
        }
    }
}

$conn = db();
$user = basic_auth_admin($conn);
$adminId = (int) $user['id'];

/* ---------- admin actions (POST + CSRF + redirect) ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');
    $targetId = (int) post('user_id');

    if ($action === 'set_role' && $targetId > 0) {
        $role = post('role');

        $stmt = $conn->prepare('SELECT id, email, role FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $targetId);
        $stmt->execute();
        $target = $stmt->get_result()->fetch_assoc();

        $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM users WHERE role = 'admin'");
        $stmt->execute();
        $adminCount = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);

        if (!in_array($role, ['admin', 'member'], true)) {
            flash('Choose a valid role.', 'error');
        } elseif (!$target) {
            flash('That user no longer exists.', 'error');
        } elseif ($targetId === $adminId) {
            flash('You cannot change your own admin role.', 'error');
        } elseif ($target['role'] === 'admin' && $role === 'member' && $adminCount <= 1) {
            flash('Keep at least one site admin.', 'error');
        } else {
            $stmt = $conn->prepare('UPDATE users SET role = ? WHERE id = ?');
            $stmt->bind_param('si', $role, $targetId);
            $stmt->execute();
            flash('Role updated for ' . $target['email'] . '.');
        }
    } elseif ($action === 'delete_user' && $targetId > 0) {
        $stmt = $conn->prepare('SELECT id, email, role FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $targetId);
        $stmt->execute();
        $target = $stmt->get_result()->fetch_assoc();

        $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM users WHERE role = 'admin'");
        $stmt->execute();
        $adminCount = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);

        if (!$target) {
            flash('That user no longer exists.', 'error');
        } elseif ($targetId === $adminId) {
            flash('You cannot delete your own account here.', 'error');
        } elseif ($target['role'] === 'admin' && $adminCount <= 1) {
            flash('Keep at least one site admin.', 'error');
        } else {
            $conn->begin_transaction();

            try {
                // Foreign keys remove the user's teams/memberships/notes/etc.
                // Also clear the readable assignee snapshot on their tasks.
                $stmt = $conn->prepare(
                    'UPDATE items SET assignee = NULL WHERE assignee_id = ?'
                );
                $stmt->bind_param('i', $targetId);
                $stmt->execute();

                $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
                $stmt->bind_param('i', $targetId);
                $stmt->execute();

                $conn->commit();
                flash('User deleted: ' . $target['email'] . '.');
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Admin delete user failed: ' . $e->getMessage());
                flash('Could not delete that user. Please try again.', 'error');
            }
        }
    } else {
        flash('Unknown admin action.', 'error');
    }

    redirect('admin.php#users');
}

$users = $conn->query(
    'SELECT id, first_name, last_name, email, major, role, created_at
     FROM users
     ORDER BY id'
)->fetch_all(MYSQLI_ASSOC);

$resets = $conn->query(
    "SELECT r.id, r.user_id, u.email,
            r.expires_at, r.used_at, r.created_at,
            CASE
                WHEN r.used_at IS NOT NULL THEN 'used'
                WHEN r.expires_at <= NOW() THEN 'expired'
                ELSE 'active'
            END AS status
     FROM password_resets r
     LEFT JOIN users u ON u.id = r.user_id
     ORDER BY r.id DESC"
)->fetch_all(MYSQLI_ASSOC);

$tasks = $conn->query(
    'SELECT i.id, i.team_id, t.name AS team_name, i.name, i.due_date,
            i.description, i.status, i.priority, i.assignee, i.assignee_id, i.progress,
            i.created_at, i.updated_at
     FROM items i
     LEFT JOIN teams t ON t.id = i.team_id
     ORDER BY i.id DESC'
)->fetch_all(MYSQLI_ASSOC);

$notes = $conn->query(
    'SELECT n.id, n.item_id, i.name AS task_name, n.body, n.created_at,
            u.first_name, u.last_name
     FROM task_notes n
     LEFT JOIN items i ON i.id = n.item_id
     LEFT JOIN users u ON u.id = n.user_id
     ORDER BY n.id DESC'
)->fetch_all(MYSQLI_ASSOC);

$messages = $conn->query(
    'SELECT m.id, m.channel, m.body, m.created_at, u.email, t.name AS team_name
     FROM messages m
     LEFT JOIN users u ON u.id = m.user_id
     LEFT JOIN teams t ON t.id = m.team_id
     ORDER BY m.id DESC'
)->fetch_all(MYSQLI_ASSOC);

$chatChannels = $conn->query(
    'SELECT c.id, c.team_id, t.name AS team_name, c.name, c.created_at
     FROM chat_channels c
     LEFT JOIN teams t ON t.id = c.team_id
     ORDER BY c.team_id, c.id'
)->fetch_all(MYSQLI_ASSOC);

$teams = $conn->query(
    'SELECT t.id, t.name, t.created_at, u.email AS creator,
            (SELECT COUNT(*) FROM team_members tm2 WHERE tm2.team_id = t.id) AS members
     FROM teams t
     LEFT JOIN users u ON u.id = t.created_by
     ORDER BY t.id DESC'
)->fetch_all(MYSQLI_ASSOC);

$teamMembers = $conn->query(
    'SELECT tm.team_id, t.name AS team_name, tm.role,
            u.first_name, u.last_name, u.email
     FROM team_members tm
     LEFT JOIN teams t ON t.id = tm.team_id
     LEFT JOIN users u ON u.id = tm.user_id
     ORDER BY tm.team_id, u.first_name'
)->fetch_all(MYSQLI_ASSOC);

$notifications = $conn->query(
    'SELECT n.id, n.user_id, u.email, n.message, n.link, n.is_read, n.created_at
     FROM notifications n
     LEFT JOIN users u ON u.id = n.user_id
     ORDER BY n.id DESC'
)->fetch_all(MYSQLI_ASSOC);

$activeResets = count(array_filter($resets, static fn (array $r): bool => $r['status'] === 'active'));

page_header('Admin · all stored data', $user, false);
?>

<p class="muted">
    Admin view of the <code>web_project</code> database. All data comes straight
    from MariaDB with <code>SELECT</code> + <code>fetch_all()</code>; site admins
    can also change user roles and delete users below.
</p>

<div class="stats">
    <div class="stat"><a href="#users"><strong><?= count($users) ?></strong>Users</a></div>
    <div class="stat"><a href="#tasks"><strong><?= count($tasks) ?></strong>Tasks</a></div>
    <div class="stat"><a href="#messages"><strong><?= count($messages) ?></strong>Messages</a></div>
    <div class="stat"><a href="#channels"><strong><?= count($chatChannels) ?></strong>Channels</a></div>
    <div class="stat"><a href="#notifications"><strong><?= count($notifications) ?></strong>Notifications</a></div>
    <div class="stat"><a href="#teams"><strong><?= count($teams) ?></strong>Teams</a></div>
    <div class="stat"><a href="#resets"><strong><?= count($resets) ?></strong>Reset links</a></div>
    <div class="stat"><a href="#resets"><strong><?= $activeResets ?></strong>Active resets</a></div>
</div>

<h2 id="users">Users (<?= count($users) ?>)</h2>

<?php if ($users === []): ?>
    <div class="card"><p class="muted">No users yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Major</th>
                <th>Role</th>
                <th>Created</th>
                <th>Manage</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php $isSelf = (int) $u['id'] === $adminId; ?>
                <tr>
                    <td><?= (int) $u['id'] ?></td>
                    <td><?= e($u['first_name'] . ' ' . $u['last_name']) ?><?= $isSelf ? ' <span class="tag">you</span>' : '' ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td><?= $u['major'] === null || $u['major'] === '' ? '—' : e(major_label($u['major'])) ?></td>
                    <td><span class="pill <?= e($u['role']) ?>"><?= e($u['role']) ?></span></td>
                    <td><?= e($u['created_at']) ?></td>
                    <td>
                        <?php if ($isSelf): ?>
                            <span class="muted">current admin</span>
                        <?php else: ?>
                            <?php $nextRole = $u['role'] === 'admin' ? 'member' : 'admin'; ?>
                            <div class="row">
                                <form class="inline-form" method="post" action="admin.php#users">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="set_role">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="role" value="<?= e($nextRole) ?>">
                                    <button class="btn btn-small btn-secondary" type="submit">
                                        Make <?= e($nextRole) ?>
                                    </button>
                                </form>
                                <form class="inline-form" method="post" action="admin.php#users"
                                      data-confirm="<?= e('Delete ' . $u['email'] . '? Their teams will also be deleted.') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_user">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <button class="btn btn-small btn-danger" type="submit">Delete</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted">
        Passwords are one-way <code>password_hash()</code> values — they cannot
        be turned back into the original password. Deleting a user removes their
        owned teams, memberships, messages and notifications; tasks they were
        assigned to become unassigned.
    </p>
<?php endif; ?>

<h2 id="resets">Password reset links (<?= count($resets) ?>)</h2>

<?php if ($resets === []): ?>
    <div class="card"><p class="muted">No reset links requested yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>User</th>
                <th>Status</th>
                <th>Requested</th>
                <th>Expires</th>
                <th>Used at</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($resets as $r): ?>
                <tr>
                    <td><?= (int) $r['id'] ?></td>
                    <td><?= $r['email'] === null ? 'user #' . (int) $r['user_id'] : e($r['email']) ?></td>
                    <td><span class="pill <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
                    <td><?= e($r['created_at']) ?></td>
                    <td><?= e($r['expires_at']) ?></td>
                    <td><?= $r['used_at'] === null ? '—' : e($r['used_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted">
        Only the SHA-256 of each emailed token is stored; the raw token in the
        link is never kept in the database.
    </p>
<?php endif; ?>

<h2 id="tasks">Tasks (<?= count($tasks) ?>)</h2>

<?php if ($tasks === []): ?>
    <div class="card"><p class="muted">No tasks yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Team</th>
                <th>Task</th>
                <th>Assignee</th>
                <th>Priority</th>
                <th>Status</th>
                <th>Progress</th>
                <th>Due date</th>
                <th>Created</th>
                <th>Updated</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($tasks as $task): ?>
                <tr>
                    <td><?= (int) $task['id'] ?></td>
                    <td><?= $task['team_name'] === null ? '—' : e($task['team_name']) ?></td>
                    <td>
                        <?= e($task['name']) ?>
                        <?php if (!empty($task['description'])): ?>
                            <div class="muted"><?= nl2br(e($task['description'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= e((string) ($task['assignee'] ?? '')) ?: '—' ?></td>
                    <td><span class="pill <?= e($task['priority']) ?>"><?= e($task['priority']) ?></span></td>
                    <td><span class="pill <?= e(task_status_class($task['status'])) ?>"><?= e(task_status_label($task['status'])) ?></span></td>
                    <td><?= task_progress($task) ?>%</td>
                    <td><?= $task['due_date'] === null ? '—' : e($task['due_date']) ?></td>
                    <td><?= e($task['created_at']) ?></td>
                    <td><?= e($task['updated_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<h2 id="notes">Task notes (<?= count($notes) ?>)</h2>

<?php if ($notes === []): ?>
    <div class="card"><p class="muted">No task notes yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Task</th>
                <th>Author</th>
                <th>Note</th>
                <th>Created</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($notes as $note): ?>
                <tr>
                    <td><?= (int) $note['id'] ?></td>
                    <td><?= $note['task_name'] === null ? 'task #' . (int) $note['item_id'] : e($note['task_name']) ?></td>
                    <td><?= e(trim(($note['first_name'] ?? '') . ' ' . ($note['last_name'] ?? ''))) ?: '—' ?></td>
                    <td><?= nl2br(e($note['body'])) ?></td>
                    <td><?= e($note['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<h2 id="messages">Chat messages (<?= count($messages) ?>)</h2>

<?php if ($messages === []): ?>
    <div class="card"><p class="muted">No messages yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Team</th>
                <th>Channel</th>
                <th>User</th>
                <th>Message</th>
                <th>Created</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($messages as $message): ?>
                <tr>
                    <td><?= (int) $message['id'] ?></td>
                    <td><?= $message['team_name'] === null ? '—' : e($message['team_name']) ?></td>
                    <td>#<?= e($message['channel']) ?></td>
                    <td><?= e((string) ($message['email'] ?? '')) ?: '—' ?></td>
                    <td><?= nl2br(e($message['body'])) ?></td>
                    <td><?= e($message['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<h2 id="channels">Chat channels (<?= count($chatChannels) ?>)</h2>

<?php if ($chatChannels === []): ?>
    <div class="card"><p class="muted">No chat channels yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Team</th>
                <th>Channel</th>
                <th>Created</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($chatChannels as $channelRow): ?>
                <tr>
                    <td><?= (int) $channelRow['id'] ?></td>
                    <td><?= $channelRow['team_name'] === null ? '—' : e($channelRow['team_name']) ?></td>
                    <td>#<?= e($channelRow['name']) ?></td>
                    <td><?= e($channelRow['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<h2 id="notifications">Notifications (<?= count($notifications) ?>)</h2>

<?php if ($notifications === []): ?>
    <div class="card"><p class="muted">No notifications yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>User</th>
                <th>Message</th>
                <th>Link</th>
                <th>Read</th>
                <th>Created</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($notifications as $notification): ?>
                <tr>
                    <td><?= (int) $notification['id'] ?></td>
                    <td><?= e((string) ($notification['email'] ?? '')) ?: 'user #' . (int) $notification['user_id'] ?></td>
                    <td><?= e($notification['message']) ?></td>
                    <td><?= e((string) ($notification['link'] ?? '')) ?: '—' ?></td>
                    <td><?= (int) $notification['is_read'] === 1 ? 'yes' : 'no' ?></td>
                    <td><?= e($notification['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<h2 id="teams">Teams (<?= count($teams) ?>)</h2>

<?php if ($teams === []): ?>
    <div class="card"><p class="muted">No teams yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Team</th>
                <th>Creator</th>
                <th>Members</th>
                <th>Created</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($teams as $team): ?>
                <tr>
                    <td><?= (int) $team['id'] ?></td>
                    <td><?= e($team['name']) ?></td>
                    <td><?= e((string) ($team['creator'] ?? '')) ?: '—' ?></td>
                    <td><?= (int) $team['members'] ?></td>
                    <td><?= e($team['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<h2 id="team-members">Team members (<?= count($teamMembers) ?>)</h2>

<?php if ($teamMembers === []): ?>
    <div class="card"><p class="muted">No team members yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Team</th>
                <th>Member</th>
                <th>Email</th>
                <th>Role</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($teamMembers as $member): ?>
                <tr>
                    <td><?= e((string) ($member['team_name'] ?? '')) ?: 'team #' . (int) $member['team_id'] ?></td>
                    <td><?= e(trim(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? ''))) ?: '—' ?></td>
                    <td><?= e((string) ($member['email'] ?? '')) ?: '—' ?></td>
                    <td><span class="pill <?= e($member['role']) ?>"><?= e($member['role']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<p class="muted"><a href="crud.php">← Back to tasks</a></p>

<?php
page_footer();

/**
 * Sends the 401 + WWW-Authenticate headers that make the browser show its
 * username/password popup, then stops.
 */
function basic_auth_challenge(): never
{
    header('WWW-Authenticate: Basic realm="web-project admin", charset="UTF-8"');
    header('HTTP/1.1 401 Unauthorized');
    header('Content-Type: text/html; charset=UTF-8');

    echo '<!doctype html><html lang="en"><head><meta charset="UTF-8">'
        . '<title>Authentication required</title></head>'
        . '<body style="font-family:system-ui;padding:2rem">'
        . '<h1>Authentication required</h1>'
        . '<p>This page needs the admin email and password.</p>'
        . '</body></html>';

    exit;
}

/**
 * Checks the typed credentials against the users table. The account must
 * exist and have role = 'admin'.
 */
function basic_auth_admin(mysqli $conn): array
{
    $username = strtolower(trim((string) ($_SERVER['PHP_AUTH_USER'] ?? '')));
    $password = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');

    if ($username === '' || $password === '') {
        basic_auth_challenge();
    }

    $stmt = $conn->prepare(
        "SELECT id, first_name, last_name, email, role, password_hash
         FROM users
         WHERE email = ? AND role = 'admin'
         LIMIT 1"
    );
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        basic_auth_challenge();
    }

    return $admin;
}
