<?php
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

/**
 * Sends the reset link.
 *
 * Without SMTP (or with APP_DEBUG=1 for local development), every message is
 * also appended to storage/mail.log so the flow can be tested without a mail
 * server. When SMTP_HOST is set and debug is off, reset links are never
 * written to the log. Delivery uses SMTP (Gmail, Brevo, ...).
 *
 * The SMTP conversation is written by hand with PHP streams so the project
 * needs no extra library: connect, EHLO, STARTTLS, AUTH LOGIN, DATA.
 */
/** Remove CR/LF and control characters from a mail header value. */
function mail_header_value(string $value): string
{
    $clean = preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $value);

    return trim((string) $clean);
}

function send_reset_email(string $to, string $link): bool
{
    $cfg = require __DIR__ . '/config.php';

    $subject = 'Reset your password';
    $body = "Open this link to choose a new password:\n\n"
        . $link
        . "\n\nThis link expires in 1 hour.\n";

    $mail = $cfg['mail'];
    $smtp = $mail['smtp'];

    // Keep the fallback log for local setups only. On a server with SMTP,
    // a reset link must never sit in a log file.
    if (($smtp['host'] ?? '') === '' || !empty($cfg['debug'])) {
        $entry = sprintf(
            "[%s]\nTo: %s\nSubject: %s\nLink: %s\n\n",
            date('c'),
            $to,
            $subject,
            $link
        );
        mail_log_entry($entry);
    }

    if (($smtp['host'] ?? '') === '') {
        return true; // logged only
    }

    $password = smtp_password($smtp);
    if ($password === null) {
        smtp_log('SMTP password is not configured (set SMTP_PASS_FILE or SMTP_PASS)');

        return false;
    }

    [$ok, $error] = smtp_send(
        $smtp,
        $mail['from'],
        $mail['from_name'],
        $to,
        $subject,
        $body,
        $password
    );

    if (!$ok) {
        smtp_log('SMTP send failed: ' . $error);
    } else {
        smtp_log('SMTP sent to ' . $to);
    }

    return $ok;
}

/**
 * Sends a plain notification email (not a reset link).
 * The message is written to storage/mail.log when SMTP is not configured or
 * debug is on, and delivered over SMTP when it is configured.
 */
function send_mail(string $to, string $subject, string $body): bool
{
    $cfg = require __DIR__ . '/config.php';
    $to = mail_header_value($to);
    $subject = mail_header_value($subject);

    $mail = $cfg['mail'];
    $smtp = $mail['smtp'];

    if (($smtp['host'] ?? '') === '' || !empty($cfg['debug'])) {
        $entry = sprintf(
            "[%s]\nTo: %s\nSubject: %s\n\n%s\n\n",
            date('c'),
            $to,
            $subject,
            $body
        );
        mail_log_entry($entry);
    }

    if (($smtp['host'] ?? '') === '') {
        return true; // logged only
    }

    $password = smtp_password($smtp);
    if ($password === null) {
        smtp_log('SMTP password is not configured (set SMTP_PASS_FILE or SMTP_PASS)');

        return false;
    }

    [$ok, $error] = smtp_send(
        $smtp,
        $mail['from'],
        $mail['from_name'],
        $to,
        $subject,
        $body,
        $password
    );

    if (!$ok) {
        smtp_log('SMTP send failed: ' . $error);
    } else {
        smtp_log('SMTP sent to ' . $to);
    }

    return $ok;
}

/**
 * The password comes from a file when possible (SMTP_PASS_FILE). That keeps
 * the secret out of the Nix store and out of the Git repository.
 */
function smtp_password(array $smtp): ?string
{
    $file = trim((string) ($smtp['pass_file'] ?? ''));

    if ($file !== '') {
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }

        $password = trim((string) file_get_contents($file));

        return $password === '' ? null : $password;
    }

    $password = (string) ($smtp['pass'] ?? '');

    return $password === '' ? null : $password;
}

/**
 * Runs the SMTP conversation. Returns [true, ''] or [false, reason].
 * The reason never contains the password.
 */
function smtp_send(
    array $smtp,
    string $from,
    string $fromName,
    string $to,
    string $subject,
    string $body,
    string $password
): array {
    $host = (string) $smtp['host'];
    $port = (int) $smtp['port'];
    $secure = (string) ($smtp['secure'] ?? 'tls');

    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ],
    ]);

    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);

    if ($fp === false) {
        return [false, "connect to $host:$port failed: $errstr ($errno)"];
    }

    stream_set_timeout($fp, 15);

    try {
        [$code, $text] = smtp_read($fp);
        if ($code !== 220) {
            return [false, "greeting: $text"];
        }

        $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');

        [$code, $text] = smtp_exchange($fp, $ehlo);
        if ($code !== 250) {
            return [false, "EHLO: $text"];
        }

        if ($secure === 'tls') {
            [$code, $text] = smtp_exchange($fp, 'STARTTLS');
            if ($code !== 220) {
                return [false, "STARTTLS: $text"];
            }

            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                return [false, 'TLS handshake failed'];
            }

            [$code, $text] = smtp_exchange($fp, $ehlo);
            if ($code !== 250) {
                return [false, "EHLO after TLS: $text"];
            }
        }

        // AUTH LOGIN asks for the username, then the password, base64 encoded.
        [$code, $text] = smtp_exchange($fp, 'AUTH LOGIN');
        if ($code !== 334) {
            return [false, "AUTH LOGIN: $text"];
        }

        [$code, $text] = smtp_exchange($fp, base64_encode((string) $smtp['user']));
        if ($code !== 334) {
            return [false, "AUTH username: $text"];
        }

        [$code, $text] = smtp_exchange($fp, base64_encode($password));
        if ($code !== 235) {
            return [false, "AUTH password rejected: $text"];
        }

        [$code, $text] = smtp_exchange($fp, 'MAIL FROM:<' . $from . '>');
        if ($code !== 250) {
            return [false, "MAIL FROM: $text"];
        }

        [$code, $text] = smtp_exchange($fp, 'RCPT TO:<' . $to . '>');
        if (!in_array($code, [250, 251], true)) {
            return [false, "RCPT TO: $text"];
        }

        [$code, $text] = smtp_exchange($fp, 'DATA');
        if ($code !== 354) {
            return [false, "DATA: $text"];
        }

        $message = smtp_message($from, $fromName, $to, $subject, $body);

        // A lone "." on a line ends the message.
        fwrite($fp, $message . "\r\n.\r\n");

        [$code, $text] = smtp_read($fp);
        if ($code !== 250) {
            return [false, "message body: $text"];
        }

        smtp_exchange($fp, 'QUIT');

        return [true, ''];
    } finally {
        @fclose($fp);
    }
}

/**
 * Sends one command and reads the reply. Returns [code, text].
 */
function smtp_exchange($fp, string $command): array
{
    fwrite($fp, $command . "\r\n");

    return smtp_read($fp);
}

/**
 * Reads one SMTP reply. Replies can span several lines:
 *   250-first line
 *   250-last line
 * The code is the first three characters; a space at position 3 ends it.
 */
function smtp_read($fp): array
{
    $lines = [];

    while (($line = fgets($fp, 2048)) !== false) {
        $line = rtrim($line, "\r\n");
        $lines[] = $line;

        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }

    $code = $lines === [] ? 0 : (int) substr($lines[0], 0, 3);

    return [$code, implode(' | ', $lines)];
}

/**
 * Builds the RFC 5322 message. The body is base64 encoded, which avoids
 * line-length and dot-stuffing problems.
 */
function smtp_message(
    string $from,
    string $fromName,
    string $to,
    string $subject,
    string $body
): string {
    $subject = mail_header_value($subject);
    $fromName = mail_header_value($fromName);
    $name = preg_match('/[^\x20-\x7E]/', $fromName) === 1
        ? '=?UTF-8?B?' . base64_encode($fromName) . '?='
        : '"' . str_replace('"', '\\"', $fromName) . '"';

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $name . ' <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . $subject,
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@web-project.local>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];

    $encoded = rtrim(chunk_split(base64_encode($body), 76, "\r\n"), "\r\n");

    return implode("\r\n", $headers) . "\r\n\r\n" . $encoded;
}

/**
 * Appends a line to the fallback mail log and creates storage/ if needed.
 */
function mail_log_entry(string $entry): void
{
    $storage = __DIR__ . '/storage';
    if (!is_dir($storage)) {
        @mkdir($storage, 0775, true);
    }
    @file_put_contents($storage . '/mail.log', $entry, FILE_APPEND | LOCK_EX);
}

/**
 * Adds a technical line to storage/mail.log. Never receives the password.
 */
function smtp_log(string $message): void
{
    mail_log_entry('[' . date('c') . '] ' . $message . "\n");
}
