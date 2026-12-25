#!/bin/sh
# Runs each time the server starts: update the database, then serve the site.
set -e
export SQLDG_SITE_URL="${SQLDG_SITE_URL:-$RENDER_EXTERNAL_URL}"
su www-data -s /bin/sh -c "php /var/www/html/backend/bin/migrate.php && php /var/www/html/backend/bin/seed.php"
sed -i 's/^Listen 80$//' /etc/apache2/ports.conf
exec apache2-foreground
