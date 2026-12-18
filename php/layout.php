<?php
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

/**
 * Shared page shell.
 *
 * Two layouts, both using the project's own css/style.css:
 *
 *   - signed-in pages  -> dark sidebar + sticky topbar + home-main content
 *   - sign-in/up pages -> simple centred card, like signin.html / signup.html
 *
 * The visual design comes from the M2 stylesheet; this file only supplies the
 * same markup structure the static pages used.
 */
function page_header(string $title, ?array $user = null, bool $showSignOut = true): void
{
    // Never let the browser cache a page that may contain one person's data:
    // on a shared computer the next user must not see it with "Back".
    header('Cache-Control: no-store, private');

    $flash = take_flash();
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $GLOBALS['__layout_mode'] = $user !== null ? 'app' : 'auth';

    if ($user !== null) {
        $isAdmin = ($user['role'] ?? '') === 'admin';
        $roleLabel = (string) ($user['role'] ?? 'member');

        if (function_exists('user_role_label') && function_exists('db')) {
            try {
                $roleLabel = user_role_label(db(), $user);
            } catch (Throwable $e) {
                // Fall back to the site role if the lookup fails.
            }
        }

        $firstName = (string) ($user['first_name'] ?? '');
        $fullName = trim($firstName . ' ' . (string) ($user['last_name'] ?? ''));
        $initial = $firstName !== '' ? strtoupper(mb_substr($firstName, 0, 1)) : 'U';

        $unreadNotifications = 0;
        if (!empty($user['id']) && function_exists('db')) {
            try {
                $notifyStmt = db()->prepare(
                    'SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0'
                );
                $notifyUser = (int) $user['id'];
                $notifyStmt->bind_param('i', $notifyUser);
                $notifyStmt->execute();
                $unreadNotifications = (int) ($notifyStmt->get_result()->fetch_assoc()['c'] ?? 0);
            } catch (Throwable $e) {
                $unreadNotifications = 0;
            }
        }
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Project Management</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app.css">
    <script src="js/app.js" defer></script>
</head>
<body class="home-page app-shell" data-user="<?= e($firstName) ?>">
    <script>
    try {
        if (localStorage.getItem('pm-theme') === 'dark') {
            document.body.setAttribute('data-theme', 'dark');
        }
    } catch (e) {}
    </script>
    <aside class="sidebar">
        <div class="workspace">
            <span class="workspace-mark">PM</span>
            <span class="workspace-name">Team Workspace<small>Web Programming</small></span>
        </div>

        <nav class="side-nav" aria-label="Main">
            <a href="home.php" <?= $script === 'home.php' ? 'aria-current="page"' : '' ?>>Home</a>
            <a href="notifications.php" <?= $script === 'notifications.php' ? 'aria-current="page"' : '' ?>>
                Notifications
                <?php if ($unreadNotifications > 0): ?>
                    <span class="nav-count" aria-label="<?= $unreadNotifications ?> unread"><?= $unreadNotifications ?></span>
                <?php endif; ?>
            </a>
            <a href="teams.php" <?= in_array($script, ['teams.php', 'team.php', 'new_team.php'], true) ? 'aria-current="page"' : '' ?>>Teams</a>
            <a href="crud.php" <?= in_array($script, ['crud.php', 'task.php', 'new_task.php'], true) ? 'aria-current="page"' : '' ?>>Tasks</a>
            <a href="chat.php" <?= $script === 'chat.php' ? 'aria-current="page"' : '' ?>>Chat</a>
            <a href="dashboard.php" <?= $script === 'dashboard.php' ? 'aria-current="page"' : '' ?>>Dashboard</a>
            <a href="profile.php" <?= in_array($script, ['profile.php', 'edit_profile.php'], true) ? 'aria-current="page"' : '' ?>>Profile</a>
            <a href="settings.php" <?= $script === 'settings.php' ? 'aria-current="page"' : '' ?>>Settings</a>
            <a href="about.php" <?= $script === 'about.php' ? 'aria-current="page"' : '' ?>>About</a>
            <?php if ($isAdmin): ?>
                <a href="admin.php" <?= $script === 'admin.php' ? 'aria-current="page"' : '' ?>>Admin data</a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-foot">
            <?php if ($showSignOut): ?>
                <form method="post" action="signout.php">
                    <?= csrf_field() ?>
                    <button class="linklike" type="submit">Sign out</button>
                </form>
            <?php else: ?>
                <a href="home.php">Exit admin view</a>
            <?php endif; ?>
        </div>
    </aside>

    <div class="app-body">
        <header class="topbar">
            <h1>
                <?= e($title) ?>
                <span class="role-badge"><?= e($roleLabel) ?></span>
            </h1>

            <div class="topbar-actions">
                <div class="avatar-menu">
                    <button type="button" class="avatar" id="avatar-btn"
                            aria-haspopup="menu" aria-expanded="false"
                            aria-controls="avatar-dropdown"
                            aria-label="Account menu"><?= e($initial) ?></button>

                    <div class="avatar-dropdown" id="avatar-dropdown" role="menu" hidden>
                        <span class="menu-user">
                            <?= e($fullName) ?><br><?= e((string) ($user['email'] ?? '')) ?>
                        </span>
                        <a href="home.php" role="menuitem">Home</a>
                        <a href="notifications.php" role="menuitem">
                            Notifications<?php if ($unreadNotifications > 0): ?> (<?= $unreadNotifications ?>)<?php endif; ?>
                        </a>
                        <a href="teams.php" role="menuitem">My teams</a>
                        <a href="crud.php" role="menuitem">My tasks</a>
                        <a href="chat.php" role="menuitem">Team chat</a>
                        <a href="profile.php" role="menuitem">My profile</a>
                        <a href="settings.php" role="menuitem">Settings</a>
                        <?php if ($isAdmin): ?>
                            <a href="admin.php" role="menuitem">Admin data</a>
                        <?php endif; ?>
                        <?php if ($showSignOut): ?>
                            <form method="post" action="signout.php">
                                <?= csrf_field() ?>
                                <button class="linklike" type="submit" role="menuitem">Sign out</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>

        <main class="home-main">
            <?php if ($flash): ?>
                <p class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></p>
            <?php endif; ?>
        <?php
        return;
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Project Management</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app.css">
    <script src="js/app.js" defer></script>
</head>
<body>
    <header>
        <h1>Project Management Site</h1>
        <nav>
            <a href="index.php">Home</a>
            <a href="about.php" <?= $script === 'about.php' ? 'aria-current="page"' : '' ?>>About</a>
            <a href="signin.php" <?= $script === 'signin.php' ? 'aria-current="page"' : '' ?>>Sign In</a>
            <a href="signup.php" <?= $script === 'signup.php' ? 'aria-current="page"' : '' ?>>Sign Up</a>
        </nav>
    </header>

    <main>
        <section>
            <h2><?= e($title) ?></h2>

            <?php if ($flash): ?>
                <p class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></p>
            <?php endif; ?>
    <?php
}

function page_footer(): void
{
    if (($GLOBALS['__layout_mode'] ?? 'auth') === 'app') {
        ?>
        </main>

        <footer>
            <p>Mugdad, Ali, Ahmed, Kumail &middot; <a href="about.php">About this site</a></p>
        </footer>
    </div>
</body>
</html>
        <?php
        return;
    }
    ?>
        </section>
    </main>

    <footer>
        <hr>
        <p>Mugdad, Ali, Ahmed, Kumail &middot; <a href="about.php">About this site</a></p>
    </footer>
</body>
</html>
    <?php
}
