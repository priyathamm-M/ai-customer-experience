#!/bin/bash
# Usage: reset.sh <site> <port>  — recreate DB and reinstall WP (both prefixes for wp72)
mysql -uroot -e "DROP DATABASE IF EXISTS $1; CREATE DATABASE $1;"
${PHP:-php} /home/claude/tests/m3/install-wp.php /home/claude/sites/$1 http://127.0.0.1:$2 2>&1 | grep -v sendmail
[ "$1" = "wp72" ] && WP_PREFIX=xyz_ ${PHP:-php} /home/claude/tests/m3/install-wp.php /home/claude/sites/$1 http://127.0.0.1:$2 2>&1 | grep -v sendmail
