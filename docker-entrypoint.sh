#!/usr/bin/env bash
set -e

php /var/www/html/backend/database/migrate.php
php /var/www/html/backend/database/seed.php

PORT_TO_USE="${PORT:-8080}"
echo "Starting BILL MASTER on 0.0.0.0:${PORT_TO_USE}"
exec php -S "0.0.0.0:${PORT_TO_USE}" -t /var/www/html/backend/public /var/www/html/backend/public/index.php
