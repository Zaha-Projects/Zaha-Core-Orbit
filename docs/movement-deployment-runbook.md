# Movement module — deployment runbook (Phase 4A to Phase 10)

This runbook deploys the whole Movement module, every phase from 4A to Phase 10, to an environment still running the pre-Movement code. It replaces the per-phase "Production" steps in [`movement-module-implementation-plan.md`](movement-module-implementation-plan.md) §19. Module overview: [`app/Modules/Movement/README.md`](../app/Modules/Movement/README.md).

Run it on staging first, then on production.

## 1. One deployment or a split?

**One deployment is enough.** Reasons:

- **The old split protected legacy data and users. There are none.** 4A/4B, 5A/5B and the "retire roles one release later" rule (§14.2) let live legacy data and users move over gradually. The owner confirmed (Revision 19) that nothing from the legacy transport features was used in production: no legacy rows, no legacy notifications, no users relying on the legacy roles. The pre-flight in §3 proves this before anything changes. If it fails, stop: this runbook does not apply.
- **Migrations are ordered.** They run in filename order:
  1. each legacy drop runs before the new table that reuses its name (C before the new `movement_trips`);
  2. the old `vehicles`/`drivers` drop runs after everything that used to read them was repointed.
- **The legacy import step is gone.** `movement:import-legacy-fleet` was only needed with legacy fleet data, and none exists.
- **There are no legacy URLs to redirect.** Old URLs are gone and return 404 (D23, Revision 19). No user has bookmarks or notifications pointing at them.
- **Nothing to build.** The module's JavaScript ships unminified through `AssetVersion`, so the release has no asset build.

## 2. Backup

1. Announce a short maintenance window and run `php artisan down`.
2. Take a full database dump and verify it can be read back, for example by restoring it into a scratch database or listing its tables:
   ```
   mysqldump --single-transaction --routines --triggers <db> | gzip > movement-predeploy-$(date -u +%Y%m%dT%H%MZ).sql.gz
   ```
3. Keep the previous release directory for a code rollback.

## 3. Pre-flight (read-only, must pass)

Run this **before** the new code is migrated. It only reads. It must report:

- zero holders of the legacy roles;
- zero rows in the legacy transport tables (A, B, C, `vehicles`, `drivers`);
- zero notifications linking to legacy URLs.

It exits non-zero otherwise. **If it fails, stop the deployment.** Do not set `MOVEMENT_ALLOW_LEGACY_DROP`: legacy data or holders mean the facts behind this runbook are wrong, and the owner must decide.

Save as `movement-preflight.sh`. Give credentials through a MySQL option file, not on the command line.

```bash
#!/usr/bin/env bash
# Usage: MYSQL_DEFAULTS=/path/to/my.cnf DB=<database> bash movement-preflight.sh
set -euo pipefail
q() { mysql --defaults-extra-file="$MYSQL_DEFAULTS" -N -B "$DB" -e "$1"; }
fail=0
has_table()  { [ "$(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='$1'")" = 1 ]; }
has_column() { [ "$(q "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$1' AND column_name='$2'")" = 1 ]; }
check() { # label count
  printf '%-58s %s\n' "$1" "$2"
  [ "$2" = 0 ] || fail=1
}

# 1. Legacy role holders
check "legacy role holders" "$(q "SELECT COUNT(*) FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
  WHERE r.name IN ('transport_officer','movement_editor','movement_viewer')")"

# 2. Legacy tables (a table that is already gone counts as 0)
for t in trips trip_segments trip_rounds \
         transport_requests transport_request_trips transport_request_actions transport_request_feedback \
         movement_days vehicles drivers; do
  if has_table "$t"; then check "rows in $t" "$(q "SELECT COUNT(*) FROM \`$t\`")"; else check "rows in $t (absent)" 0; fi
done
# Legacy C movement_trips has movement_day_id; the new movement_trips does not and is not checked.
if has_table movement_trips && has_column movement_trips movement_day_id; then
  check "rows in legacy movement_trips" "$(q "SELECT COUNT(*) FROM movement_trips")"
fi

# 3. Notifications linking to legacy URLs
check "notifications linking to legacy URLs" "$(q "SELECT COUNT(*) FROM in_app_notifications WHERE
     action_url LIKE '%/dashboard/transport%'
  OR action_url LIKE '%/dashboard/reports/transport%'
  OR action_url LIKE '%/dashboard/movement/fleet-overview%'
  OR action_url REGEXP '/dashboard/movement/published-trips/?([?#].*)?$'")"

if [ "$fail" != 0 ]; then echo "PRE-FLIGHT FAILED: stop the deployment."; exit 1; fi
echo "PRE-FLIGHT PASSED"
```

Keep the output with the deployment record.

## 4. Deploy the code

1. Deploy the release (`movement-module` merged) into the application directory.
2. Run `composer install --no-dev --optimize-autoloader`. `composer.lock` is unchanged by the module, so no new packages are installed.
3. **No asset build** (`npm` is not run).

## 5. Environment and configuration

Add to `.env` (all optional; the defaults are shown):

| Key | Default | Note |
|---|---|---|
| `MOVEMENT_TIMEZONE` | `Asia/Amman` | Business timezone. Storage stays UTC; `APP_TIMEZONE` is not changed. |
| `MOVEMENT_REQUEST_INDICATIVE_WINDOW_HOURS` | `3` | |
| `MOVEMENT_BOOKING_MODE` | `auto_confirm` | `auto_confirm` or `manager_approval`. Business choice; confirm before go-live. |
| `MOVEMENT_JOINING_ENABLED` | `true` | Rollback switch: `false` blocks new publishes and new joins only. |
| `MOVEMENT_ALLOW_LEGACY_DROP` | `false` | **Leave unset/false.** The pre-flight proved the legacy tables are empty, so the drop migrations do not need it. |

Driver self-service (`movement_driver_self_service` in the `settings` table) starts off. A user with `movement.settings.manage` turns it on in the app when drivers are ready.

## 6. Migrations

```
php artisan migrate --force
```

This runs the pending Movement migrations, in this order:

| Migration | What it does |
|---|---|
| `2026_11_10_000100_drop_legacy_fleet_trip_tables` | drops legacy A: `trip_rounds`, `trip_segments`, `trips` |
| `2026_11_11_000100`–`000700` | creates `movement_vehicle_types`, `movement_locations`, `movement_vehicles`, `movement_drivers`, `movement_unavailabilities`, `movement_requests`, `movement_request_legs` |
| `2026_11_11_000800_drop_legacy_transport_request_tables` | drops legacy B: `transport_request*` |
| `2026_11_18_000100_drop_legacy_movement_day_tables` | drops legacy C: `movement_trips` (old), `movement_days` |
| `2026_11_18_000200`–`000400` | creates `movement_trips`, `movement_trip_stops`, `movement_bookings` |
| `2026_11_30_000100_drop_legacy_vehicle_driver_tables` | drops the old `vehicles`, `drivers` |
| `2026_12_01_000100` | adds `booking_closes_manually` to `movement_trips` |
| `2026_12_06_000100` | creates `movement_trip_merges` |
| `2026_12_07_000100` | adds the timetable anchor to `movement_trips` |

Each drop migration refuses to drop a table that still has rows, unless `MOVEMENT_ALLOW_LEGACY_DROP=true`. After a passed pre-flight it never needs the flag. If a migration stops, do not retry with the flag; restore from §2 and report.

## 7. Seeders

**Never run `rightDatabaseSeeder` or `RolesSeeder` in production.** They rewrite role labels and grants outside Movement (Revision 3a). Run only these, in order:

```
php artisan permission:create-role movement_driver web           # creates the role only if missing
php artisan db:seed --class=MovementPermissionSeeder --force       # movement.* permissions and §14.2 grants
php artisan db:seed --class=MovementReferenceDataSeeder --force    # vehicle types bus/minibus/van/car (never overwrites)
php artisan db:seed --class=MovementRetireLegacyRolesSeeder --force
```

- **`MovementRetireLegacyRolesSeeder`** deletes the roles `transport_officer`, `movement_editor` and `movement_viewer` and their permission links. It refuses (and changes nothing) if any user still holds one of them. Running it twice is safe.
- **`movement_driver` labels.** Set them in Access → Roles: `سائق الحركة` / `Movement Driver`. Until then the role list shows the key.
- **Never** run `MovementDemoSeeder` here: it is for the user guide's screenshots only (Revision 20) and refuses outside `local`/`testing`. Check that `APP_ENV=production` before seeding.
- **People.** Give the Movement Department staff the `movement_manager` role, and drivers who will use the workspace the `movement_driver` role.

All four steps are idempotent.

## 8. Caches

```
php artisan optimize:clear
php artisan permission:cache-reset
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

## 9. Smoke tests

Log in as each of these users and check:

1. **Any user.** The sidebar shows the "الحركة / Movement" group. Overview, Schedule and My bookings open. There is no old transport item.
2. **Old URLs.** `/dashboard/transport`, `/dashboard/reports/transport`, `/dashboard/movement/fleet-overview` and `/dashboard/movement/published-trips` return **404**. `/dashboard/movement` redirects to the overview.
3. **`movement_manager`.**
   - Fleet, Drivers, Locations, Review queue, Trips, Reports and Settings open.
   - Create a vehicle and a driver, plan a trip with two stops, assign them, schedule and publish it.
4. **A `relations_officer` or `supervisor`.**
   - Create and submit a request.
   - Join the published trip from the schedule, then cancel the booking.
5. **Manager.**
   - Review the request, record the trip's departure and arrival, and open a report and its CSV export.
6. **Super-admin.** Admin reports → Operations shows Movement vehicle and trip counts.
7. **No demo data.** No user named "…تجريبي" exists and the fleet has no `DEMO-` fleet numbers (`MovementDemoSeeder` was not run).
8. **Clean-up.** Cancel or delete the smoke-test trip, request, vehicle and driver (or keep them if they are real).
9. **Rollback switch.** Optionally confirm it: set `MOVEMENT_JOINING_ENABLED=false`, `config:cache`, publishing and joining are refused; set it back.

## 10. Rollback

**Prefer a forward fix.** To stop new publishes and joins without a code rollback, set `MOVEMENT_JOINING_ENABLED=false` and run `config:cache`.

A full rollback means restoring the §2 dump and the previous release. `migrate:rollback` is **not** a reliable path. These migrations refuse to roll back:

| Migration(s) | `down()` behaviour |
|---|---|
| Every `create_movement_*` migration (vehicle types, locations, vehicles, drivers, unavailabilities, requests, request legs, trips, trip stops, bookings, trip merges) | refuses while its table has rows |
| `2026_12_01_000100` (booking_closes_manually) | refuses once any trip has a manually set booking close |
| `2026_12_07_000100` (timetable anchor) | refuses once any trip has an anchor set |
| `2026_11_18_000100` (drop legacy C) | refuses while the new `movement_trips` exists |
| `2026_11_10_000100`, `2026_11_11_000800`, `2026_11_30_000100` (drops A, B, old masters) | recreate the **empty** legacy tables; they never restore data |

The role retirement has no rollback. The legacy roles had no holders and only the shared `agenda.view` permission. If one is ever needed again, recreate it through Access → Roles.
