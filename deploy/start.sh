#!/bin/sh
# Runs each time the server starts: update the database, then serve the site.
# The cases are loaded once from a team member's computer: docs/DEPLOY.md, step 2.
set -e
export SQLDG_SITE_URL="${SQLDG_SITE_URL:-${RENDER_EXTERNAL_URL:-http://localhost:$PORT}}"
su www-data -s /bin/sh -c "php /var/www/html/backend/bin/migrate.php"
sed -i 's/^Listen 80$//' /etc/apache2/ports.conf
exec apache2-foreground
