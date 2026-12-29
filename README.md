# Socly

Self-hosted membership management for associations.

**Socly** is a self-hosted, modular membership management platform for associations.

The **base edition is free**: all of this repository is the product. Professional installation,
configuration, dedicated support, and optional paid add-ons are available separately from
[socly.it](https://socly.it).

## Install

| Where | How |
|---|---|
| **Your PC** (Windows, macOS, Linux) | Download the installer from [releases/latest](https://github.com/dadaloop82/socly_public/releases/latest): `SoclySetup-…-windows-x64.exe`, `Socly-…-macos-{aarch64,x86_64}.dmg`, `socly_…_amd64.deb` or the Linux `.tar.gz`. Bundled PHP + SQLite, no server, no configuration — details in [docs/DESKTOP.md](docs/DESKTOP.md) |
| **A fresh VPS** (Debian/Ubuntu) | One command: `curl -fsSL https://raw.githubusercontent.com/dadaloop82/socly_public/main/bin/install/vps.sh \| sudo bash` — clones this repo, prepares PHP/MariaDB, database, `.env`, migrations and a `socly.service` systemd unit |
| **Any machine you administer** | `sudo bash bin/install/linux.sh` · `bash bin/install/macos.sh` · `powershell -ExecutionPolicy Bypass -File bin\install\windows.ps1` |
| **Your own web server** | `git clone`, `composer install --no-dev`, database, Apache/Nginx document root on `public/` — see [docs/INSTALLATION.md](docs/INSTALLATION.md) |

Every installer writes the database, `.env` and the migrations for you; you only complete the
guided setup wizard, whose last step creates the association **Admin** account.

## Features

- **Desktop edition**: Windows, macOS and Linux installers with the PHP runtime and a **SQLite**
  database bundled — double-click, no server, works offline, data in your user folder
- **Server edition** on MariaDB/MySQL, with a one-click installer for a VPS or a local machine
- Member archive with configurable profile fields
- Membership types and periods, payments (paid / partial / due)
- Multi-language UI (Italian, German, English)
- Installation wizard and control panel
- Drop-in plugins (`plugins/*.php`)
- Association branding, documents, treasury, deadlines (modular components)
- Treasury cash book with approvals, wallets and budget imputation; changing a member-type price realigns the open balances and a “recalculate balances” action repairs them
- Bilanci page with three tabs: forecast budget (one document per fiscal year, inline grid, autosave after 5 seconds of inactivity, expense/income types, custom categories and comparison with the cash actuals), year-end RUNTS report (Model D) and budget statistics (planned vs actual, coverage, funding need, membership fees share, top categories)
- Dashboard and statistics charts with a per-user layout (order, visibility, one-to-three column width on a visible grid) and a members map that geocodes residences and birth places automatically
- Treasury dashboard: month-by-month flow, running balance, liquidity per account, top beneficiaries and the approval queue, inside the same per-user widget layout
- Real-time presence: who is connected, the field another operator is typing in is locked with their draft shown live, and a click on their badge opens exactly the record they are working in
- Cash book: cost centres read “section · line” in every list, descriptions are stored capitalised and the document block of a movement sits behind a per-movement flag
- Organization chart with association bodies, roles and compatibility checks (outstanding fees never block an appointment)
- RUNTS lookup: association data, documents, and statute/privacy prefill (PDF text + OCR)

## Requirements

Server edition:

- PHP 8.2+
- MariaDB / MySQL 8+ (SQLite is supported only by the desktop edition)
- Apache or Nginx with document root pointing to `public/`
- PHP extensions: `pdo_mysql`, `openssl`, `mbstring`, `json`
- Composer
- OCR (optional): `poppler-utils`, `tesseract-ocr`, `tesseract-ocr-ita`

Desktop edition: nothing — the installer brings the PHP runtime and the database.

## Manual installation

```bash
git clone https://github.com/dadaloop82/socly_public.git socly
cd socly
composer install --no-dev
cp .env.example .env
# Point the web server document root to public/
# Open the site and complete the installation wizard
```

Full guides: [docs/INSTALLATION.md](docs/INSTALLATION.md) (Apache, Nginx, permissions, database,
OCR, updates, troubleshooting) and [docs/DESKTOP.md](docs/DESKTOP.md) (desktop edition: installers,
data folder, backup, limits). The one-click scripts also live in [`bin/install/`](bin/install/README.md).

During the wizard you configure the association branding, membership period and finally the
association **Admin** account. Fresh installations start with the maintenance master login disabled.
A maintenance SuperAdmin credential is accepted only when `.env` carries the Argon2id hash **and** an
Ed25519 signature bound to this installation's `APP_KEY`, issued with the platform owner's signing key
(never shipped): a plain GitHub fork cannot mint one. `php bin/platform-master-password.php --status`
reports whether a credential on this server is usable. The first-run setup stays open until the
association Admin exists.

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Desktop edition](docs/DESKTOP.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Requirements](docs/REQUIREMENTS.md)
- [Data model](docs/DATA_MODEL.md)
- [Plugin API](docs/PLUGIN_API.md)
- [Internationalization](docs/I18N.md)
- [Design system](docs/DESIGN.md)
- [Security](docs/SECURITY.md)
- [Roadmap](docs/ROADMAP.md)
- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md)

## Updates

Installed instances read the public release manifest (`latest.json`, HTTPS, no credentials) and notify
administrators when a newer version is published; every release also ships a curated
[CHANGELOG](CHANGELOG.md). The **desktop edition** is updated by installing the new release over the
previous one: the user data folder is never touched ([docs/DESKTOP.md](docs/DESKTOP.md)).
[CHANGELOG](CHANGELOG.md).

**One-click / automatic update** — when the app is a **git checkout** whose `origin` remote is
readable (a clone of this public repository needs no SSH key, and no `.env` flag is required):

1. Sidebar card → **Update** (confirmation required): the updater takes a full backup, pulls,
   runs migrations and verifies the result; on failure it restores the previous version.
2. Or from the command line: `php bin/update.php --apply` — same engine as the button.
3. Schedule it (nightly, fully automatic):

   ```cron
   15 4 * * * php /path/to/socly/bin/update.php --apply >> /path/to/socly/storage/logs/update.log 2>&1
   ```

The updater refuses to run on showcase instances, when `UPDATE_ENABLED=false` or when the working tree
has local modifications, and every attempt is written to the audit log.

Every update takes a snapshot **before** touching anything: `storage/backups/update-<date>-v<version>/`
contains the previous code (`git archive`) and a database dump (`mysqldump`). After the fast-forward
the updater verifies the new version, the database connection and that no migration is left pending;
if any step fails it restores the previous commit (and the database dump) and reports the failure with
the backup path.

**Manual update** (ZIP download, no git):

1. Back up the database, `.env` and `storage/`.
2. Download the latest release from this repository (branch `main` or release ZIP).
3. Replace application files, keeping `.env`, `.env.user`, `storage/` and `plugins/`.
4. Run `composer install --no-dev` if dependencies changed.
5. Open the site — pending database migrations run automatically on first request.

## Project layout

| Path | Purpose |
|------|---------|
| `app/` | Application code |
| `plugins/` | Drop-in plugin PHP files |
| `lang/` | Translations (`it`, `de`, `en`) |
| `database/migrations/` | Schema migrations (MariaDB/MySQL) |
| `database/migrations_sqlite/` | Generated mirror of the migrations for the desktop edition |
| `public/` | Web document root |
| `resources/views/` | Server-rendered templates |
| `desktop/` | Desktop edition launcher, pre-flight checks and per-user instance setup |
| `bin/` | CLI tools (`update.php`, `maintenance.php`, …) and the one-click installers in `bin/install/` |
| `storage/` | Logs, cache, sessions, install lock |
| `docs/` | Architecture, installation and contributor docs |

## License

Source-available. Free for self-hosted base use. See [LICENSE](LICENSE).
Installation services, support, and paid add-ons: [socly.it](https://socly.it).
