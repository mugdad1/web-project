<?php
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

// Override any of these with environment variables. The helper treats an
// empty value as a real value, so DB_PASS="" can mean "no password" (used on
// the server, where MySQL accepts the unix socket instead).
$env = static function (string $key, string $fallback): string {
    $value = getenv($key);

    return $value === false ? $fallback : $value;
};

return [
    'db' => [
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => (int) $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'web_project'),
        'user' => $env('DB_USER', 'webuser'),
        'pass' => $env('DB_PASS', 'webpass'),
    ],

    // Used to build the reset link that is emailed.
    'app_url' => rtrim($env(
        'APP_URL',
        ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http')
            . '://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080')
    ), '/'),

    // For local development: also reveal the reset link on the page and
    // append every outgoing mail to storage/mail.log. Turn this off when the
    // SMTP settings below are real.
    'debug' => $env('APP_DEBUG', '0') === '1',

    'mail' => [
        'from' => $env('MAIL_FROM', 'no-reply@example.com'),
        'from_name' => $env('MAIL_FROM_NAME', 'Project Management'),
        // Fill these in to send real mail. "tls" means STARTTLS on port 587;
        // "ssl" means a TLS connection from the start, usually port 465.
        // SMTP_PASS_FILE points at a file outside the web root that contains
        // only the password, so the secret stays out of Git.
        'smtp' => [
            'host' => $env('SMTP_HOST', ''),
            'port' => (int) $env('SMTP_PORT', '587'),
            'user' => $env('SMTP_USER', ''),
            'pass' => $env('SMTP_PASS', ''),
            'pass_file' => $env('SMTP_PASS_FILE', ''),
            'secure' => strtolower($env('SMTP_SECURE', 'tls')), // tls or ssl
        ],
    ],
];
