#!/bin/sh
set -eu
php /opt/rshelpdesk/deploy/apache-config.php > /etc/apache2/sites-available/000-default.conf
apache2ctl configtest
exec apache2-foreground
