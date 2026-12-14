#!/usr/bin/env bash
# Regenerates the screenshots and the combined HTML of one illustrated user guide on a local machine (no Docker):
# a separate MySQL database, the app under `php -S`, and Playwright driving the installed Chrome.
#
#   docs/guide-tools/run.sh docs/events-user-guide                 # every use case of that guide
#   docs/guide-tools/run.sh docs/events-user-guide UC-04 UC-05     # only these (others keep their images)
#   docs/guide-tools/run.sh docs/events-user-guide --html-only     # rebuild the combined HTML only
#
# The guide folder holds tools/guide.json ({"seeder", "html", "title", "chapters"}) and tools/cases.mjs
# (exports CASES and USERS; see docs/guide-tools/README.md).
#
# Env: GUIDE_DB (default orbit_guide; must differ from DB_DATABASE in .env), PORT (8765), CHROME (/usr/bin/google-chrome),
#      NODE_DIR (folder with node_modules for playwright-core, marked, mermaid; created in a temp folder when missing),
#      LOG_DIR (~/guide-logs/<guide>), KEEP_DB=1 keeps the guide database afterwards.
# The .env file and the development database are never written: every PHP process gets DB_DATABASE=$GUIDE_DB and
# SESSION_DRIVER=file, MAIL_MAILER=log, QUEUE_CONNECTION=sync through the environment.
set -euo pipefail

SHARED=$(cd "$(dirname "$0")" && pwd)
ROOT=$(git -C "$SHARED" rev-parse --show-toplevel)
[ $# -ge 1 ] && [ -f "$1/tools/guide.json" ] || { echo "usage: $0 <guide folder> [UC-xx … | --html-only]"; exit 2; }
GUIDE=$(cd "$1" && pwd); shift
TOOLS="$GUIDE/tools"
NAME=$(basename "$GUIDE")
SEEDER=$(node -e 'console.log(require(process.argv[1]).seeder)' "$TOOLS/guide.json")
GUIDE_DB=${GUIDE_DB:-orbit_guide}
PORT=${PORT:-8765}
LOG_DIR=${LOG_DIR:-$HOME/guide-logs/$NAME}
WORK=$(mktemp -d "${TMPDIR:-/tmp}/$NAME.XXXXXX")
NODE_DIR=${NODE_DIR:-$WORK/node}

envval() { grep -E "^$1=" "$ROOT/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DEV_DB=$(envval DB_DATABASE)
[ "$GUIDE_DB" != "$DEV_DB" ] || { echo "GUIDE_DB must not be the development database ($DEV_DB)"; exit 1; }
export MYSQL_PWD=$(envval DB_PASSWORD)
DBHOST=$(envval DB_HOST) DBPORT=$(envval DB_PORT) DBUSER=$(envval DB_USERNAME)
mysql_() { mysql -h"$DBHOST" -P"$DBPORT" -u"$DBUSER" "$@"; }
APPENV=(env DB_DATABASE="$GUIDE_DB" APP_ENV=local APP_DEBUG=false SESSION_DRIVER=file MAIL_MAILER=log QUEUE_CONNECTION=sync
  CACHE_DRIVER=array BROADCAST_DRIVER=log APP_URL="http://127.0.0.1:$PORT")

SERVER_PID=
# php -S with PHP_CLI_SERVER_WORKERS forks workers: stop them as well as the master, so no server outlives its use case.
stop_app() {
  [ -n "$SERVER_PID" ] || return 0
  pkill -P "$SERVER_PID" 2>/dev/null || true
  kill "$SERVER_PID" 2>/dev/null || true
  wait "$SERVER_PID" 2>/dev/null || true
  SERVER_PID=
}
cleanup() {
  stop_app
  [ -f "$WORK/server.log" ] && mkdir -p "$LOG_DIR" && cp "$WORK/server.log" "$LOG_DIR/server.log"
  [ "${KEEP_DB:-0}" = 1 ] || mysql_ -e "DROP DATABASE IF EXISTS \`$GUIDE_DB\`" 2>/dev/null || true
  rm -rf "$WORK"
}
trap cleanup EXIT

if [ ! -d "$NODE_DIR/node_modules/playwright-core" ]; then
  echo "== node packages"
  mkdir -p "$NODE_DIR" && (cd "$NODE_DIR" && npm init -y >/dev/null && npm i -s playwright-core@1.49.1 marked@15 mermaid@11 >/dev/null)
fi
cp "$SHARED"/*.mjs "$NODE_DIR/"
export GUIDE_CASES="$TOOLS/cases.mjs"

build_html() { (cd "$NODE_DIR" && CHROME="${CHROME:-/usr/bin/google-chrome}" node build-html.mjs "$GUIDE"); }
if [ "${1:-}" = --html-only ]; then build_html; exit 0; fi

echo "== database $GUIDE_DB (migrate, base seeders, $SEEDER)"
mysql_ -e "DROP DATABASE IF EXISTS \`$GUIDE_DB\`; CREATE DATABASE \`$GUIDE_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
(cd "$ROOT" && "${APPENV[@]}" php artisan config:clear -q && "${APPENV[@]}" php artisan migrate --seed --force -q \
  && "${APPENV[@]}" php artisan db:seed --class="$SEEDER" --force -q)
mysqldump -h"$DBHOST" -P"$DBPORT" -u"$DBUSER" --single-transaction --add-drop-table "$GUIDE_DB" > "$WORK/snapshot.sql" 2>/dev/null

start_app() {
  stop_app
  if curl -s -o /dev/null "http://127.0.0.1:$PORT/"; then echo "Port $PORT is already in use (an old server?). Stop it or set PORT."; exit 1; fi
  mysql_ "$GUIDE_DB" < "$WORK/snapshot.sql"
  (cd "$ROOT" && exec "${APPENV[@]}" PHP_CLI_SERVER_WORKERS=6 php -S "127.0.0.1:$PORT" -t public server.php >"$WORK/server.log" 2>&1) &
  SERVER_PID=$!
  until curl -s -o /dev/null "http://127.0.0.1:$PORT/login"; do sleep 0.5; done
}

mkdir -p "$WORK/shots"
if [ "$#" -gt 0 ]; then CASES=("$@"); else mapfile -t CASES < <(cd "$NODE_DIR" && node capture.mjs --list); fi
for uc in "${CASES[@]}"; do
  echo "== $uc"
  start_app
  (cd "$NODE_DIR" && BASE_URL="http://127.0.0.1:$PORT" OUT_DIR="$WORK/shots" node capture.mjs "$uc") || echo "!! $uc failed (see $LOG_DIR)"
done

echo "== optimise and copy"
if command -v pngquant >/dev/null; then
  find "$WORK/shots" -name '*.png' -print0 | xargs -0 -r -n 20 pngquant --force --skip-if-larger --ext .png --quality 80-95 --speed 1 || true
else
  python3 - "$WORK/shots" <<'PY'
import sys, pathlib
from PIL import Image
for f in pathlib.Path(sys.argv[1]).rglob('*.png'):
    before = f.stat().st_size
    img = Image.open(f).convert('RGB').quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
    tmp = f.with_suffix('.tmp.png'); img.save(tmp, optimize=True)
    tmp.replace(f) if tmp.stat().st_size < before else tmp.unlink()
PY
fi
for d in "$WORK"/shots/images/*/; do
  [ -d "$d" ] || continue
  uc=$(basename "$d"); rm -rf "$GUIDE/images/$uc"; mkdir -p "$GUIDE/images"; cp -r "$d" "$GUIDE/images/$uc"
done
mkdir -p "$LOG_DIR"
cp "$WORK/shots/log.jsonl" "$LOG_DIR/log-$(date -u +%Y%m%dT%H%M%SZ).jsonl" 2>/dev/null || true

echo "== combined HTML"
build_html
echo "done"
