<?php
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

/**
 * One shared mysqli connection.
 * Prepared statements are used everywhere a value comes from the user.
 */
function db(): mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    $cfg = require __DIR__ . '/config.php';
    $db = $cfg['db'];

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn = new mysqli(
            $db['host'],
            $db['user'],
            $db['pass'],
            $db['name'],
            $db['port']
        );
        $conn->set_charset('utf8mb4');

        // Keep MySQL's NOW() in the same zone as PHP's date(), otherwise
        // tokens created with date() look expired the moment they are read.
        $offset = (new DateTimeImmutable('now'))->format('P');
        $conn->query("SET time_zone = '{$offset}'");
    } catch (mysqli_sql_exception $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        http_response_code(500);
        exit('The service is temporarily unavailable. Please try again later.');
    }

    return $conn;
}
