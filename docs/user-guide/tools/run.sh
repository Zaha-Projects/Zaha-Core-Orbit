#!/usr/bin/env bash
# Regenerates every screenshot of the Movement user guide in disposable containers (plan Revision 20; CLAUDE.md
# "Test runs"). Nothing touches the host database or a real .env.
#
#   docs/user-guide/tools/run.sh [UC-01 UC-02 ...]     # default: every use case
#
#   docs/user-guide/tools/run.sh --html-only           # only rebuild movement-user-guide.html
#
# Env: SOURCE=head (default; git archive HEAD) | worktree (git ls-files -co, for uncommitted work)
#      KEEP_IMAGES=1 keeps the built images; KEEP_RAW=1 keeps the work folder;
#      LOG_DIR (default ~/movement-guide-logs): capture log and findings, never committed.
#
# Steps: build the images (internet at build time only) → copy the tree (no .env) → composer install → an --internal
# network with MySQL 8.0 → migrate + base seeders + MovementDemoSeeder under libfaketime → snapshot. Then for each use
# case: restore the snapshot, start the app (php -S with server.php: artisan serve drops the environment, so libfaketime and the
# MOVEMENT_* switches would not reach the app; clock frozen at Tue 2026-12-15 09:00 Asia/Amman)
# with that use case's booking mode / joining switch, and run capture.mjs in the Playwright container on the same
# internal network. Finally optimise the PNGs, copy them to docs/user-guide/images and build the combined HTML.
# Sessions use the cookie driver: the file driver compares real file times with the faked clock and expires every
# session. Everything created is removed at the end.
set -euo pipefail

ROOT=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
TOOLS="$ROOT/docs/user-guide/tools"
GUIDE="$ROOT/docs/user-guide"
WORK=$(mktemp -d "${TMPDIR:-/tmp}/movement-guide.XXXXXX")
NET=mvg-net DB=mvg-db APP=mvg-app PW=mvg-pw PHPIMG=mvg-php:8.3 PWIMG=mvg-pw:1.49.1
DBPASS=$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')
FAKE_UTC='2026-12-15 06:00:00'   # = 09:00 Asia/Amman
FAKETIME_LIB=/usr/lib/x86_64-linux-gnu/faketime/libfaketime.so.1

LOG_DIR=${LOG_DIR:-$HOME/movement-guide-logs}
# Images this script may pull or build; only those that did not exist before are removed afterwards.
OWN_IMAGES=()
for img in "$PHPIMG" "$PWIMG" mysql:8.0 composer:2 php:8.3-cli mcr.microsoft.com/playwright:v1.49.1-noble; do
  docker image inspect "$img" >/dev/null 2>&1 || OWN_IMAGES+=("$img")
done
cleanup() {
  docker rm -f "$APP" "$DB" "$PW" >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
  if [ "${KEEP_IMAGES:-0}" != 1 ] && [ "${#OWN_IMAGES[@]}" -gt 0 ]; then docker rmi -f "${OWN_IMAGES[@]}" >/dev/null 2>&1 || true; fi
  if [ "${KEEP_RAW:-0}" != 1 ]; then rm -rf "$WORK"; else echo "kept $WORK"; fi
}
trap cleanup EXIT

# Node resolves packages next to the script, so scripts run from /tmp with a link to the image's node_modules.
build_html() {
  docker run --rm --network none -u "$(id -u):$(id -g)" -v "$GUIDE:/guide" "$PWIMG" \
    sh -c 'ln -s /tools/node_modules /tmp/node_modules && cp /guide/tools/build-html.mjs /tmp/ && node /tmp/build-html.mjs /guide'
}

echo "== images"
docker build -q -t "$PWIMG" -f "$TOOLS/playwright.Dockerfile" "$TOOLS" >/dev/null
if [ "${1:-}" = --html-only ]; then build_html; exit 0; fi
docker build -q -t "$PHPIMG" -f "$TOOLS/php.Dockerfile" "$TOOLS" >/dev/null
docker pull -q mysql:8.0 >/dev/null

echo "== source tree (no .env)"
mkdir -p "$WORK/tree" "$WORK/shots"
if [ "${SOURCE:-head}" = worktree ]; then
  git -C "$ROOT" ls-files -co --exclude-standard -z | grep -zv '^\.env$' | (cd "$ROOT" && tar --null -T - -cf -) | tar -x -C "$WORK/tree"
else
  git -C "$ROOT" archive HEAD | tar -x -C "$WORK/tree"
fi
test ! -e "$WORK/tree/.env"
rm -rf "$WORK/tree/docs/user-guide/images"
cp "$WORK/tree/.env.example" "$WORK/tree/.env"
sed -i -e "s|^APP_KEY=.*|APP_KEY=base64:$(head -c32 /dev/urandom | base64)|" -e 's|^APP_ENV=.*|APP_ENV=local|' -e 's|^APP_DEBUG=.*|APP_DEBUG=false|' \
  -e "s|^APP_URL=.*|APP_URL=http://$APP:8000|" -e "s|^DB_HOST=.*|DB_HOST=$DB|" -e 's|^DB_DATABASE=.*|DB_DATABASE=movement_demo|' \
  -e 's|^DB_USERNAME=.*|DB_USERNAME=root|' -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$DBPASS|" "$WORK/tree/.env"
lock_before=$(sha256sum "$WORK/tree/composer.lock")
docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/c -v "$WORK/tree:/app" -w /app "$PHPIMG" \
  composer install -q --no-interaction --no-progress --prefer-dist --no-scripts
docker run --rm -u "$(id -u):$(id -g)" -v "$WORK/tree:/app" -w /app "$PHPIMG" composer dump-autoload -q
[ "$lock_before" = "$(sha256sum "$WORK/tree/composer.lock")" ] || { echo "composer.lock changed"; exit 1; }

echo "== database (internal network)"
docker network create --internal "$NET" >/dev/null
docker run -d --name "$DB" --network "$NET" --tmpfs /var/lib/mysql:rw -e MYSQL_ROOT_PASSWORD="$DBPASS" -e MYSQL_DATABASE=movement_demo mysql:8.0 \
  --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci \
    --skip-log-bin --innodb-flush-log-at-trx-commit=0 --innodb-doublewrite=OFF >/dev/null
until docker exec "$DB" mysqladmin -uroot -p"$DBPASS" ping --silent >/dev/null 2>&1; do sleep 2; done
sleep 5

php_in_net() { # frozen clock for every PHP process
  docker run --rm --network "$NET" -u "$(id -u):$(id -g)" -v "$WORK/tree:/app" -w /app \
    -e LD_PRELOAD="$FAKETIME_LIB" -e FAKETIME="@$FAKE_UTC" -e FAKETIME_DONT_RESET=1 -e TZ=UTC "$@"
}
php_in_net "$PHPIMG" php artisan migrate --force -q
for seeder in rightDatabaseSeeder BranchSeeder SettingSeeder MovementDemoSeeder; do
  php_in_net "$PHPIMG" php artisan db:seed --class="$seeder" --force -q
done
docker exec "$DB" mysqldump -uroot -p"$DBPASS" --add-drop-table --single-transaction movement_demo > "$WORK/snapshot.sql" 2>/dev/null

echo "== browser"
docker run -d --name "$PW" --network "$NET" -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$TOOLS:/guide-tools:ro" -v "$WORK/shots:/out" \
  "$PWIMG" sh -c 'ln -s /tools/node_modules /tmp/node_modules; sleep infinity' >/dev/null

start_app() { # $1 booking mode, $2 joining enabled
  docker rm -f "$APP" >/dev/null 2>&1 || true
  docker exec -i "$DB" mysql -uroot -p"$DBPASS" movement_demo < "$WORK/snapshot.sql" 2>/dev/null
  rm -rf "$WORK/tree/storage/framework/cache/data/"* "$WORK/tree/storage/framework/sessions/"* "$WORK/tree/storage/framework/views/"*
  docker run -d --name "$APP" --network "$NET" -u "$(id -u):$(id -g)" -v "$WORK/tree:/app" -w /app \
    -e LD_PRELOAD="$FAKETIME_LIB" -e FAKETIME="@$FAKE_UTC" -e FAKETIME_DONT_RESET=1 -e TZ=UTC \
    -e MOVEMENT_BOOKING_MODE="$1" -e MOVEMENT_JOINING_ENABLED="$2" -e PHP_CLI_SERVER_WORKERS=6 -e SESSION_DRIVER=cookie \
    "$PHPIMG" php -S 0.0.0.0:8000 -t public server.php >/dev/null
  until docker exec "$PW" node -e "fetch('http://$APP:8000/login').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))" >/dev/null 2>&1; do sleep 1; done
}

docker exec "$PW" sh -c 'cp /guide-tools/*.mjs /tmp/'
if [ "$#" -gt 0 ]; then CASES=("$@"); else mapfile -t CASES < <(docker exec "$PW" node /tmp/capture.mjs --list); fi
for uc in "${CASES[@]}"; do
  read -r mode joining < <(docker exec "$PW" node /tmp/capture.mjs --env "$uc")
  echo "== $uc (booking mode: $mode, joining: $joining)"
  start_app "$mode" "$joining"
  docker exec -e BASE_URL="http://$APP:8000" -e BOOKING_MODE="$mode" -e JOINING="$joining" "$PW" node /tmp/capture.mjs "$uc" \
    || echo "!! $uc failed (see $LOG_DIR)"
done
docker exec "$APP" sh -c 'tail -n 200 storage/logs/laravel.log 2>/dev/null' > "$WORK/shots/laravel-tail.log" || true

echo "== optimise and copy"
docker exec "$PW" sh -c 'cd /out && find . -name "*.png" -print0 | xargs -0 -r -n 20 pngquant --force --skip-if-larger --ext .png --quality 80-95 --speed 1 || true; find . -name "*.png" -print0 | xargs -0 -r optipng -quiet -o2 -strip all'
for d in "$WORK"/shots/images/*/; do
  uc=$(basename "$d"); rm -rf "$GUIDE/images/$uc"; mkdir -p "$GUIDE/images"; cp -r "$d" "$GUIDE/images/$uc"
done
mkdir -p "$LOG_DIR"
cp "$WORK/shots/log.jsonl" "$LOG_DIR/log-$(date -u +%Y%m%dT%H%M%SZ).jsonl" 2>/dev/null || true
cp "$WORK/shots/laravel-tail.log" "$LOG_DIR/" 2>/dev/null || true

echo "== combined HTML"
build_html
echo "done"
