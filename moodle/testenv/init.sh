#!/usr/bin/env bash
# Initialise (or re-initialise) Moodle PHPUnit on the throwaway WSL test site.
set -uo pipefail
service postgresql status >/dev/null 2>&1 || service postgresql start >/dev/null
scan="$(php -r 'echo PHP_CONFIG_FILE_SCAN_DIR;')"
printf 'max_input_vars = 5000\nmemory_limit = 1024M\n' > "$scan/99-moodle-test.ini"
echo "max_input_vars=$(php -r 'echo ini_get("max_input_vars");')"
cd /opt/moodle502
COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_IGNORE_PLATFORM_REQ=php \
  php -d error_reporting='E_ALL & ~E_DEPRECATED' public/admin/tool/phpunit/cli/init.php --disable-composer 2>&1 \
  | grep -v 'Deprecated' | tail -25
