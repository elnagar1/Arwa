#!/bin/sh
# In production, prepares the database before Apache starts. This runs on every boot because
# Render's free plan has no pre-deploy step or shell, so each step must be safe to repeat.
set -e

if [ "$APP_ENV" = "production" ]; then
    # Render generates a bare base64 key; Laravel needs the "base64:" prefix to decode it.
    if [ "$(printf %s "$APP_KEY" | base64 -d 2>/dev/null | wc -c)" -eq 32 ]; then
        export APP_KEY="base64:$APP_KEY"
    fi

    php artisan migrate --force
    php artisan db:seed --force
fi

exec docker-php-entrypoint "$@"
