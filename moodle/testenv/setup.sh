#!/usr/bin/env bash
# Throwaway Moodle 5.2 test site inside WSL, for local_inrebus PHPUnit runs only.
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
log() { echo "[$(date +%H:%M:%S)] $*"; }

log "Installing PHP, PostgreSQL and Composer from the Ubuntu archive"
apt-get install -y -q php-cli php-pgsql php-xml php-mbstring php-curl php-zip php-gd php-intl \
  php-soap php-bcmath composer unzip postgresql > /tmp/inrebus-apt.log 2>&1 || { tail -40 /tmp/inrebus-apt.log; exit 1; }
php -v | head -1
echo "PHP modules: $(php -m | tr '\n' ' ')"

log "Starting PostgreSQL"
service postgresql start || pg_ctlcluster --skip-systemctl-redirect 18 main start || true
sleep 3
su postgres -c "psql -tAc \"SELECT 1 FROM pg_roles WHERE rolname='moodle'\"" | grep -q 1 \
  || su postgres -c "psql -q -c \"CREATE USER moodle WITH PASSWORD 'moodle'\""
su postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname='moodle_test'\"" | grep -q 1 \
  || su postgres -c "createdb -O moodle -E UTF8 -T template0 moodle_test"
su postgres -c "psql -tAc 'SELECT version()'" | head -1

log "Downloading Moodle 5.2 (MOODLE_502_STABLE)"
if [ ! -d /opt/moodle502/.git ]; then
  git clone -q --depth 1 -b MOODLE_502_STABLE https://github.com/moodle/moodle.git /opt/moodle502
fi
cd /opt/moodle502 && git log --oneline -1

log "Installing Moodle's Composer dependencies (needed for PHPUnit)"
# Two locked libraries declare php <= 8.4; Moodle 5.2 itself accepts 8.5, so skip only that platform check.
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --no-progress --ignore-platform-req=php 2>&1 | tail -5
test -f vendor/bin/phpunit || { echo "PHPUnit missing after composer install"; exit 1; }

mkdir -p /var/moodledata /var/phpu_moodledata
chmod 0777 /var/moodledata /var/phpu_moodledata
cat > /opt/moodle502/config.php <<'EOF'
<?php
unset($CFG);
global $CFG;
$CFG = new stdClass();
$CFG->dbtype    = 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost    = 'localhost';
$CFG->dbname    = 'moodle_test';
$CFG->dbuser    = 'moodle';
$CFG->dbpass    = 'moodle';
$CFG->prefix    = 'mdl_';
$CFG->dboptions = ['dbport' => 5432];
$CFG->wwwroot   = 'http://localhost/moodle';
$CFG->dataroot  = '/var/moodledata';
$CFG->directorypermissions = 02777;
$CFG->admin = 'admin';
$CFG->routerconfigured = false;
$CFG->phpunit_prefix = 'phpu_';
$CFG->phpunit_dataroot = '/var/phpu_moodledata';
require_once(__DIR__ . '/lib/setup.php');
EOF
log "Test Moodle ready at /opt/moodle502 (plugin not linked yet)"
