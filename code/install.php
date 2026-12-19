<?php
declare(strict_types=1);

/**
 * Creates the tables and seeds one admin + sample items.
 * Run once:  php install.php
 * Then delete this file, or leave it — it only inserts when the tables are empty.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run install.php from the command line: php install.php\n");
}

require __DIR__ . '/db.php';

$conn = db();
$schemaPath = __DIR__ . '/schema.sql';
if (!is_file($schemaPath)) {
    // Deployments may keep schema.sql outside the web root.
    $schemaPath = dirname(__DIR__) . '/schema.sql';
}
$sql = is_file($schemaPath) ? file_get_contents($schemaPath) : false;

if ($sql === false) {
    exit("schema.sql could not be read.\n");
}

try {
    $conn->multi_query($sql);
    while ($conn->more_results() && $conn->next_result()) {
        // drain the result sets
    }
} catch (Throwable $e) {
    exit('Schema failed: ' . $e->getMessage() . "\n");
}

/*
 * Upgrade an older items table in place. CREATE TABLE IF NOT EXISTS does not
 * add columns to a table that already exists, so check first.
 */
$columns = [];
$result = $conn->query('SHOW COLUMNS FROM items');

while ($row = $result->fetch_assoc()) {
    $columns[$row['Field']] = true;
}

$upgrades = [
    'team_id' => 'ALTER TABLE items ADD COLUMN team_id INT UNSIGNED DEFAULT NULL AFTER id, ADD KEY idx_item_team (team_id)',
    'status' => "ALTER TABLE items ADD COLUMN status ENUM('todo', 'progress', 'done') NOT NULL DEFAULT 'todo' AFTER description",
    'priority' => "ALTER TABLE items ADD COLUMN priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium' AFTER status",
    'assignee' => 'ALTER TABLE items ADD COLUMN assignee VARCHAR(80) DEFAULT NULL AFTER priority',
    'assignee_id' => 'ALTER TABLE items ADD COLUMN assignee_id INT UNSIGNED DEFAULT NULL AFTER assignee, ADD KEY idx_item_assignee (assignee_id)',
    'progress' => 'ALTER TABLE items ADD COLUMN progress TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER assignee_id',
];

foreach ($upgrades as $column => $sql) {
    if (!isset($columns[$column])) {
        $conn->query($sql);
    }
}

// A user's full name can be up to 161 characters, so widen old assignee columns.
$result = $conn->query("SHOW COLUMNS FROM items LIKE 'assignee'");
$assigneeColumn = $result->fetch_assoc();

if (
    $assigneeColumn
    && preg_match('/varchar\((\d+)\)/i', (string) $assigneeColumn['Type'], $match) === 1
    && (int) $match[1] < 191
) {
    $conn->query('ALTER TABLE items MODIFY assignee VARCHAR(191) DEFAULT NULL');
}

/*
 * Upgrade messages and team_members too. These tables exist after schema.sql,
 * but older databases were created without the team column / joined_at.
 */
$columns = [];
$result = $conn->query('SHOW COLUMNS FROM messages');

while ($row = $result->fetch_assoc()) {
    $columns[$row['Field']] = true;
}

if (!isset($columns['team_id'])) {
    $conn->query(
        'ALTER TABLE messages ADD COLUMN team_id INT UNSIGNED DEFAULT NULL AFTER id,'
        . ' ADD KEY idx_message_team (team_id, channel, created_at)'
    );
}

$columns = [];
$result = $conn->query('SHOW COLUMNS FROM team_members');

while ($row = $result->fetch_assoc()) {
    $columns[$row['Field']] = true;
}

if (!isset($columns['joined_at'])) {
    $conn->query(
        'ALTER TABLE team_members ADD COLUMN joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
    );
}

/*
 * Existing tasks had no team. Put them in one team owned by the first site
 * admin, so the old data stays visible instead of disappearing.
 *
 * This runs twice: once for data that already exists, and again after the
 * sample tasks are seeded on a fresh database.
 */
$assignOrphans = static function (mysqli $conn): void {
    $result = $conn->query('SELECT COUNT(*) AS c FROM items WHERE team_id IS NULL');
    $orphans = (int) $result->fetch_assoc()['c'];

    if ($orphans > 0) {
        $result = $conn->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        $admin = $result->fetch_assoc();

        if ($admin) {
            $adminId = (int) $admin['id'];

            $stmt = $conn->prepare('SELECT id FROM teams WHERE created_by = ? ORDER BY id LIMIT 1');
            $stmt->bind_param('i', $adminId);
            $stmt->execute();
            $existingTeam = $stmt->get_result()->fetch_assoc();

            if ($existingTeam) {
                $teamId = (int) $existingTeam['id'];
            } else {
                $defaultName = 'Web Programming';
                $stmt = $conn->prepare('INSERT INTO teams (name, created_by) VALUES (?, ?)');
                $stmt->bind_param('si', $defaultName, $adminId);
                $stmt->execute();
                $teamId = (int) $conn->insert_id;

                $adminRole = 'admin';
                $stmt = $conn->prepare(
                    'INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)'
                );
                $stmt->bind_param('iis', $teamId, $adminId, $adminRole);
                $stmt->execute();
            }

            $stmt = $conn->prepare('UPDATE items SET team_id = ? WHERE team_id IS NULL');
            $stmt->bind_param('i', $teamId);
            $stmt->execute();
        }
    }

    /* Fill assignee_id when the stored display name matches a real account. */
    $conn->query(
        "UPDATE items i
         JOIN users u ON CONCAT(u.first_name, ' ', u.last_name) = i.assignee
         SET i.assignee_id = u.id
         WHERE i.assignee_id IS NULL"
    );
};

$assignOrphans($conn);

$result = $conn->query('SELECT COUNT(*) AS c FROM users');
$users = (int) $result->fetch_assoc()['c'];

if ($users === 0) {
    $hash = password_hash('password123', PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        'INSERT INTO users (first_name, last_name, email, password_hash, major, role)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $first = 'Mugdad';
    $last = 'Alhammad';
    $email = 'alhammad5057@gmail.com';
    $major = 'cs';
    $role = 'admin';

    $stmt->bind_param('ssssss', $first, $last, $email, $hash, $major, $role);
    $stmt->execute();

    echo "Seeded admin: {$email} / password123\n";
}

$result = $conn->query('SELECT COUNT(*) AS c FROM items');
$items = (int) $result->fetch_assoc()['c'];

if ($items === 0) {
    $seed = [
        ['Layout skeleton', '2026-09-20', 'Header, nav and footer done.', 'done', 'low', 100],
        ['Landing page', '2026-09-23', 'Hero and feature cards.', 'progress', 'high', 50],
        ['Sign up page', '2026-09-23', 'Registration form.', 'progress', 'medium', 40],
        ['Dashboard page', '2026-09-24', 'Task table and stats.', 'todo', 'medium', 0],
    ];

    /*
     * Seed tasks belong to the first site admin so assignee_id is a real link.
     * If no admin exists, they are left unassigned rather than using stale names.
     */
    $result = $conn->query("SELECT id, first_name, last_name FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
    $seedOwner = $result->fetch_assoc();
    $ownerId = $seedOwner ? (int) $seedOwner['id'] : null;
    $ownerName = $seedOwner
        ? trim($seedOwner['first_name'] . ' ' . $seedOwner['last_name'])
        : null;

    $stmt = $conn->prepare(
        'INSERT INTO items
            (name, due_date, description, status, priority, assignee, assignee_id, progress)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($seed as [$name, $due, $description, $status, $priority, $progress]) {
        $stmt->bind_param('ssssssii', $name, $due, $description, $status, $priority, $ownerName, $ownerId, $progress);
        $stmt->execute();
    }

    echo "Seeded " . count($seed) . " tasks.\n";
}

// Fresh databases also need the seeded tasks attached to a team.
$assignOrphans($conn);

/*
 * Give every existing team its two default channels, but only when it has no
 * channels at all, so re-running install.php doesn't undo channel renames or
 * deletions made by a team admin.
 */
$result = $conn->query(
    'SELECT t.id FROM teams t
     WHERE NOT EXISTS (SELECT 1 FROM chat_channels c WHERE c.team_id = t.id)'
);
$channelStmt = $conn->prepare(
    'INSERT IGNORE INTO chat_channels (team_id, name) VALUES (?, ?)'
);

foreach ($result->fetch_all(MYSQLI_ASSOC) as $teamRow) {
    $channelTeamId = (int) $teamRow['id'];

    foreach (['general', 'project-updates'] as $defaultChannel) {
        $channelStmt->bind_param('is', $channelTeamId, $defaultChannel);
        $channelStmt->execute();
    }
}

echo "Install complete.\n";
