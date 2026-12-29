# One-click installers

Scripts that turn a fresh machine into a working Socly instance:

1. verify the environment
2. install PHP 8.4/8.3 (preferred) or 8.2 with the required extensions, Composer, MariaDB/MySQL and optional OCR tools
3. create the database and user
4. write `.env` (with a generated `APP_KEY` and database password)
5. run migrations and seed permissions
6. start a local server and open the installation wizard

| System | Command |
|--------|---------|
| Linux (Debian/Ubuntu, Fedora/RHEL, Arch, openSUSE, Alpine) | `sudo bash bin/install/linux.sh` |
| macOS (Homebrew) | `bash bin/install/macos.sh` |
| Windows 10/11 (PowerShell as Administrator) | `powershell -ExecutionPolicy Bypass -File bin\install\windows.ps1` |
| A fresh Debian/Ubuntu **VPS** (systemd) | `curl -fsSL https://raw.githubusercontent.com/dadaloop82/socly_public/main/bin/install/vps.sh \| sudo bash` |

### VPS in one command

`bin/install/vps.sh` is the whole journey for a bare server: it installs `git`/`curl`, clones this
repository into `/opt/socly`, creates the `socly` system user, runs `bin/install/linux.sh --no-serve`
(PHP, MariaDB, Composer, database, `.env`, migrations) and installs a `socly.service` systemd unit
that keeps the app running with PHP's built-in server (`PHP_CLI_SERVER_WORKERS=4`) across reboots and
SSH sessions. It finishes with the wizard URL and verifies that `/install` answers before printing it.

```bash
curl -fsSL https://raw.githubusercontent.com/dadaloop82/socly_public/main/bin/install/vps.sh | sudo bash
# options: --dir=/opt/socly --port=8080 --url=http://myhost --user=socly --branch=main
#          --with-ocr --no-service --check --plan
sudo bash bin/install/vps.sh --plan     # what would be done, no changes (also from a clone)
```

Then open `http://<public ip>:8080/install`, open the port in the firewall (or put Socly behind an
Nginx/Apache reverse proxy with HTTPS — recommended) and follow the wizard. Updates:
`sudo -u socly php /opt/socly/bin/update.php --apply`. Service: `systemctl status socly`.

Then open **http://127.0.0.1:8080/install**: the installers already created the database and wrote
`.env`, so this page only confirms the connection (nothing to type) and drops you **straight into the
guided setup** directly — no login form and no maintenance session. The 22 steps cover
language, association and seat, logo/colors, officers, statute/privacy, member types and periods,
profile fields, treasury accounts, mail, enrollment, components, Admin account and consents; the last
one creates the association **Admin**. Until that Admin exists `/setup` is the only way in: `/login`
shows no credential form, just the button that reopens the configuration (“Resume setup” once some
steps are saved). “Exit and continue later” keeps the progress and resumes at the first pending step;
“Discard everything” restarts from step 1. Afterwards sign in with the association Admin account.
`/install` is only needed again to restore the database credentials when the instance cannot connect.
Without the one-click script the same page asks for the database credentials, creates the database
and runs the migrations.
The **maintenance SuperAdmin** is not created or shown by the installer; fresh installs start with
master login disabled. A signed master credential requires the platform owner's Ed25519 key and is
bound to this installation's `APP_KEY`, so a plain GitHub fork cannot mint or change it. The scripts
do not accept the Terms of Service for you.

## Common options

```bash
--port=8080            local HTTP port
--bind=127.0.0.1       bind address
--db-name=socly        database name
--db-user=socly        database user
--db-pass=...          database password (default: generated)
--db-root-pass=...     MariaDB/MySQL root password, when required
--reset-db-pass        rotate the password of an already existing DB user
--user=USER            system user owning .env/storage and running the server
--force                overwrite an .env that points to another database
--url=https://...      public application URL written to .env
--locale=it|de|en      default locale
--no-ocr               skip poppler/tesseract installation
--no-browser           do not open the browser
--no-serve             install only, do not start the local server
--check                verify the environment and exit
--plan                 show what would be done without changing anything
```

On Windows the PowerShell parameters are `-Port`, `-Bind`, `-DbName`, `-DbUser`, `-DbPass`,
`-DbRootPass`, `-Url`, `-Locale`, `-Ocr`, `-NoOcr`, `-NoBrowser`, `-NoServe`, `-Check`, `-Json`,
`-ReportPath`, `-Plan`, `-ResetDbPass`, `-Force`, `-Uninstall`, `-PurgeDatabase`, `-PurgeMariaDb`.

`-Check -Json` prints a machine-readable report (OS, admin rights, free disk, ports, network,
PHP/Composer/MariaDB, project files, firewall/Defender). `-Plan` only prints the actions.
`-Uninstall` removes the PHP runtime/shim and the local server recorded in
`storage/cache/install-manifest.json`; add `-PurgeDatabase` to drop the Socly database/user and
`-PurgeMariaDb` to uninstall MariaDB when this script installed it.

## What gets installed

- **PHP 8.4/8.3** (preferred) or **8.2** with `pdo_mysql`, `mbstring`, `openssl`, `json`, `fileinfo`,
  `curl`, `gd`, `intl`, `zip` — installed only when PHP is missing or its extensions are incomplete
- **Composer** (system package or a local `composer.phar` on Windows, verified against its SHA-256)
- **MariaDB/MySQL** server and client — the client only when missing, the server only when no local
  instance is reachable. On Windows the installer sets a generated root password,
  stores it in `storage/cache/db-root.pass` with restricted ACLs, binds MariaDB to `127.0.0.1`
  and rejects existing empty-root TCP access. It does **not** add PHP to the Machine `PATH`.
- **OCR (optional)**: `poppler-utils`, `tesseract`, Italian language data on Linux/macOS;
  on Windows use `-Ocr` for Tesseract (Poppler remains a manual step).
- A dedicated database + user with a generated password
- `.env` with a generated `APP_KEY` (chmod 0600 on Unix, restricted ACL on Windows)
- Applied migrations and seeded permissions
- A manifest at `storage/cache/install-manifest.json` recording what the Windows script created

## Notes

- The local server uses PHP's built-in web server: it is meant for installation and evaluation.
  For production use Apache/Nginx + HTTPS, see [`docs/INSTALLATION.md`](../../docs/INSTALLATION.md).
- The maintenance SuperAdmin is not provisioned by a fresh install (master login stays disabled).
  Authorized deployments only can add a signed credential: Argon2id hash + Ed25519 signature in
  `.env`, bound to `APP_KEY`, via `php bin/platform-master-password.php` in the private/hosted build
  with the platform signing key outside the repository. A plain GitHub fork cannot mint or change it.
- On Windows the script auto-elevates through UAC, writes a transcript to `storage/logs/install-*.log`
  and keeps the elevated window/log available on failure. MariaDB is installed with
  `winget`/Chocolatey when available; otherwise install MariaDB Server manually and re-run.
- On Windows the generated MariaDB root password is stored in `storage/cache/db-root.pass` with
  restricted ACLs. `-DbRootPass` can be supplied for pre-existing servers. An existing root account
  reachable over TCP without a password is rejected instead of being used silently.
- The PHP download for Windows requires the Microsoft Visual C++ Redistributable (usually present).
- `-NoOcr` is kept for compatibility but OCR is opt-in on Windows: use `-Ocr` to install Tesseract.
  Poppler still has to be installed manually; without it the RUNTS PDF prefill is partial.
- The scripts are idempotent: re-running them keeps the existing database, `.env`, `APP_KEY` and
  generated passwords. Reuse `-DbRootPass`/`--db-root-pass` for a root account you manage yourself.
- They are also **non-destructive on shared hosts**: PHP and the MariaDB server are installed only
  when missing (a host already serving another stack, e.g. Plesk/cPanel, does not get a second
  `php8.x` or a second MariaDB), an existing `.env` pointing to a different database stops the run
  (`--force`/`-Force` to override) and the password of a pre-existing MySQL user is never rotated
  unless `--reset-db-pass`/`-ResetDbPass` is passed explicitly. Install a test instance in a new
  folder with `--db-name`/`--db-user` of its own.
- On Linux the system user that owns `.env` and `storage/` is chosen with `--user` (or the
  `SOCLY_APP_USER` environment variable; default: the user that invoked `sudo`, or the current owner
  of `storage/`). Running as root leaves root-owned files that a `www-data`/`php-fpm` deployment
  cannot read: the script warns about it.
- `--check` never blocks on an interactive prompt (Composer is always called with
  `--no-interaction`). On a remote/headless machine the browser is not opened: use
  `ssh -L 8080:127.0.0.1:8080 user@host`. `--bind=0.0.0.0` exposes the pre-authentication wizard to
  the network and prints a warning.
- A port requested explicitly (`--port`/`-Port`) that is already busy stops the installation. The
  default port is shifted to the next free one and `APP_URL` is written with the port actually used.
- Never commit `.env`, `storage/` or the generated passwords.
