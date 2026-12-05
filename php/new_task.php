<?php
declare(strict_types=1);

/**
 * Tasks always belong to a team now, so the standalone "new task" page just
 * sends the user to the right team board (where the form lives).
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';

require_login();

$teamId = (int) ($_GET['team'] ?? 0);

redirect($teamId > 0 ? 'crud.php?team=' . $teamId . '#add' : 'teams.php');
