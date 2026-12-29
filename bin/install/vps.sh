#!/usr/bin/env bash
# SOCLY Project Header
#
#   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
#   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
#   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
#   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
#   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
#   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
#
#   SOCLY — https://socly.it/
#   Independent project by Stimpfl Daniel. Free software.
#   Repository: https://github.com/dadaloop82/socly_public
#   License: Socly Source-Available License (Community / Base Edition)
#   Copyright (c) 2026 Socly. All rights reserved.
#
#   This header is part of the project identity. Keep it in derived files.
#
# Socly one-click installer for a fresh VPS (Debian/Ubuntu, systemd).
#
#   curl -fsSL https://raw.githubusercontent.com/dadaloop82/socly_public/main/bin/install/vps.sh | sudo bash
#
# What it does: clones the public repository into /opt/socly, delegates the environment setup to
# bin/install/linux.sh (PHP, MariaDB, Composer, database, .env, migrations), installs a systemd
# unit that keeps the app running with the PHP built-in server and prints the address of the
# installation wizard. Apache/Nginx + HTTPS remain the recommended production front end.
set -Eeuo pipefail

REPO="${SOCLY_REPO:-https://github.com/dadaloop82/socly_public.git}"
BRANCH="${SOCLY_BRANCH:-main}"
DIR="${SOCLY_DIR:-/opt/socly}"
APP_USER="${SOCLY_APP_USER:-socly}"
PORT="${SOCLY_PORT:-8080}"
URL="${SOCLY_URL:-}"
NO_SERVICE=0
EXTRA_OCR='--no-ocr'
CHECK_ONLY=0
PLAN_ONLY=0

usage() {
    cat <<'TXT'
Socly one-click installer for a VPS (Debian/Ubuntu)

Usage:
  curl -fsSL https://raw.githubusercontent.com/dadaloop82/socly_public/main/bin/install/vps.sh | sudo bash
  sudo bash bin/install/vps.sh [options]

Options:
  --dir=PATH      Installation folder (default /opt/socly)
  --port=PORT     HTTP port of the service (default 8080)
  --url=URL       Public URL written in APP_URL (default http://<public ip>:<port>)
  --user=USER     System user that owns the app (default socly)
  --branch=REF    Branch or tag to install (default main)
  --with-ocr      Install poppler/tesseract too (RUNTS PDF prefill)
  --no-service    Install only, do not create or start the systemd service
  --check         Verify the environment and exit
  --plan          Show what would be done without changing anything
  -h, --help      Show this help

Then open http://<public ip>:PORT/install and complete the wizard.
TXT
}

die() { printf '✖ %s\n' "$*" >&2; exit 1; }
ok() { printf '✔ %s\n' "$*"; }
warn() { printf '⚠ %s\n' "$*" >&2; }
have() { command -v "$1" >/dev/null 2>&1; }

while (($#)); do
    case "$1" in
        --dir=*) DIR="${1#*=}"; shift ;;
        --dir) DIR="$2"; shift 2 ;;
        --port=*) PORT="${1#*=}"; shift ;;
        --port) PORT="$2"; shift 2 ;;
        --url=*) URL="${1#*=}"; shift ;;
        --url) URL="$2"; shift 2 ;;
        --user=*) APP_USER="${1#*=}"; shift ;;
        --user) APP_USER="$2"; shift 2 ;;
        --branch=*) BRANCH="${1#*=}"; shift ;;
        --branch) BRANCH="$2"; shift 2 ;;
        --with-ocr) EXTRA_OCR=''; shift ;;
        --no-service) NO_SERVICE=1; shift ;;
        --check) CHECK_ONLY=1; shift ;;
        --plan) PLAN_ONLY=1; shift ;;
        -h|--help) usage; exit 0 ;;
        *) die "Unknown option: $1 (use --help)" ;;
    esac
done

case "$PORT" in
    ''|*[!0-9]*) die "--port expects a number (got '$PORT')." ;;
esac
case "$DIR" in
    /) die "--dir cannot be /" ;;
esac

# The script can run from a clone (sudo bash bin/install/vps.sh) or from a pipe (curl | bash).
LOCAL_ROOT=''
if [[ -n "${BASH_SOURCE[0]:-}" && -f "${BASH_SOURCE[0]:-}" ]]; then
    LOCAL_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
    [[ -f "$LOCAL_ROOT/bin/install/linux.sh" ]] || LOCAL_ROOT=''
fi

if [[ "$CHECK_ONLY" -eq 1 ]]; then
    echo "Socly VPS installer — environment check"
    echo "  Root:        $([[ "$(id -u)" -eq 0 ]] && echo 'yes' || echo 'NO (run with sudo)')"
    echo "  apt-get:     $(have apt-get && echo 'presente' || echo 'assente')"
    echo "  git:         $(have git && git --version || echo 'assente (viene installato)')"
    echo "  curl:        $(have curl && echo 'presente' || echo 'assente (viene installato)')"
    echo "  php:         $(have php && php -r 'echo PHP_VERSION;' || echo 'assente (viene installato)')"
    echo "  systemd:     $(have systemctl && echo 'presente' || echo 'assente (usa --no-service)')"
    echo "  Cartella:    $DIR $( [[ -d "$DIR" ]] && echo '(esistente)' || echo '(nuova)' )"
    echo "  Porta:       $PORT $(have ss && ss -ltn 2>/dev/null | grep -q ":${PORT} " && echo '(occupata!)' || echo '(libera)' )"
    echo "  Repo:        $REPO ($BRANCH)"
    exit 0
fi

if [[ "$PLAN_ONLY" -eq 1 ]]; then
    cat <<TXT
Piano di installazione (nessuna modifica eseguita):
  1. apt-get install git curl (se mancanti)
  2. $( [[ -n "$LOCAL_ROOT" ]] && echo "uso il checkout locale $LOCAL_ROOT" || echo "git clone --depth 1 --branch $BRANCH $REPO $DIR" )
  3. utente di sistema '$APP_USER' proprietario di $DIR
  4. bash bin/install/linux.sh --no-serve --no-browser --user=$APP_USER --port=$PORT ${URL:+--url=$URL }${EXTRA_OCR}
     (PHP, MariaDB, Composer, database, .env, migrazioni SQL)
  5. $( [[ "$NO_SERVICE" -eq 1 ]] && echo "nessun servizio (--no-service)" || echo "systemd: socly.service -> php -S 0.0.0.0:$PORT -t public public/router.php" )
  6. verifica HTTP e URL del wizard
TXT
    exit 0
fi

[[ "$(id -u)" -eq 0 ]] || die "Run as root: sudo bash bin/install/vps.sh (or pipe it to sudo bash)."
have apt-get || die "This installer supports Debian/Ubuntu only. On other systems use bin/install/linux.sh --no-serve."
have systemctl || warn "systemd non disponibile: salto il servizio e ti darò il comando da avviare a mano."
[[ "$(ps -p 1 -o comm= 2>/dev/null || true)" == "systemd" ]] || { warn "PID 1 non è systemd: salto il servizio systemd."; NO_SERVICE=1; }

# 1. git and curl are the only tools needed before the repository exists.
missing=()
have git || missing+=("git")
have curl || missing+=("curl")
if ((${#missing[@]})); then
    ok "Installo: ${missing[*]}"
    DEBIAN_FRONTEND=noninteractive apt-get update -qq
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq ca-certificates "${missing[@]}"
fi

# 2. Sources: use the local checkout when the script runs from one, otherwise clone the public repo.
if [[ -n "$LOCAL_ROOT" ]]; then
    DIR="$LOCAL_ROOT"
    ok "Uso il codice in $DIR"
else
    if [[ -d "$DIR/.git" ]]; then
        ok "Aggiorno $DIR ($BRANCH)"
        git -C "$DIR" fetch --depth 1 origin "$BRANCH"
        git -C "$DIR" checkout -q FETCH_HEAD
    elif [[ -d "$DIR" && -n "$(ls -A "$DIR" 2>/dev/null)" ]]; then
        die "$DIR esiste e non è un checkout git: scegli un'altra cartella con --dir."
    else
        ok "Scarico $REPO ($BRANCH) in $DIR"
        mkdir -p "$(dirname -- "$DIR")"
        git clone --depth 1 --branch "$BRANCH" "$REPO" "$DIR"
    fi
fi
[[ -f "$DIR/bin/install/linux.sh" ]] || die "$DIR non contiene bin/install/linux.sh."
[[ -f "$DIR/public/router.php" ]] || die "$DIR non contiene public/router.php."

# 3. Public URL: the address the browser will use (printed after the service starts).
if [[ -z "$URL" ]]; then
    ip4="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
    [[ -n "$ip4" ]] || ip4="127.0.0.1"
    URL="http://${ip4}:${PORT}"
fi

# 4. Dedicated system user owns the application files, .env and storage/.
if ! id -u "$APP_USER" >/dev/null 2>&1; then
    ok "Creo l'utente di sistema $APP_USER"
    nologin='/usr/sbin/nologin'
    [[ -x "$nologin" ]] || nologin='/bin/false'
    useradd --system --home-dir "$DIR" --no-create-home --shell "$nologin" "$APP_USER"
fi
chown -R "$APP_USER:$APP_USER" "$DIR"

# 5. Environment setup: PHP, MariaDB, Composer, database, .env, migrations (no server started here).
ok "Preparo l'ambiente (PHP, MariaDB, Composer, database, .env, migrazioni)"
install_args=(--no-serve --no-browser --user="$APP_USER" --port="$PORT" --url="$URL")
[[ -n "$EXTRA_OCR" ]] && install_args+=("$EXTRA_OCR")
bash "$DIR/bin/install/linux.sh" "${install_args[@]}"

# 6. systemd unit: keeps the built-in server alive across reboots and SSH sessions.
PHP_BIN="$(command -v php || true)"
[[ -n "$PHP_BIN" ]] || die "php non trovato dopo l'installazione."
if [[ "$NO_SERVICE" -eq 1 ]]; then
    warn "Servizio non creato. Avvia l'app a mano:"
    echo "  cd $DIR && sudo -u $APP_USER PHP_CLI_SERVER_WORKERS=4 $PHP_BIN -S 0.0.0.0:$PORT -t public public/router.php"
else
    mkdir -p "$DIR/storage/logs"
    touch "$DIR/storage/logs/server.log"
    chown "$APP_USER:$APP_USER" "$DIR/storage/logs/server.log"
    cat > /etc/systemd/system/socly.service <<UNIT
[Unit]
Description=Socly membership management
After=network.target mariadb.service mysql.service
Wants=mariadb.service mysql.service

[Service]
Type=simple
User=$APP_USER
Group=$APP_USER
WorkingDirectory=$DIR
Environment=PHP_CLI_SERVER_WORKERS=4
ExecStart=$PHP_BIN -S 0.0.0.0:$PORT -t public public/router.php
Restart=always
RestartSec=3
StandardOutput=append:$DIR/storage/logs/server.log
StandardError=append:$DIR/storage/logs/server.log

[Install]
WantedBy=multi-user.target
UNIT
    systemctl daemon-reload
    systemctl enable --now socly.service
    ok "Servizio systemd socly.service attivo"
    READY=0
    for _ in $(seq 1 40); do
        code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 "http://127.0.0.1:${PORT}/install" 2>/dev/null || true)"
        if [[ "$code" == "200" || "$code" == "302" || "$code" == "303" ]]; then
            READY=1
            break
        fi
        sleep 0.5
    done
    if [[ "$READY" -ne 1 ]]; then
        warn "Il servizio non risponde su 127.0.0.1:${PORT}. Ultime righe del log:"
        tail -n 20 "$DIR/storage/logs/server.log" >&2 || true
        die "Controlla: systemctl status socly; journalctl -u socly -n 50"
    fi
fi

cat <<TXT

✔ Socly è installato in $DIR ed è raggiungibile.

  Wizard:   ${URL}/install
  Setup:    ${URL}/setup   (configurazione guidata, si apre dopo l'installazione)
  Login:    ${URL}/login   (account amministratore creato nel wizard)
  Codice:   $DIR
  Log:      $DIR/storage/logs/server.log

Apri la porta ${PORT} nel firewall (es. ufw allow ${PORT}/tcp) oppure metti Socly dietro un
reverse proxy Nginx/Apache con HTTPS (consigliato in produzione, vedi docs/INSTALLATION.md).
Aggiornamenti: sudo -u $APP_USER php $DIR/bin/update.php --apply
Servizio: systemctl status socly  (riavvio: systemctl restart socly)
TXT

