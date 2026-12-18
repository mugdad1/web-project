<?php
declare(strict_types=1);

/**
 * All in-app notifications for the signed-in user.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');

    if ($action === 'notification_read') {
        $notificationId = (int) post('id');
        $stmt = $conn->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?'
        );
        $stmt->bind_param('ii', $notificationId, $userId);
        $stmt->execute();
        flash('Notification marked read.');
    } elseif ($action === 'notifications_read_all') {
        $stmt = $conn->prepare(
            'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        flash('All notifications marked read.');
    }

    redirect('notifications.php');
}

$stmt = $conn->prepare(
    'SELECT id, message, link, is_read, created_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare(
    'SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$unread = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);

page_header('Notifications', $user);
?>

<section class="hero">
    <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
    <h2>Notifications</h2>
    <p>Team invites, task assignments, status changes and notes.</p>
</section>

<section class="card" aria-labelledby="notifications-page-heading">
    <div class="card-head">
        <h3 id="notifications-page-heading">
            All notifications (<?= count($notifications) ?>)
            <?php if ($unread > 0): ?><span class="tag"><?= $unread ?> unread</span><?php endif; ?>
        </h3>
        <div class="row">
            <a href="home.php">&larr; Back to home</a>
            <?php if ($unread > 0): ?>
                <form method="post" action="notifications.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="notifications_read_all">
                    <button class="linklike" type="submit">Mark all read</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($notifications === []): ?>
        <p class="empty">No notifications yet. Team invites, assignments and updates will appear here.</p>
    <?php else: ?>
        <ul class="notifications">
            <?php foreach ($notifications as $notification): ?>
                <li class="<?= (int) $notification['is_read'] === 1 ? 'is-read' : '' ?>">
                    <div>
                        <?php if (!empty($notification['link'])): ?>
                            <a href="notification.php?id=<?= (int) $notification['id'] ?>">
                                <?= e($notification['message']) ?>
                            </a>
                        <?php else: ?>
                            <?= e($notification['message']) ?>
                        <?php endif; ?>
                        <br>
                        <small class="muted">
                            <?= e(date('d M Y H:i', strtotime($notification['created_at']))) ?>
                        </small>
                    </div>
                    <?php if ((int) $notification['is_read'] === 0): ?>
                        <form method="post" action="notifications.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="notification_read">
                            <input type="hidden" name="id" value="<?= (int) $notification['id'] ?>">
                            <button class="btn btn-small btn-secondary" type="submit">Mark read</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php page_footer(); ?>
