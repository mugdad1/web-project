#!/bin/sh
set -eu

tries=0
until php -r '
$host = getenv("DB_HOST") ?: "db";
$port = (int) (getenv("DB_PORT") ?: 3306);
$user = getenv("DB_USER") ?: "root";
$pass = getenv("DB_PASS") ?: "";
$name = getenv("DB_NAME") ?: "web_project";
mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli($host, $user, $pass, $name, $port);
exit($conn->connect_errno === 0 ? 0 : 1);
'; do
    tries=$((tries + 1))
    if [ "$tries" -ge 40 ]; then
        echo "Database did not become ready in time." >&2
        exit 1
    fi
    sleep 2
done

php /var/www/html/install.php
exec "$@"
