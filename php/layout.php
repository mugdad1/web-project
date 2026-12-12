<?php
declare(strict_types=1);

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
        $initial = $firstName !== '' ? strtoupper($firstName[0]) : 'U';
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Project Management</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app.css">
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

    <script>
    // Account dropdown in the topbar (same behaviour as js/app.js).
    (function () {
        var btn = document.getElementById('avatar-btn');
        var menu = document.getElementById('avatar-dropdown');
        if (!btn || !menu) { return; }

        function close() {
            menu.hidden = true;
            btn.setAttribute('aria-expanded', 'false');
        }

        btn.addEventListener('click', function (event) {
            event.stopPropagation();
            var open = menu.hidden;
            menu.hidden = !open;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.addEventListener('click', function (event) {
            if (!menu.hidden && !event.target.closest('.avatar-menu')) { close(); }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !menu.hidden) { close(); btn.focus(); }
        });
    }());
    </script>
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
