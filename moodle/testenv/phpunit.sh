#!/usr/bin/env bash
# Run PHPUnit on the WSL test site: phpunit.sh <phpunit args...>
# PHP 8.5 deprecation notices come from Moodle core and third-party code, not the plugin; they are filtered from the output.
set -uo pipefail
service postgresql status >/dev/null 2>&1 || service postgresql start >/dev/null
cd /opt/moodle502
php -d error_reporting='E_ALL & ~E_DEPRECATED' vendor/bin/phpunit "$@" 2>&1 | grep -v '^\(PHP \)\?Deprecated:' | grep -v '^$'
exit "${PIPESTATUS[0]}"
