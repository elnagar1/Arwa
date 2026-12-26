#!/bin/sh
# In production, prepares the database before Apache starts. This runs on every boot because
# free hosts have no pre-deploy step or shell, so each step must be safe to repeat.
set -e

if [ "$APP_ENV" = "production" ]; then
    # Render generates a bare base64 key; Laravel needs the "base64:" prefix to decode it.
    if [ "$(printf %s "$APP_KEY" | base64 -d 2>/dev/null | wc -c)" -eq 32 ]; then
        export APP_KEY="base64:$APP_KEY"
    fi

    # The API only uses this key for the welcome page's cookies, so a throwaway one is enough.
    # Set a fixed APP_KEY before storing encrypted data or adding server-side sessions.
    if [ -z "$APP_KEY" ]; then
        export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    fi

    php artisan migrate --force
    php artisan db:seed --force
fi

exec docker-php-entrypoint "$@"
