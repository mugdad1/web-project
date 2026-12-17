<?php
declare(strict_types=1);

/**
 * Team-only chat. A message belongs to one team, and only that team's members
 * can read or post it.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];
$myTeams = user_teams($conn, $userId);

$teamId = (int) ($_GET['team'] ?? $_POST['team'] ?? 0);
$team = null;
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
    $myRole = $access['role'];
}

if ($team === null) {
    page_header('Team Chat', $user);
    ?>
    <section class="hero">
        <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
        <h2>Team chat</h2>
        <p>Pick a team. Each team has its own private channels.</p>
    </section>

    <?php if ($myTeams === []): ?>
        <p class="empty">
            You are not in a team yet. <a href="new_team.php">Create one</a> to start chatting.
        </p>
    <?php else: ?>
        <ul class="team-grid">
            <?php foreach ($myTeams as $t): ?>
                <li class="team-card">
                    <div class="team-card-head">
                        <span class="team-mark" aria-hidden="true"><?= e(strtoupper(substr((string) $t['name'], 0, 1))) ?></span>
                        <div>
                            <strong><?= e($t['name']) ?></strong>
                            <small><?= e($t['role']) ?> &middot; <?= (int) $t['members'] ?> members</small>
                        </div>
                    </div>
                    <div class="row">
                        <a class="btn btn-small" href="chat.php?team=<?= (int) $t['id'] ?>">Open chat</a>
                        <a class="btn btn-small btn-secondary" href="crud.php?team=<?= (int) $t['id'] ?>">Tasks</a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php page_footer(); ?>
    <?php
    exit;
}

$channels = ['general', 'project-updates'];
$channel = (string) ($_GET['channel'] ?? $_POST['channel'] ?? 'general');

if (!in_array($channel, $channels, true)) {
    $channel = 'general';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $body = post('body');
    $postedChannel = post('channel');

    if (!in_array($postedChannel, $channels, true)) {
        $postedChannel = 'general';
    }

    if ($body === '') {
        flash('Write a message first.', 'error');
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO messages (team_id, user_id, channel, body) VALUES (?, ?, ?, ?)'
        );
        $stmt->bind_param('iiss', $teamId, $userId, $postedChannel, $body);
        $stmt->execute();

        flash('Message sent.');
    }

    redirect('chat.php?team=' . $teamId . '&channel=' . urlencode($postedChannel));
}

$stmt = $conn->prepare(
    'SELECT m.id, m.body, m.created_at, m.user_id, u.first_name, u.last_name
     FROM messages m
     JOIN users u ON u.id = m.user_id
     WHERE m.team_id = ? AND m.channel = ?
     ORDER BY m.created_at DESC, m.id DESC
     LIMIT 100'
);
$stmt->bind_param('is', $teamId, $channel);
$stmt->execute();
$messages = array_reverse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));

$members = team_members($conn, $teamId);

page_header('Chat · ' . $team['name'], $user);
?>

<div class="chat-layout">
    <aside class="card chat-sidebar" aria-labelledby="chat-members-heading">
        <div class="card-head">
            <h3 id="chat-members-heading"><?= e($team['name']) ?></h3>
            <a href="team.php?id=<?= $teamId ?>">Team &rarr;</a>
        </div>

        <ul class="member-list">
            <?php foreach ($members as $member): ?>
                <li>
                    <span><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
                    <span class="tag"><?= e($member['role']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="card-head channel-head">
            <h3>Channels</h3>
        </div>
        <ul class="channel-list">
            <?php foreach ($channels as $name): ?>
                <li>
                    <a href="chat.php?team=<?= $teamId ?>&channel=<?= e(urlencode($name)) ?>"
                       class="<?= $channel === $name ? 'is-active' : '' ?>">
                        # <?= e($name) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="card-head channel-head">
            <h3>Switch team</h3>
        </div>
        <ul class="channel-list">
            <?php foreach ($myTeams as $t): ?>
                <li>
                    <a href="chat.php?team=<?= (int) $t['id'] ?>"
                       class="<?= (int) $t['id'] === $teamId ? 'is-active' : '' ?>">
                        <?= e($t['name']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </aside>

    <section class="card chat-room" aria-labelledby="chat-room-heading">
        <div class="card-head">
            <h3 id="chat-room-heading"># <?= e($channel) ?></h3>
            <span class="demo-note"><?= e($team['name']) ?> only</span>
        </div>

        <div id="feed" class="feed">
            <?php if ($messages === []): ?>
                <p class="empty">No messages yet. Say hello.</p>
            <?php else: ?>
                <?php foreach ($messages as $message): ?>
                    <div class="message <?= (int) $message['user_id'] === $userId ? 'is-mine' : '' ?>">
                        <p class="meta">
                            <strong><?= e($message['first_name'] . ' ' . $message['last_name']) ?></strong>
                            &middot;
                            <?= e(date('d M H:i', strtotime($message['created_at']))) ?>
                        </p>
                        <p><?= nl2br(e($message['body'])) ?></p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <form id="chat-form" class="chat-form" method="post"
              action="chat.php?team=<?= $teamId ?>&channel=<?= e(urlencode($channel)) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="team" value="<?= $teamId ?>">
            <input type="hidden" name="channel" value="<?= e($channel) ?>">
            <label class="sr-only" for="msg">Message</label>
            <input type="text" id="msg" name="body" required placeholder="Write a message...">
            <button type="submit">Send</button>
        </form>
    </section>
</div>

<script>
(function () {
    var feed = document.getElementById('feed');
    if (feed) { feed.scrollTop = feed.scrollHeight; }
}());
</script>

<?php page_footer(); ?>
