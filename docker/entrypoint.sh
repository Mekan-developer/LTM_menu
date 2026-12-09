#!/bin/sh
set -e

# APP_ENV из окружения контейнера, иначе из .env
APP_ENV="${APP_ENV:-$(grep -E '^APP_ENV=' .env 2>/dev/null | cut -d= -f2)}"

# Кеши только в продакшене. В dev код смонтирован с хоста, и закешированный
# конфиг с путями /var/www ломает artisan и VS Code-расширение Laravel на хосте
if [ "$APP_ENV" = "production" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
fi

# Миграции — только если этот контейнер единственный (не queue/reverb)
if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
    # Превью для фото блюд, загруженных до их появления; уже сделанные пропускаются
    php artisan crm:dish-thumbs
fi

chown -R www-data:www-data storage bootstrap/cache

if [ "$APP_ENV" = "production" ]; then
    # Папку копий Docker создаёт от root — отдаём её приложению
    if [ -n "$BACKUP_PATH" ] && [ -d "$BACKUP_PATH" ]; then
        chown www-data:www-data "$BACKUP_PATH"
    fi

    # queue, reverb и scheduler работают от www-data, как и PHP-FPM: общие файлы доступны всем
    if [ "$1" = "php" ]; then
        exec su-exec www-data "$@"
    fi
fi

exec "$@"
