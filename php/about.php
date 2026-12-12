<?php
declare(strict_types=1);

/**
 * About page.
 *
 * Public: anyone can read it, signed in or not. Keeping it behind the shared
 * layout means a signed-in visitor keeps the sidebar instead of being thrown
 * back to the marketing shell. No database writes, so nothing here needs a
 * POST handler or a CSRF token.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';

$user = current_user();

page_header('About', $user);
?>

<section class="hero">
    <p class="eyebrow">About this project</p>
    <h2>One workspace for teams, tasks and chat.</h2>
    <p>
        This site is a small ClickUp-style workspace built for the
        <strong>Web Programming</strong> subject: create a team, invite the
        people in it, hand out tasks, talk about them in the team chat and
        watch the progress add up.
    </p>
</section>

<div class="home-grid">
    <div class="home-col">
        <section aria-labelledby="does-heading">
            <div class="card-head">
                <h3 id="does-heading">What you can do here</h3>
            </div>
            <ul class="feature-grid">
                <li>
                    <span class="feature-icon">T</span>
                    <strong>Teams</strong>
                    <p>Every account can own several teams. The creator is that team's admin.</p>
                </li>
                <li>
                    <span class="feature-icon">K</span>
                    <strong>Tasks</strong>
                    <p>Tasks belong to one team, with priority, progress, a due date and notes.</p>
                </li>
                <li>
                    <span class="feature-icon">C</span>
                    <strong>Chat</strong>
                    <p>Each team has its own chat with <code># general</code> and <code># project-updates</code>.</p>
                </li>
                <li>
                    <span class="feature-icon">D</span>
                    <strong>Dashboard</strong>
                    <p>Completion pie, task cards and a table for one team at a time.</p>
                </li>
            </ul>
        </section>

        <section aria-labelledby="rules-heading">
            <div class="card-head">
                <h3 id="rules-heading">Who can do what</h3>
            </div>
            <ol class="steps">
                <li>Anyone signed in can create a team and becomes its <strong>owner</strong>.</li>
                <li>The owner, or a site admin, changes roles and deletes the team.</li>
                <li>A team admin adds members, assigns tasks and sets their priority.</li>
                <li>A member sees only their own tasks, and can change status, progress and notes.</li>
                <li>Teams never see each other's tasks, notes or messages.</li>
            </ol>
        </section>
    </div>

    <div class="home-col">
        <section aria-labelledby="team-heading">
            <div class="card-head">
                <h3 id="team-heading">Who built it</h3>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Layer</th>
                            <th>Owner</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>HTML — page structure</td>
                            <td>Ali</td>
                        </tr>
                        <tr>
                            <td>CSS — design and themes</td>
                            <td>Ahmed</td>
                        </tr>
                        <tr>
                            <td>JavaScript — behaviour</td>
                            <td>Kumail</td>
                        </tr>
                        <tr>
                            <td>PHP, database and security</td>
                            <td>Mugdad</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="stack-heading">
            <div class="card-head">
                <h3 id="stack-heading">Built with</h3>
            </div>
            <p>
                HTML, CSS, JavaScript, PHP 8 and MariaDB, served by Apache.
                No framework, no bundler and no Composer dependency: every page
                is a plain PHP file and every query is a prepared statement.
            </p>
            <p class="muted">
                Reads are plain links, every change is a POST with a CSRF token,
                and passwords are stored with <code>password_hash()</code>.
            </p>
        </section>

        <section aria-labelledby="start-heading">
            <div class="card-head">
                <h3 id="start-heading">Start here</h3>
            </div>
            <div class="landing-actions">
                <?php if ($user !== null): ?>
                    <a class="btn" href="home.php">Open home</a>
                    <a class="btn btn-secondary" href="teams.php">My teams</a>
                <?php else: ?>
                    <a class="btn" href="signup.php">Get started</a>
                    <a class="btn btn-secondary" href="signin.php">Sign In</a>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<?php page_footer(); ?>
