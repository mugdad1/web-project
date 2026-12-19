<?php
declare(strict_types=1);

/**
 * Team-only chat. A message belongs to one team, and only that team's members
 * can read or post it. Team admins (and the team owner/site admin) manage the
 * team's channels and can delete messages.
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
$canManage = false;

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
    $canManage = $access['can_manage'];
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
                        <span class="team-mark" aria-hidden="true"><?= e(strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></span>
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

$channels = chat_channels($conn, $teamId);
$channelNames = array_map(static fn (array $row): string => (string) $row['name'], $channels);
$channel = (string) ($_GET['channel'] ?? $_POST['channel'] ?? '');

if ($channel === '' || !in_array($channel, $channelNames, true)) {
    $channel = $channelNames[0] ?? null;
}

$channelUrl = static function (?string $name) use ($teamId): string {
    return 'chat.php?team=' . $teamId
        . ($name !== null && $name !== '' ? '&channel=' . urlencode($name) : '');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');

    if (
        in_array($action, ['add_channel', 'rename_channel', 'delete_channel', 'delete_message'], true)
        && !$canManage
    ) {
        flash('Only a team admin can do that.', 'error');
        redirect($channelUrl($channel));
    }

    if ($action === 'add_channel') {
        $newChannel = chat_channel_slug(post('name'));

        if ($newChannel === '') {
            flash('Enter a channel name using letters, numbers, spaces, - or _.', 'error');
        } elseif (in_array($newChannel, $channelNames, true)) {
            flash('Channel #' . $newChannel . ' already exists.', 'error');
        } else {
            $stmt = $conn->prepare('INSERT INTO chat_channels (team_id, name) VALUES (?, ?)');
            $stmt->bind_param('is', $teamId, $newChannel);
            $stmt->execute();

            flash('Channel #' . $newChannel . ' added.');
            redirect($channelUrl($newChannel));
        }

        redirect($channelUrl($channel));
    }

    if ($action === 'rename_channel') {
        $oldChannel = post('old_channel');
        $newChannel = chat_channel_slug(post('name'));

        if (!in_array($oldChannel, $channelNames, true)) {
            flash('That channel no longer exists.', 'error');
            redirect($channelUrl($channel));
        }

        if ($newChannel === '') {
            flash('Enter a channel name using letters, numbers, spaces, - or _.', 'error');
            redirect($channelUrl($oldChannel));
        }

        if ($newChannel === $oldChannel) {
            flash('Channel name unchanged.');
            redirect($channelUrl($oldChannel));
        }

        if (in_array($newChannel, $channelNames, true)) {
            flash('Channel #' . $newChannel . ' already exists.', 'error');
            redirect($channelUrl($oldChannel));
        }

        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare(
                'UPDATE chat_channels SET name = ? WHERE team_id = ? AND name = ?'
            );
            $stmt->bind_param('sis', $newChannel, $teamId, $oldChannel);
            $stmt->execute();

            $stmt = $conn->prepare(
                'UPDATE messages SET channel = ? WHERE team_id = ? AND channel = ?'
            );
            $stmt->bind_param('sis', $newChannel, $teamId, $oldChannel);
            $stmt->execute();

            $conn->commit();
            flash('Channel renamed to #' . $newChannel . '.');
            redirect($channelUrl($newChannel));
        } catch (Throwable $e) {
            $conn->rollback();
            flash('The channel could not be renamed.', 'error');
            redirect($channelUrl($oldChannel));
        }
    }

    if ($action === 'delete_channel') {
        $target = post('channel_name');

        if (!in_array($target, $channelNames, true)) {
            flash('That channel no longer exists.', 'error');
            redirect($channelUrl($channel));
        }

        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare('DELETE FROM messages WHERE team_id = ? AND channel = ?');
            $stmt->bind_param('is', $teamId, $target);
            $stmt->execute();

            $stmt = $conn->prepare(
                'DELETE FROM chat_channels WHERE team_id = ? AND name = ?'
            );
            $stmt->bind_param('is', $teamId, $target);
            $stmt->execute();

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            flash('The channel could not be deleted.', 'error');
            redirect($channelUrl($target));
        }

        flash('Channel #' . $target . ' deleted.');
        $remaining = array_values(array_diff($channelNames, [$target]));
        redirect($channelUrl($remaining[0] ?? null));
    }

    if ($action === 'delete_message') {
        $messageId = (int) ($_POST['message_id'] ?? 0);
        $messageChannel = post('channel');

        if (!in_array($messageChannel, $channelNames, true)) {
            $messageChannel = (string) $channel;
        }

        $stmt = $conn->prepare('DELETE FROM messages WHERE id = ? AND team_id = ?');
        $stmt->bind_param('ii', $messageId, $teamId);
        $stmt->execute();

        flash(
            $stmt->affected_rows > 0 ? 'Message deleted.' : 'That message no longer exists.',
            $stmt->affected_rows > 0 ? 'ok' : 'error'
        );

        redirect($channelUrl($messageChannel));
    }

    $body = post('body');
    $postedChannel = post('channel');

    if ($postedChannel === '' || !in_array($postedChannel, $channelNames, true)) {
        flash('Choose a valid channel.', 'error');
        redirect($channelUrl($channel));
    }

    if ($body === '') {
        flash('Write a message first.', 'error');
    } elseif (mb_strlen($body) > 1000) {
        flash('Message is too long (max 1000 characters).', 'error');
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO messages (team_id, user_id, channel, body) VALUES (?, ?, ?, ?)'
        );
        $stmt->bind_param('iiss', $teamId, $userId, $postedChannel, $body);
        $stmt->execute();

        flash('Message sent.');
    }

    redirect($channelUrl($postedChannel));
}

$messages = [];

if ($channel !== null) {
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
}

$members = team_members($conn, $teamId);

page_header('Chat · ' . $team['name'], $user);
?>

<div class="chat-layout">
    <aside class="card chat-sidebar" aria-labelledby="chat-members-heading">
        <div class="card-head">
            <h3 id="chat-members-heading"><?= e($team['name']) ?></h3>
            <?php if ($canManage): ?>
                <a href="team.php?id=<?= $teamId ?>">Team &rarr;</a>
            <?php endif; ?>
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

        <?php if ($channels === []): ?>
            <p class="muted">No channels yet.</p>
        <?php else: ?>
            <ul class="channel-list">
                <?php foreach ($channelNames as $name): ?>
                    <li>
                        <a href="chat.php?team=<?= $teamId ?>&channel=<?= e(urlencode($name)) ?>"
                           class="<?= $channel === $name ? 'is-active' : '' ?>">
                            # <?= e($name) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <details class="channel-admin">
                <summary>Manage channels</summary>

                <form class="channel-form" method="post" action="chat.php?team=<?= $teamId ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_channel">
                    <label class="sr-only" for="channel-add-name">New channel name</label>
                    <input id="channel-add-name" type="text" name="name" maxlength="40"
                           required pattern="[A-Za-z0-9 _-]+" placeholder="new-channel">
                    <button class="btn btn-small" type="submit">Add channel</button>
                </form>

                <?php if ($channelNames !== []): ?>
                    <form class="channel-form" method="post" action="chat.php?team=<?= $teamId ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="rename_channel">
                        <label class="sr-only" for="channel-rename-pick">Channel to rename</label>
                        <select id="channel-rename-pick" name="old_channel">
                            <?php foreach ($channelNames as $name): ?>
                                <option value="<?= e($name) ?>"># <?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="sr-only" for="channel-rename-name">New channel name</label>
                        <input id="channel-rename-name" type="text" name="name" maxlength="40"
                               required pattern="[A-Za-z0-9 _-]+" placeholder="renamed-channel">
                        <button class="btn btn-small" type="submit">Rename</button>
                    </form>

                    <form class="channel-form" method="post" action="chat.php?team=<?= $teamId ?>"
                          data-confirm="Delete the selected channel and all its messages?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_channel">
                        <label class="sr-only" for="channel-delete-pick">Channel to delete</label>
                        <select id="channel-delete-pick" name="channel_name">
                            <?php foreach ($channelNames as $name): ?>
                                <option value="<?= e($name) ?>"># <?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-small btn-danger" type="submit">Delete channel</button>
                    </form>
                <?php endif; ?>
            </details>
        <?php endif; ?>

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
            <h3 id="chat-room-heading"><?= $channel !== null ? '# ' . e($channel) : 'No channels yet' ?></h3>
            <div class="row">
                <a class="btn btn-small btn-secondary" href="crud.php?team=<?= $teamId ?>">Tasks</a>
                <span class="demo-note"><?= e($team['name']) ?> only</span>
            </div>
        </div>

        <div id="feed" class="feed">
            <?php if ($channel === null): ?>
                <p class="empty">
                    <?= $canManage
                        ? 'No channels yet. Add one from the Channels panel.'
                        : 'No channels yet. Ask a team admin to add one.' ?>
                </p>
            <?php elseif ($messages === []): ?>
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
                        <?php if ($canManage): ?>
                            <form class="message-delete" method="post"
                                  action="chat.php?team=<?= $teamId ?>&channel=<?= e(urlencode((string) $channel)) ?>"
                                  data-confirm="Delete this message?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_message">
                                <input type="hidden" name="message_id" value="<?= (int) $message['id'] ?>">
                                <input type="hidden" name="channel" value="<?= e((string) $channel) ?>">
                                <button class="btn btn-small btn-danger" type="submit">Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($channel !== null): ?>
            <form id="chat-form" class="chat-form" method="post"
                  action="chat.php?team=<?= $teamId ?>&channel=<?= e(urlencode($channel)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="team" value="<?= $teamId ?>">
                <input type="hidden" name="channel" value="<?= e($channel) ?>">
                <label class="sr-only" for="msg">Message</label>
                <input type="text" id="msg" name="body" required maxlength="1000" placeholder="Write a message...">
                <button type="submit">Send</button>
            </form>
        <?php endif; ?>
    </section>
</div>

<?php page_footer(); ?>
