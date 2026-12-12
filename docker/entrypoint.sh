#!/bin/sh
set -e

APP=/var/www/qalam

if [ ! -e "$APP/artisan" ]; then
    echo "Qalam: copying version $QALAM_VERSION into $APP"
    cp -a /usr/src/qalam/. "$APP/"
    chown -R www-data:www-data "$APP"
fi

if [ "$1" = "apache2-foreground" ] && [ "${QALAM_SCHEDULER:-on}" = "on" ]; then
    (
        while true; do
            if [ -f "$APP/.env" ]; then
                su -s /bin/sh www-data -c "cd $APP && php artisan schedule:run" >> /proc/1/fd/1 2>&1 || true
            fi
            sleep 60
        done
    ) &
fi

exec docker-php-entrypoint "$@"
