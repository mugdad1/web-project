<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/mailer.php';

$conn = db();
$cfg = require __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $email = strtolower(post('email'));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('Enter a valid email address.', 'error');
        redirect('forgot.php');
    }

    $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    /*
     * Always give the same answer, whether or not the address exists.
     * Otherwise the form becomes a way to discover registered emails.
     */
    if ($user) {
        $userId = (int) $user['id'];

        /*
         * Cooldown: at most one reset email per account every 5 minutes.
         * Without this, refreshing or re-submitting the form sends mail every
         * time, which looks like spam to the account owner.
         */
        $stmt = $conn->prepare(
            'SELECT id FROM password_resets
             WHERE user_id = ? AND created_at > (NOW() - INTERVAL 5 MINUTE)
             LIMIT 1'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $recent = $stmt->get_result()->fetch_assoc();

        if (!$recent) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $expires = date('Y-m-d H:i:s', time() + 3600);

            // Any older, unused links stop working.
            $stmt = $conn->prepare(
                'UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL'
            );
            $stmt->bind_param('i', $userId);
            $stmt->execute();

            $stmt = $conn->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)'
            );
            $stmt->bind_param('iss', $userId, $tokenHash, $expires);
            $stmt->execute();

            $link = $cfg['app_url'] . '/reset.php?token=' . urlencode($token);

            send_reset_email($email, $link);

            if ($cfg['debug']) {
                $_SESSION['dev_reset_link'] = $link;
            }
        }
    }

    $_SESSION['reset_sent'] = true;
    redirect('forgot.php');
}

$sent = !empty($_SESSION['reset_sent']);
unset($_SESSION['reset_sent']);

$devLink = $_SESSION['dev_reset_link'] ?? null;
unset($_SESSION['dev_reset_link']);

$smtpReady = ($cfg['mail']['smtp']['host'] ?? '') !== '';

page_header('Forgot password');
?>

<div class="card">
    <?php if ($sent): ?>
        <p class="flash ok">
            If that email is registered, a reset link has been sent to it.
        </p>

        <?php if ($devLink): ?>
            <p class="muted">
                Development link (shown because debug is on):<br>
                <a href="<?= e($devLink) ?>"><?= e($devLink) ?></a>
            </p>
        <?php endif; ?>

        <p class="muted">
            <?php if ($smtpReady): ?>
                Check the spam folder if it does not arrive. Reset links are
                sent by email and are not written to the mail log on this server.
            <?php else: ?>
                With no SMTP configured, the message is written to
                <code>code/storage/mail.log</code>.
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <form method="post" action="forgot.php">
        <?= csrf_field() ?>

        <label for="email">Your account email</label>
        <input type="email" id="email" name="email" required>

        <button type="submit">Send reset link</button>
    </form>

    <p class="muted"><a href="signin.php">Back to sign in</a></p>
</div>

<?php page_footer(); ?>
