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
| macOS (Apple silicon) | `Socly-<ver>-macos-aarch64.dmg` | Open the `.dmg` and drag `Socly.app` to *Applications* |
| macOS (Intel) | `Socly-<ver>-macos-x86_64.dmg` | Same as above |
| Linux x86_64 | `socly_<ver>_amd64.deb` | `sudo apt install ./socly_<ver>_amd64.deb` (installs `/opt/socly` + launcher `socly`) |
| Linux x86_64 (portable) | `socly-desktop-<ver>-linux-x86_64.tar.gz` | Extract anywhere and run `./socly.sh` |

macOS and Windows builds are unsigned (no paid certificates yet): on first start macOS asks you to
allow it in *System Settings → Privacy & Security*, and Windows may show a SmartScreen warning
(“More info → Run anyway”).

## How it works

1. The launcher checks the bundled PHP, the application files, the data folder and the database,
   then picks the first free port in `8080…8099`.
2. It creates the per-user data folder, writes `.env` (SQLite, no credentials) and starts the
   built-in server on **127.0.0.1 only**.
3. It opens the browser: the first time `/login` answers 302 → `/install`, which creates the
   database, applies the migrations and hands over to the guided setup wizard.
4. Closing the launcher window (or `Ctrl+C`) stops the server.

The database is a single file; nothing leaves the machine. Online features (updates check, e-mail
delivery, RUNTS lookup, geocoding on the map) simply degrade when the computer is offline.

## Where your data lives

| OS | Data folder |
|---|---|
| Windows | `%APPDATA%\Socly` |
| macOS | `~/Library/Application Support/Socly` |
| Linux | `$XDG_DATA_HOME/socly` or `~/.local/share/socly` |

Inside: `storage/socly.sqlite` (database), `storage/uploads`, `storage/documents`, `storage/logs`,
`.env`. The code folder stays read-only and contains no personal data.

**Backup** = copy the data folder (the whole folder: the SQLite database needs the `.sqlite` file
alone, the uploads/documents folders the rest). **Restore** = put the folder back before starting
Socly.

## Updating

Download the new installer from the releases page and install it over the previous version: the
user data folder is never touched, so records and settings survive. (The in-app *Update* button
only applies to server installations that are a git checkout.)

## Limits

- One operator per installation (the server listens on loopback).
- Base edition only: signed add-ons are not available in this build (no `sodium` in the bundled PHP).
- Optional OCR for RUNTS PDFs (Poppler + Tesseract) is not bundled: on the desktop edition the
  statute/privacy prefill works with the extractable text only and warns when it is partial.
- For a shared/multi-user installation use the server edition: see [INSTALLATION.md](INSTALLATION.md).
