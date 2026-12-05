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
                        <?= e(strtoupper(substr((string) $team['name'], 0, 1))) ?>
                    </span>
                    <div>
                        <strong><a href="team.php?id=<?= (int) $team['id'] ?>"><?= e($team['name']) ?></a></strong>
                        <small><?= e($team['role']) ?> &middot; <?= (int) $team['members'] ?> member<?= (int) $team['members'] === 1 ? '' : 's' ?></small>
                    </div>
                </div>

                <p class="team-counts">
                    <span><strong><?= (int) $team['tasks'] ?></strong> tasks</span>
                    <span><strong><?= (int) $team['my_tasks'] ?></strong> mine</span>
                </p>

                <div class="row">
                    <a class="btn btn-small" href="crud.php?team=<?= (int) $team['id'] ?>">Tasks</a>
                    <a class="btn btn-small btn-secondary" href="chat.php?team=<?= (int) $team['id'] ?>">Chat</a>
                    <a class="btn btn-small btn-secondary" href="team.php?id=<?= (int) $team['id'] ?>">Manage</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php page_footer(); ?>
