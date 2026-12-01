#!/bin/sh

set -eu

cd /var/www/html

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "Waiting for MySQL..."

    until php -r '
        $host = getenv("DB_HOST") ?: "db";
        $port = getenv("DB_PORT") ?: "3306";
        $database = getenv("DB_DATABASE") ?: "attendly";
        $username = getenv("DB_USERNAME") ?: "attendly";
        $password = getenv("DB_PASSWORD") ?: "";

        try {
            new PDO(
                "mysql:host={$host};port={$port};dbname={$database}",
                $username,
                $password
            );
        } catch (Throwable $exception) {
            exit(1);
        }
    '; do
        sleep 2
    done

    echo "MySQL is ready."

    if ! grep -Eq '^APP_KEY=base64:.+' .env; then
        unset APP_KEY
        php artisan key:generate --force
    fi

    php artisan migrate --force

    echo "Attendly database migrations completed."
fi

exec "$@"