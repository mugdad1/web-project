<?php
declare(strict_types=1);

/**
 * "My teams" hub. Every account can own several teams (ClickUp workspaces).
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = require_login();
$conn = db();
$teams = user_teams($conn, (int) $user['id']);
$isGlobalAdmin = ($user['role'] ?? '') === 'admin';

page_header('My teams', $user);
?>

<section class="hero">
    <p class="eyebrow"><span class="date-chip"><?= e(date('D, j F Y')) ?></span></p>
    <h2>My teams</h2>
    <p>Each team has its own tasks, notes and chat. Create as many as you need.</p>
</section>

<div class="card-head">
    <h3>Teams (<?= count($teams) ?>)</h3>
    <a href="new_team.php">Create a team &rarr;</a>
</div>

<?php if ($teams === []): ?>
    <p class="empty">
        You are not in any team yet.
        <a href="new_team.php">Create your first team</a>.
    </p>
<?php else: ?>
    <ul class="team-grid">
        <?php foreach ($teams as $team): ?>
            <li class="team-card">
                <div class="team-card-head">
                    <span class="team-mark" aria-hidden="true">
                        <?= e(strtoupper(mb_substr((string) $team['name'], 0, 1))) ?>
                    </span>
                    <div>
                        <strong>
                            <?php if ($isGlobalAdmin || $team['role'] === 'admin'): ?>
                                <a href="team.php?id=<?= (int) $team['id'] ?>"><?= e($team['name']) ?></a>
                            <?php else: ?>
                                <?= e($team['name']) ?>
                            <?php endif; ?>
                        </strong>
                        <small><?= e($team['role']) ?> &middot; <?= (int) $team['members'] ?> member<?= (int) $team['members'] === 1 ? '' : 's' ?></small>
                    </div>
                </div>

                <p class="team-counts">
                    <?php if ($isGlobalAdmin || $team['role'] === 'admin'): ?>
                        <span><strong><?= (int) $team['tasks'] ?></strong> tasks</span>
                        <span><strong><?= (int) $team['my_tasks'] ?></strong> mine</span>
                    <?php else: ?>
                        <span><strong><?= (int) $team['my_tasks'] ?></strong> tasks</span>
                    <?php endif; ?>
                </p>

                <div class="row">
                    <a class="btn btn-small" href="crud.php?team=<?= (int) $team['id'] ?>">Tasks</a>
                    <a class="btn btn-small btn-secondary" href="chat.php?team=<?= (int) $team['id'] ?>">Chat</a>
                    <?php if ($isGlobalAdmin || $team['role'] === 'admin'): ?>
                        <a class="btn btn-small btn-secondary" href="team.php?id=<?= (int) $team['id'] ?>">Manage</a>
                    <?php endif; ?>

                    <?php if ($isGlobalAdmin || (int) $team['created_by'] === (int) $user['id']): ?>
                        <form class="inline-form" method="post"
                              action="team.php?id=<?= (int) $team['id'] ?>"
                              data-confirm="<?= e('Delete ' . $team['name'] . ' for everyone? This cannot be undone.') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <button class="btn btn-small btn-danger" type="submit">Delete</button>
                        </form>
                    <?php else: ?>
                        <form class="inline-form" method="post"
                              action="team.php?id=<?= (int) $team['id'] ?>"
                              data-confirm="<?= e('Leave ' . $team['name'] . '? The team admin will be emailed.') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="leave">
                            <button class="btn btn-small btn-secondary" type="submit">Leave</button>
                        </form>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php page_footer(); ?>
