# Throwaway Moodle 5.2 test site (WSL)

Scripts used to test `local_inrebus` in a private Moodle 5.2 inside WSL Ubuntu 26.04.
Nothing here touches the L4A or Dussmann sites. The database password in `setup.sh`
is for a local, throwaway PostgreSQL database only.

| Script | What it does |
|---|---|
| `setup.sh` | As root: installs PHP 8.5, PostgreSQL 18 and Composer from the Ubuntu archive, clones `MOODLE_502_STABLE` to `/opt/moodle502`, installs Composer dependencies, writes `config.php` |
| `init.sh` | Initialises Moodle's PHPUnit environment (re-run after plugin changes to `db/` or `version.php`) |
| `phpunit.sh` | Runs PHPUnit with the given arguments, filtering PHP 8.5 deprecation notices from core |

```powershell
wsl -d Ubuntu -u root -e bash moodle/testenv/setup.sh
```

Notes: Moodle 5.2 accepts PHP 8.5, but two locked libraries declare PHP <= 8.4, so Composer runs with
`--ignore-platform-req=php`. PHPUnit needs the `en_AU.UTF-8` locale and `max_input_vars >= 5000`.
