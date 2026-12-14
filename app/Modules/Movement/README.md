# Movement module

Shared transport for the organisation: a fleet of vehicles and drivers, movement requests, shared trips with stops, seat bookings per trip section, trip merges, execution (departures, arrivals, no-shows) and reports.

The design and every decision live in [`docs/movement-module-implementation-plan.md`](../../../docs/movement-module-implementation-plan.md) ("the plan"). The plan is authoritative; this file is a short guide. Deployment is in [`docs/movement-deployment-runbook.md`](../../../docs/movement-deployment-runbook.md). The end-user guide (Arabic) is in [`docs/user-guide/`](../../../docs/user-guide/index.md).

## What it does

- **Fleet and drivers.** Vehicle types, vehicles, drivers, saved locations, and unavailability windows (maintenance, leave).
- **Availability.** Vehicle and driver availability for a time window. Everyone sees counts per vehicle type; managers see per-vehicle and per-driver detail (D7).
- **Requests.** Staff create a request with an outbound leg and an optional return leg. The Movement Department reviews it (approve, reject, return) and fulfils it by booking seats on an existing trip or planning a new one.
- **Trips.** Managers plan a trip: stops and times, vehicle and driver, schedule, publish. Published trips appear on the schedule.
- **Bookings.** Anyone can join a published trip between two of its stops. Seats are checked per section, so a seat freed after a drop-off can be booked again. In `manager_approval` mode a join waits for a manager.
- **Merges.** A manager can merge two compatible trips and revert the merge.
- **Execution.** Managers (or drivers, while driver self-service is on) record departures, arrivals and no-shows.
- **Reports.** Six reports with CSV export (§17.2).
- **Notifications.** In-app notifications for request decisions, trip changes, cancellations and merges (§15.5).

## Layout

```
app/Modules/Movement/
  Exceptions/        domain exceptions
  Http/Controllers/  Fleet/, Requests/, Trips/, Bookings/, schedule, availability, reports, settings, driver workspace
  Models/            Vehicle, VehicleType, Driver, Location, Unavailability, MovementRequest, RequestLeg,
                     Trip, TripStop, Booking, TripMerge
  Policies/          one policy per model; abilities map to movement.* permissions
  Services/          the business rules (planning, booking, merge, execution, reports, notifications)
  Support/           MovementPermission, MovementTime (UTC <-> business timezone), MovementTransaction
                     (row locks in the §5.2 order), MovementSettings, MovementAudit, MovementWindow
routes/movement.php  every route, under /dashboard/movement, names prefixed movement.
resources/views/pages/movement/      the screens
resources/views/layouts/app/partials/movement-navigation.blade.php   the sidebar group
public/assets/js/pages/movement-*.js
```

Rules every change follows (CLAUDE.md, plan §5):

- All datetimes are stored in UTC and converted through `MovementTime`.
- Row locks are taken in the §5.2 order through `MovementTransaction`.
- Access uses permissions and policies only; no `role:` middleware.
- No branch isolation (R5). `branch_id` and `context_*` on requests are metadata only.

## Roles and permissions

Permissions are defined in `Support/MovementPermission.php` and seeded by `database/seeders/MovementPermissionSeeder.php` (plan §14).

| Permission | What it allows |
|---|---|
| `movement.requests.create` | Create and submit own requests |
| `movement.requests.view_all` | See every request |
| `movement.requests.review` | Approve, reject and return requests |
| `movement.trips.plan` | Plan, edit and schedule trips |
| `movement.trips.publish` | Publish and unpublish trips |
| `movement.trips.merge` | Merge trips and revert merges |
| `movement.trips.cancel` | Cancel trips |
| `movement.trips.execute` | Record departures, arrivals and no-shows for any trip |
| `movement.bookings.manage` | Confirm, reject and cancel anyone's booking |
| `movement.vehicles.manage` | Manage vehicle types, vehicles and their unavailability |
| `movement.drivers.manage` | Manage drivers, their leave, and user links |
| `movement.drivers.view_details` | See driver names and timelines in availability |
| `movement.locations.manage` | Manage saved locations |
| `movement.reports.view` | Open the reports and export CSV |
| `movement.driver.workspace` | Use the driver workspace (only while driver self-service is on) |
| `movement.settings.manage` | Change Movement runtime settings |

Default grants (§14.2, Revision 17):

| Role | Permissions |
|---|---|
| `super_admin` | all |
| `movement_manager` | all except `requests.create` and `driver.workspace` |
| `relations_officer`, `supervisor` | `requests.create` |
| `executive_manager` | `reports.view` (vehicles and drivers anonymised, D7) |
| `movement_driver` | `driver.workspace` |

Every authenticated user can see the overview, the schedule and trip details, join a published trip and manage their own bookings.

The legacy roles `transport_officer`, `movement_editor` and `movement_viewer` were retired in Phase 10 by `database/seeders/MovementRetireLegacyRolesSeeder.php`. It refuses to run while any user still holds one of them.

## Settings and configuration

`config/movement.php`:

| Key | Env | Default | Meaning |
|---|---|---|---|
| `timezone` | `MOVEMENT_TIMEZONE` | `Asia/Amman` | Business timezone for entering and displaying times. Storage stays UTC. |
| `requests.indicative_window_hours` | `MOVEMENT_REQUEST_INDICATIVE_WINDOW_HOURS` | `3` | Window before the required arrival used for the indicative availability on the request form |
| `buffers.*` | — | 15 / 15 / 15 % / 5 | Pre- and post-trip buffers, excess running percentage, default dwell at a stop |
| `booking.mode` | `MOVEMENT_BOOKING_MODE` | `auto_confirm` | `auto_confirm` or `manager_approval` |
| `booking.close_minutes_before_departure` | — | `60` | Default booking close before departure |
| `booking.max_passengers_per_join` | — | `10` | Maximum passengers in one join |
| `booking.joining_enabled` | `MOVEMENT_JOINING_ENABLED` | `true` | Rollback switch. `false` blocks new publishes and new joins only; existing bookings and manager actions keep working. |
| `merge.time_tolerance_minutes` | — | `60` | Merge candidates: departure within ± this |
| `merge.distance_km` | — | `2` | Merge candidates: stop distance without a saved location |
| `legacy.allow_drop_with_rows` | `MOVEMENT_ALLOW_LEGACY_DROP` | `false` | Lets the legacy-table drop migrations drop tables that still have rows. Only for a deployment with legacy data and a verified backup. |

Runtime setting stored in the shared `settings` table:

- `movement_driver_self_service`. It is off when absent. While it is off, managers record execution and drivers have no workspace. Changed on the Movement settings screen (`movement.settings.manage`).

## Main screens

All screens are in the "الحركة / Movement" sidebar group, each shown only to users with its permission (plan §16).

| # | Screen | Route name | Who |
|---|---|---|---|
| 1 | Overview | `movement.overview` (`movement.home` redirects here) | everyone |
| 2 | Fleet: vehicles and types | `movement.vehicles.*`, `movement.vehicle-types.*` | `vehicles.manage` |
| 2b | Saved locations | `movement.locations.*` | `locations.manage` |
| 3 | Drivers | `movement.drivers.*` | `drivers.manage` |
| 4–5 | Vehicle and driver availability | `movement.availability.*` | everyone (counts); managers (detail) |
| 6 | Requests | `movement.requests.*` | `requests.create` |
| 7 | Request review | `movement.requests.review.*` | `requests.review` |
| 8 | Trips and route planner | `movement.trips.*` | `trips.plan` |
| 9 | Schedule | `movement.schedule` | everyone |
| 10–11 | Trip details and join | `movement.published.*` | everyone |
| 12 | Bookings | `movement.bookings.*` | own: everyone; all: `bookings.manage` |
| 13 | Merge | `movement.trips.merge*` | `trips.merge` |
| 14 | Driver workspace | `movement.driver.*` | `driver.workspace` and a linked driver, while self-service is on |
| 15 | Reports | `movement.reports.*` | `reports.view` |
| — | Settings | `movement.settings.*` | `settings.manage` |

Run `php8.2 artisan route:list --name=movement.` for the full list.

## Tests

The tests are `tests/Feature/Movement*Test.php` and `tests/Unit/Movement*`. Most of them use `RefreshDatabase`, and some run `migrate:fresh` themselves. **Never run them against the configured default database.** Use the disposable-container procedure below (CLAUDE.md, "Test runs").

Use `php8.2` on the host; the default `php` CLI is 7.4 and cannot parse this codebase.

### Disposable-container procedure

1. Create an internal Docker network, for example `docker network create --internal mvt-net`.
2. Start MySQL 8.0 on it with a throwaway database and password.
3. Copy the source tree without `.env`:
   - committed work: `git archive HEAD | tar -x -C <dir>`;
   - uncommitted work: `git ls-files -co --exclude-standard | tar -cT - | tar -x -C <dir>`.
4. Run `composer install` on the unchanged `composer.lock` in a `composer:2` container (this step needs the network). Copy `.env.example` to `.env` and set a throwaway `APP_KEY`.
5. Run PHPUnit in a PHP 8.x CLI container with `pdo_mysql` and `intl`, on the internal network, with:
   - `APP_ENV=testing`;
   - `DB_CONNECTION=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` pointing at the container;
   - `MOVEMENT_DISPOSABLE_DB=true`, which alone lets the tests that run `migrate:fresh` execute.

   Example: `vendor/bin/phpunit --filter Movement --log-junit run.xml`.
6. Runs are strictly sequential. Every run gets a new database, dropped afterwards; never share a test database between runs.
7. Remove every container, network, image and tree copy afterwards.

### Baseline comparison

`tests/baseline-failures.txt` lists the tests that already failed before Movement (commit `b677f3f`). For a full run:

```
vendor/bin/phpunit --log-junit run.xml          # inside the container
php8.2 scripts/compare-test-baseline.php compare run.xml
```

A change is green only when "New failures" is empty.
