#!/bin/sh
set -eu

mkdir -p storage/cache storage/formatter storage/less storage/locale \
    storage/logs storage/sessions storage/tmp storage/views \
    public/assets/avatars

# In Docker/Compose liegt die Konfiguration im persistenten Storage. Im
# Helm-Deployment wird stattdessen eine ConfigMap als config.php eingehängt.
if [ ! -f config.php ] && [ -f storage/config.php ]; then
    ln -s storage/config.php config.php
fi

if [ ! -f config.php ]; then
    FLARUM_CONFIG_PATH=storage/config.php flarum-install
    ln -s storage/config.php config.php
fi

if [ "${FLARUM_MIGRATE_ON_START:-false}" = "true" ]; then
    php flarum migrate --no-interaction
fi

exec "$@"
