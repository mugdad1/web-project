<?php
declare(strict_types=1);

/**
 * Opens one notification: marks it read for the signed-in user and follows
 * its internal link.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';

$user = require_login();
$conn = db();
$userId = (int) $user['id'];
$id = (int) ($_GET['id'] ?? 0);

$target = 'home.php';

if ($id > 0) {
    $stmt = $conn->prepare(
        'SELECT id, link FROM notifications WHERE id = ? AND user_id = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    $notification = $stmt->get_result()->fetch_assoc();

    if ($notification) {
        $stmt = $conn->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?'
        );
        $stmt->bind_param('ii', $id, $userId);
        $stmt->execute();

        $link = (string) ($notification['link'] ?? '');
        if (preg_match(
            '/^(task\.php\?id=\d+|team\.php\?id=\d+|crud\.php\?team=\d+'
            . '|dashboard\.php\?team=\d+|chat\.php\?team=\d+|chat\.php\?team=\d+&channel=(?:[A-Za-z0-9_-]|%[0-9A-Fa-f]{2})+)$/',
            $link
        ) === 1) {
            $target = $link;
        }
    }
}

redirect($target);
