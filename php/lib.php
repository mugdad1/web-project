<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Escape text before printing it into HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Read a trimmed POST value. */
function post(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

/** Redirect and stop. */
function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

/** Store a one-shot message for the next page. */
function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

/** Read and clear the one-shot message. */
function take_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    $known = (string) ($_SESSION['csrf'] ?? '');

    if ($known === '' || !hash_equals($known, $sent)) {
        http_response_code(419);
        exit('Invalid or expired form token. Go back and try again.');
    }
}

/* ---------- authentication ---------- */

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT id, first_name, last_name, email, major, role
         FROM users WHERE id = ? LIMIT 1'
    );
    $id = (int) $_SESSION['user_id'];
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    return $user ?: null;
}

function require_login(): array
{
    $user = current_user();

    if ($user === null) {
        flash('Please sign in first.', 'error');
        redirect('signin.php');
    }

    return $user;
}

/* ---------- task helpers (shared by home.php and crud.php) ---------- */

function task_status_label(string $status): string
{
    return match ($status) {
        'done' => 'Complete',
        'progress' => 'In progress',
        default => 'To do',
    };
}

function task_status_class(string $status): string
{
    return match ($status) {
        'done' => 'done',
        'progress' => 'progress',
        default => 'todo',
    };
}

function task_priority_label(string $priority): string
{
    return ucfirst($priority);
}

/** Human-readable major label from the stored code. */
function major_label(?string $major): string
{
    return match ((string) $major) {
        'cs' => 'Computer Science',
        'cn' => 'Computer Networks',
        'cis' => 'Computer Information Systems',
        'ce' => 'Computer Engineering',
        default => (string) ($major ?? ''),
    };
}

/** Percentage to show for a task (done = 100, todo = 0). */
function task_progress(array $task): int
{
    $status = (string) ($task['status'] ?? 'todo');

    if ($status === 'done') {
        return 100;
    }
    if ($status === 'todo') {
        return 0;
    }

    return max(0, min(100, (int) ($task['progress'] ?? 0)));
}

/** Small due-date pill: ['overdue'|'soon'|'scheduled'|'none', label]. */
function task_due_pill(?string $due): array
{
    if ($due === null || $due === '') {
        return ['none', 'No due date'];
    }

    $days = (int) (new DateTimeImmutable('today'))
        ->diff(new DateTimeImmutable($due))
        ->format('%r%a');

    if ($days < 0) {
        return ['overdue', 'Overdue'];
    }
    if ($days === 0) {
        return ['soon', 'Today'];
    }
    if ($days <= 3) {
        return ['soon', 'In ' . $days . ' day' . ($days === 1 ? '' : 's')];
    }

    return ['scheduled', date('d M Y', strtotime($due))];
}

/** The signed-in user's display name, used as the default assignee. */
function user_full_name(array $user): string
{
    return trim((string) ($user['first_name'] ?? '') . ' ' . (string) ($user['last_name'] ?? ''));
}

/** Absolute URL for links inside emails. */
function app_url(string $path = ''): string
{
    $cfg = require __DIR__ . '/config.php';

    return rtrim((string) $cfg['app_url'], '/') . '/' . ltrim($path, '/');
}

/* ---------- team helpers (shared by team.php, profile.php, new_team.php) ---------- */

/** The user's role inside a team, or null when they are not a member. */
function team_role(mysqli $conn, int $teamId, int $userId): ?string
{
    $stmt = $conn->prepare(
        'SELECT role FROM team_members WHERE team_id = ? AND user_id = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $teamId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    return $row['role'] ?? null;
}

/** How many admins a team has (used to protect the last one). */
function team_admin_count(mysqli $conn, int $teamId): int
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM team_members WHERE team_id = ? AND role = 'admin'"
    );
    $stmt->bind_param('i', $teamId);
    $stmt->execute();

    return (int) $stmt->get_result()->fetch_assoc()['c'];
}

/** All members of a team, admins first. */
function team_members(mysqli $conn, int $teamId): array
{
    $stmt = $conn->prepare(
        'SELECT tm.user_id, tm.role, u.first_name, u.last_name, u.email
         FROM team_members tm
         JOIN users u ON u.id = tm.user_id
         WHERE tm.team_id = ?
         ORDER BY tm.role, u.first_name, u.last_name'
    );
    $stmt->bind_param('i', $teamId);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Every team the user belongs to, with counts and their role. */
function user_teams(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare(
        'SELECT t.id, t.name, t.created_by, t.created_at, tm.role,
                (SELECT COUNT(*) FROM team_members tm2 WHERE tm2.team_id = t.id) AS members,
                (SELECT COUNT(*) FROM items i WHERE i.team_id = t.id) AS tasks,
                (SELECT COUNT(*) FROM items i
                  WHERE i.team_id = t.id AND i.assignee_id = ?) AS my_tasks
         FROM teams t
         JOIN team_members tm ON tm.team_id = t.id
         WHERE tm.user_id = ?
         ORDER BY t.created_at DESC'
    );
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Label for the topbar role badge. A site admin is "admin"; someone who
 * administers at least one team is "team admin"; everyone else is "member".
 */
function user_role_label(mysqli $conn, array $user): string
{
    if (($user['role'] ?? '') === 'admin') {
        return 'admin';
    }

    $userId = (int) ($user['id'] ?? 0);
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total FROM team_members WHERE user_id = ? AND role = 'admin'"
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $total = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);

    return $total > 0 ? 'team admin' : 'member';
}

/**
 * True when the user owns the team (created it) or is a site admin. Only the
 * owner may change roles or delete the team; other team admins can still
 * manage tasks and add/remove regular members.
 */
function can_own_team(mysqli $conn, int $teamId, array $user): bool
{
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    $stmt = $conn->prepare('SELECT created_by FROM teams WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $teamId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    return $row !== null && (int) $row['created_by'] === (int) ($user['id'] ?? 0);
}

/**
 * Loads a team the user may open. Returns null when the team does not exist
 * or the user is neither a member nor a site admin.
 */
function team_access(mysqli $conn, int $teamId, array $user): ?array
{
    $stmt = $conn->prepare(
        'SELECT id, name, created_by, created_at FROM teams WHERE id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $teamId);
    $stmt->execute();
    $team = $stmt->get_result()->fetch_assoc();

    if (!$team) {
        return null;
    }

    $role = team_role($conn, $teamId, (int) $user['id']);
    $isGlobalAdmin = ($user['role'] ?? '') === 'admin';

    if ($role === null && !$isGlobalAdmin) {
        return null;
    }

    return [
        'team' => $team,
        'role' => $role,
        'can_manage' => $isGlobalAdmin || $role === 'admin',
    ];
}

/** Email addresses of everyone who administers a team. */
function team_admin_emails(mysqli $conn, int $teamId): array
{
    $stmt = $conn->prepare(
        "SELECT u.email, u.first_name, u.last_name
         FROM team_members tm
         JOIN users u ON u.id = tm.user_id
         WHERE tm.team_id = ? AND tm.role = 'admin'"
    );
    $stmt->bind_param('i', $teamId);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** True when the user may see a task: assignee, team admin, or site admin. */
function can_view_task(mysqli $conn, array $task, array $user): bool
{
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    $teamId = (int) ($task['team_id'] ?? 0);
    if ($teamId <= 0) {
        return false;
    }
    if ((int) ($task['assignee_id'] ?? 0) === (int) ($user['id'] ?? 0)) {
        return true;
    }

    return can_manage_team($conn, $teamId, $user);
}

/** True when the user may create, edit or delete a task in this team. */
function can_manage_team(mysqli $conn, int $teamId, array $user): bool
{
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    return team_role($conn, $teamId, (int) $user['id']) === 'admin';
}


