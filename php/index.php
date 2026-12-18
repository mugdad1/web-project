<?php
declare(strict_types=1);

/**
 * Public landing page (the default page at /).
 *
 * This is the same welcome screen the static index.html used, now written in
 * PHP so the buttons point at the real sign-in / sign-up pages.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';

$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Project Management</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/app.css">
    <script src="js/app.js" defer></script>
</head>
<body class="landing-page">
    <header>
        <h1>Project Management Site</h1>
        <nav>
            <a href="about.php">About</a>
            <?php if ($user !== null): ?>
                <a href="home.php">Home</a>
                <a href="crud.php">Tasks</a>
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                    <a href="admin.php">Admin</a>
                <?php endif; ?>
            <?php else: ?>
                <a href="signup.php">Sign Up</a>
                <a href="signin.php">Sign In</a>
            <?php endif; ?>
        </nav>
    </header>

    <main class="landing-main">
        <section class="landing-hero" id="intro">
            <div class="landing-copy">
                <p class="eyebrow">One place for the whole team</p>
                <h2>Track your tasks and teams in one place.</h2>
                <p>
                    Create tasks, assign them to your team's members,
                    and see your progress at a glance.
                </p>

                <div class="landing-actions">
                    <?php if ($user !== null): ?>
                        <a class="btn" href="home.php">Open home</a>
                        <form method="post" action="signout.php">
                            <?= csrf_field() ?>
                            <button class="btn btn-secondary" type="submit">Sign Out</button>
                        </form>
                    <?php else: ?>
                        <a class="btn" href="signup.php">Get started</a>
                        <a class="btn btn-secondary" href="signin.php">Sign In</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="landing-preview" aria-hidden="true">
                <div class="preview-row"><span class="preview-dot"></span><span class="preview-bar"></span><span class="status done">Done</span></div>
                <div class="preview-row"><span class="preview-dot"></span><span class="preview-bar short"></span><span class="status progress">In progress</span></div>
                <div class="preview-row"><span class="preview-dot"></span><span class="preview-bar"></span><span class="status todo">To do</span></div>
                <div class="preview-row"><span class="preview-dot"></span><span class="preview-bar short"></span><span class="status done">Done</span></div>
            </div>
        </section>

        <section aria-labelledby="features-heading">
            <div class="card-head">
                <h2 id="features-heading">Everything your team needs</h2>
            </div>
            <ul class="feature-grid">
                <li>
                    <span class="feature-icon">T</span>
                    <strong>Tasks</strong>
                    <p>Set priorities, assign tasks and watch progress.</p>
                </li>
                <li>
                    <span class="feature-icon">C</span>
                    <strong>Chat</strong>
                    <p>Keep every conversation beside the work it belongs to.</p>
                </li>
                <li>
                    <span class="feature-icon">D</span>
                    <strong>Dashboard</strong>
                    <p>See totals, deadlines and what needs attention.</p>
                </li>
                <li>
                    <span class="feature-icon">U</span>
                    <strong>Teams</strong>
                    <p>Bring members together with the right roles.</p>
                </li>
            </ul>
        </section>

        <section aria-labelledby="steps-heading">
            <div class="card-head">
                <h2 id="steps-heading">How it works</h2>
            </div>
            <ol class="steps">
                <li>Create your account and sign in.</li>
                <li>Create a team and add your members by email.</li>
                <li>Add tasks, chat about them and track progress from your home screen.</li>
            </ol>
        </section>
    </main>

    <footer>
        <p><a href="mailto:mugdad02@tutamail.com">Contact us</a> &middot; <a href="about.php">About this site</a> &middot; Mugdad, Ali, Ahmed, Kumail</p>
    </footer>
</body>
</html>
