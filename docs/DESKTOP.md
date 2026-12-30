# Desktop edition (no server)

Socly also runs as a normal desktop application: the installers bundle the PHP runtime, the
built-in web server and a **SQLite** database, so there is nothing to configure and no server to
choose. It is the **base edition**: no add-ons, no external services.

## Download and install

Installers are published on every version as GitHub releases of this repository — no account
needed:

<https://github.com/dadaloop82/socly_public/releases/latest>

| System | File | Install |
|---|---|---|
| Windows 10/11 x64 | `SoclySetup-<ver>-windows-x64.exe` | Run it: no administrator rights, app in `%LOCALAPPDATA%\Programs\Socly`, Start Menu entry and uninstaller in *Apps* |
| Linux x86_64 | `socly_<ver>_amd64.deb` | `sudo apt install ./socly_<ver>_amd64.deb` (installs `/opt/socly` + launcher `socly`) |
| Linux x86_64 (portable) | `socly-desktop-<ver>-linux-x86_64.tar.gz` | Extract anywhere and run `./socly.sh` |

The same files are also published with a **stable name** (no version in it): these are the links to
put on a website, because `/releases/latest/download/<name>` always resolves to the newest release.

| System | Always-latest link |
|---|---|
| Windows 10/11 x64 (installer) | <https://github.com/dadaloop82/socly_public/releases/latest/download/SoclySetup-windows-x64.exe> |
| Windows 10/11 x64 (zip) | <https://github.com/dadaloop82/socly_public/releases/latest/download/socly-desktop-windows-x86_64.zip> |
| Linux x86_64 (`.deb`) | <https://github.com/dadaloop82/socly_public/releases/latest/download/socly-desktop-amd64.deb> |
| Linux x86_64 (portable) | <https://github.com/dadaloop82/socly_public/releases/latest/download/socly-desktop-linux-x86_64.tar.gz> |
| Checksums | <https://github.com/dadaloop82/socly_public/releases/latest/download/SHA256SUMS> |

Every release carries both the versioned files and the copies without the version; only the newest
desktop release is kept (the workflow removes the older `desktop-v*` releases and tags after a
successful publish).

The Windows build is unsigned (no paid certificate yet): Windows may show a SmartScreen warning
(“More info → Run anyway”). On macOS there is no desktop installer yet: use the one-click script
`bin/install/macos.sh` (Homebrew PHP + SQLite, see [INSTALLATION.md](INSTALLATION.md)).

## How it works

1. The launcher looks for a new version and, if there is one, prepares it in the data folder (see
   *Updating*) — application and launcher together.
2. It checks the bundled PHP, the application files, the data folder and the database, then picks
   the first free port in `8080…8099`.
3. It creates the per-user data folder, writes `.env` (SQLite, no credentials), installs/updates the
   add-ons the licence grants (nothing to do without a licence) and takes the daily database
   backup.
4. It starts the built-in server on **127.0.0.1 only** and opens the browser: the first time
   `/login` answers 302 → `/install`, which creates the database, applies the migrations and hands
   over to the guided setup wizard. Until the configuration exists, every start opens the wizard
   directly (`/` and `/login` redirect to `/setup`).
5. Closing the launcher window (or `Ctrl+C`) stops the server.

The window is in **English** and the same on Windows and Linux: the big SOCLY banner with the
version of the desktop program, `https://socly.it` and the repository, then one plain sentence per
check (`Updates`, `Checks`, `Your data`, `Add-ons`, `Start`). Technical details stay out of the
window; if a check fails the launcher says what to do and sends the report to socly.it
(`--no-report` or `SOCLY_DESKTOP_REPORT=0` switch it off).

The database is a single file; nothing leaves the machine. Online features (updates check, e-mail
delivery, RUNTS lookup, geocoding on the map) simply degrade when the computer is offline.

## Where your data lives

| OS | Data folder |
|---|---|
| Windows | `%LOCALAPPDATA%\Socly` (builds up to 1.16.x used `%APPDATA%\Socly`: a folder that already holds data stays there) |
| Linux | `$XDG_DATA_HOME/socly` or `~/.local/share/socly` |

Inside: `storage/socly.sqlite` (database), `storage/backups` (database copies), `storage/uploads`,
`storage/documents`, `storage/logs`, `versions` (code of the versions installed by the automatic
update), `update` (release data for the banner + the last downloaded package), `run` (lock, pids,
active version), `.env`. The code folder stays read-only and contains no personal data.

**Backup** = copy the data folder (the whole folder: the SQLite database needs the `.sqlite` file
alone, the uploads/documents folders the rest). **Restore** = put the folder back before starting
Socly. The launcher also takes its own copy: once a day, before the server starts, `VACUUM INTO`
writes `storage/backups/socly-<date>.sqlite`, and the newest 7 are kept.

## Updating

Socly Desktop updates itself. At every start the launcher looks for the newest release of the
desktop channel on GitHub (`dadaloop82/socly_public`, tag `desktop-v<version>`), takes the package
built for this system, downloads it, checks its SHA-256 and installs it in the data folder
(`versions/<version>`): the version that starts is the new one, and the launcher of that version
runs from the next start on (the wrapper hands over to it through `desktop/boot.php`). Nothing is
sent from the machine and the check simply does not answer when offline.

- **Rollback**: if the new version does not pass the startup checks, the launcher goes back to the
  previous version and keeps using it.
- **Without automatic updates**: `socly --no-update` (Linux `.deb`), `./socly.sh --no-update`
  (portable), `socly.bat --no-update` (Windows) skip the check once; to switch it off for good set
  `SOCLY_DESKTOP_AUTO_UPDATE=false` in the `.env` of the data folder. The app then only announces
  the new version in the sidebar: install it by hand from the releases page.
- **Installing the installer** over the previous version still works and keeps the data folder;
  the automatic update does not touch the data (database, uploads, settings) at all.
- The in-app *Update* button only applies to server installations that are a git checkout.
- **Signature of the channel**: every release publishes `SHA256SUMS`; when the signing key is
  configured (repository secret `SOCLY_OTA_SIGNING_KEY`) it also publishes `SHA256SUMS.sig`, the
  OpenSSL SHA-256 signature of that list made with the socly.it key. When the launcher carries the
  public key (`desktop/ota_key.php`) the signature is mandatory and the update stops before
  downloading if it does not verify; with no key (today's releases) only the SHA-256 of the
  download is checked — integrity, not authenticity. Enabling it takes two steps, in this order:
  store the secret, then commit the public key (see `desktop/README.md`, *Enabling the signature*).
- The installers are not code-signed yet (no Authenticode certificate): Windows SmartScreen may
  warn on first run, and the authenticity of the package rests on the signature above.

Stop a running Socly with `Ctrl+C` in its window, or with `socly --stop` (`socly.bat --stop` on
Windows): the launcher stops the server and exits cleanly. Starting Socly again while it is open
closes the running instance and runs all the checks again (updates, checks, data folder, add-ons,
backup), exactly like a first start.

## Limits

- One operator per installation (the server listens on loopback).
- Base edition only: paid add-ons are not part of this build (they are not published in the public
  repository). The bundled PHP is the static-php-cli `common` build: SQLite with `pdo_sqlite`,
  curl, gd, zip, openssl, mbstring. It has no `intl` (dates fall back to the plain formatter) and
  no OPcache; Ed25519 checks (catalogue, licence, add-on packages) work through the bundled
  `paragonie/sodium_compat`, because the build has no `sodium` extension. The richer `bulk`
  flavour cannot be used: it replaces pdo_sqlite with Swoole's SQLite hook, which lacks
  `PDO::sqliteCreateFunction()` and made the app answer 500 (releases 1.17.29 … 1.17.37).
- Optional OCR for RUNTS PDFs (Poppler + Tesseract) is not bundled: on the desktop edition the
  statute/privacy prefill works with the extractable text only and warns when it is partial.
- For a shared/multi-user installation use the server edition: see [INSTALLATION.md](INSTALLATION.md).
