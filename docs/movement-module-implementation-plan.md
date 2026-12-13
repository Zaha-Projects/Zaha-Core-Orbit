# Movement & Fleet Management Module — Implementation Plan

> **Status:** Phases 0–10 are complete in code (2026-12-08); nothing is deployed yet. See "Project status" below.
> **Date:** 2026-11-10
> **Supersedes:** [`movement-module-architecture-proposal.md`](movement-module-architecture-proposal.md). That proposal assumed legacy data must be preserved and the existing roles and routes kept. The business has now overruled both assumptions.
> **Evidence base:** [`movement-system-discovery-audit.md`](movement-system-discovery-audit.md) ("Audit §n"), plus a fresh read-only inspection of the repository for this plan.
## Project status (2026-12-08)

- **Built (Phases 0–10, in code on `movement-module`):** fleet, drivers, saved locations and unavailability; availability views; movement requests and review; trip planning with stops, assignment, conflict checks and pairing; publishing, public joining and the section seat matrix; the public schedule (list, day, week, month); trip merging and revert; execution (manager controls, and the driver workspace behind the driver self-service setting); five reports with CSV; in-app notifications. All legacy transport code, tables, roles, redirects and URLs are removed (Phase 10). Module guide: `app/Modules/Movement/README.md`.
- **Deferred (§23):** the Maps Platform part (D10), breakdown reassignment, the Events link (D17), three further reports, the report branch/context filter (D24), a passenger manifest, email/SMS, releasing no-show seats, the dashboard card, a KPI module and other optional items. Open decisions outside Movement: D11, D18.
- **Before deployment:**
  1. a manual browser check of the main screens (RTL and mobile widths): it has never been done; every phase so far is verified by automated tests and light checks only;
  2. the pre-flight in [`movement-deployment-runbook.md`](movement-deployment-runbook.md) §3 must pass on production (zero legacy role holders, zero legacy rows, zero notifications linking to legacy URLs); then follow that runbook, one deployment for 4A to Phase 10;
  3. choose `MOVEMENT_BOOKING_MODE` for go-live (default `auto_confirm`).

> **Revision 2 (2026-11-10):** incorporates the 16-point technical review. The changes:
> - capacity is checked from Phase 5;
> - request legs are protected from over-allocation across trips;
> - the request fulfilment model is defined;
> - booking semantics are made unambiguous;
> - merge reversal, merge locking and the merge-history migration policy are specified;
> - paired-trip reservations are defined;
> - permission and visibility rules are corrected;
> - the migration rollback policy is data-safe;
> - legacy A backup and archive are separated;
> - imported-status handling is safe;
> - D11 is split into D11 and D19;
> - booking idempotency is defined;
> - operational consistency rules are added;
> - the Phase 1 scope is made explicit.
>
> The confirmed requirements R1–R15 are unchanged.
>
> **Revision 3 (2026-11-10), owner-approved, recorded before Phase 2 coding:**
> 1. **Decisions approved by the project owner:** D3, D12 and D14 are now "Approved" in §22, with the exact grants in §14.2.
> 2. **Policies:** the Phase 2 "Policies skeleton" is removed. It conflicted with "no empty placeholders", and the models don't exist yet. Each Policy is created in the phase that creates its model (Phases 3–6).
> 3. **Routes, lang and sidebar:**
>    - `routes/movement.php` and the sidebar partial move to Phase 3, where the first module route exists.
>    - No Movement lang file is created in Phase 2, because permission and role labels are read from the DB columns `name_ar`/`name_en` (VERIFIED: `pages/access/roles/index.blade.php:17-18`, `Role::getDisplayNameAttribute`). The lang file arrives with the first UI that needs it (Phase 3).
> 4. **Phase 2 acceptance:** tests assert permission **grants** per role (`hasPermissionTo`), including a per-user grant, a per-user denial (`User.php:46-55`) and super_admin's explicit grants plus `Gate::before`. Each later phase adds the HTTP/Policy tests for the §14.3 matrix rows it implements.
> 5. **Clarifications, no scope change:**
>    - `rightDatabaseSeeder` is the real, documented production-safe seeder class (`database/seeders/rightDatabaseSeeder.php`; `docs/production-seeder-safety-audit.md`), not a typo. `MovementPermissionSeeder` is appended **after** `CompleteRolePermissionSeeder`, so that `RolesSeeder` has already created `movement_driver`.
>    - `BazaarRolePermissionSeeder` is not wired into any seeder chain (VERIFIED), so there is no Bazaar path to mirror.
>    - The read-only legacy-role holder report is an artisan command in `app/Console/Commands/`. This follows the precedent of the Events module's commands (`RamadanQaCleanup`, `SyncRamadanPeriod`), which `app/Console/Kernel.php:28` auto-loads.
>
> **Revision 3a (2026-11-10), Phase 2 follow-up, recorded before the change:**
> 1. **Production seeding audit (VERIFIED, source read).** `RolesSeeder` is **not** purely additive:
>    - `updateOrCreate` rewrites `name_ar`/`name_en` of every role it defines, which undoes label edits made in Access → Roles (`RolesController.php:58,99`);
>    - `givePermissionTo` re-adds every default grant in its map, which undoes grants an administrator removed (`RolesController.php:64,104` uses `syncPermissions`);
>    - it revokes `ramadan_iftars.execute` from `followup_officer` (documented in `docs/production-seeder-safety-audit.md`).
>
>    `RolePermissionSeeder` and `EvaluationWorkflowAccessSeeder` likewise rewrite permission/role labels. So Phase 2 production does **not** run `rightDatabaseSeeder` or `RolesSeeder`. The Phase 2 production sequence (§19 Phase 2, "Production") uses only Spatie's `permission:create-role` (find-or-create, touches no other row) and `MovementPermissionSeeder`. The `rightDatabaseSeeder` wiring is unchanged and still serves fresh and dev installs. **Status: Approved by the project owner (Revision 4).**
> 2. **Missing-role behaviour (VERIFIED by test).** If `movement_driver` does not exist, `MovementPermissionSeeder` prints a warning, skips that role's grants and never creates the role. Added to the Phase 2 acceptance list.
> 3. **R4 exception, approved by the project owner (2026-11-10).** The module's artisan commands live in `app/Console/Commands/Movement*.php`, not under `app/Modules/Movement`, because Laravel 8 auto-loads commands only from that directory (`app/Console/Kernel.php:28`). This is the only R4 exception; every other module artefact stays under `App\Modules\Movement` or the module paths in §5.
>
> **Revision 4 (2026-11-11), owner-approved, recorded before Phase 3 coding:**
> 1. **Decisions approved by the project owner:** D1, D6, D7, D8 and D19 are "Approved" in §22. D1 inventory result: **unknown** (not supplied), so the import command ships and its production step is "run with `--dry-run` first, then decide" (§18.4).
> 2. **Revision 3a production sequence approved.** Production never runs `rightDatabaseSeeder` or `RolesSeeder` for Movement; Phase 3 appends `MovementReferenceDataSeeder` to the sequence (§19 Phase 3, "Production").
> 3. **Saved-locations screen.** §16 gains screen **2b — Saved locations** (`movement.locations.manage`, manager CRUD). A pasted Google Maps link fills latitude/longitude through the existing `App\Support\GoogleMaps::locationQuery()` parsing.
> 4. **Sidebar.** The module partial adds a "الحركة / Movement" group showing only the items that exist in the current phase, each gated by its permission. The legacy transport sidebar items stay until B and C are retired; the replacement completes in Phase 5 (§16).
> 5. **Unique identifiers with soft deletes.** `fleet_number`, `plate_number`, `licence_number` and `movement_drivers.user_id` are unique **including soft-deleted rows**. A soft-deleted record is restored, never re-created with the same identifier; validation messages say so.
> 6. **Import ordering.** Phase 5's pre-flight gains: "the legacy fleet import has been run, or the owner has confirmed it is not needed, before the old-master drop is deployed".
> 7. **Trip-dependent rules** (§13.6 capacity floor, reassignment) are built in Phase 5. In Phase 3 capacity edits are unrestricted because no trips exist.
> 8. **Imported vehicles without type or capacity** (owner decision): `movement_vehicles.vehicle_type_id` and `passenger_capacity` are **nullable in the database**, because legacy `vehicles` has neither (VERIFIED: `2024_02_01_012000_create_vehicles_table.php`). Manual create/edit requires both (capacity ≥ 1). A vehicle cannot leave `pending_verification` until both are set. Public counts skip vehicles without a type.
> 9. **Legacy vehicles without `vehicle_no`** (owner decision): reported as "missing vehicle_no" and not imported.
> 10. **Import idempotency column.** `legacy_source_id` (unsigned bigint, nullable, **unique**) on `movement_vehicles` and `movement_drivers`. Chosen over deriving idempotency from `fleet_number` because legacy drivers have no natural unique key (only `name`/`phone`), and a manager may rename a fleet number after import. Unique (rather than only indexed) makes a double import impossible at the database level; NULLs do not collide in MySQL.
> 11. **`MovementReferenceDataSeeder` uses `firstOrCreate` by `code`** (owner decision), not `updateOrCreate`: vehicle types are manager-maintained (§7.1), so the seeder creates missing types and never overwrites edits. `default_capacity` is seeded as NULL (no invented capacities).
> 12. **Unavailability CHECK constraint not added.** The production MySQL version cannot be verified (§3, UNVERIFIABLE), and enforced CHECKs need 8.0.16+. "Exactly one of `vehicle_id` / `driver_id`" is enforced in the Form Request and the model (`saving` guard).
> 13. **Public fleet overview** is `MovementDashboardController@fleet` (§5.2), route `movement.fleet.overview`, for every authenticated user: per-type counts (total / operational / unavailable), capacity distribution and the active driver count. Nothing per vehicle, no names (D7).
> 14. **Active user for linking** means `users.status = 'active'` (VERIFIED: the Users screen offers `active`/`inactive`, `UsersController.php:62,120`; registration sets `active`).
> 15. **Implementation helpers (clarification, no scope change):** `Support/MovementAudit.php` writes the §15.6 audit rows; `Policies/ChecksMovementPermission.php` is the shared policy check (active user + permission, per-user denials win). No services are created in Phase 3 (§5.2: services start in Phase 4).
>
> **Revision 5 (2026-11-11), owner-approved, recorded before Phase 4 coding:**
> 1. **Decisions:** D2 Approved (no second stage; the Movement Manager is the only approver, R15; no `pending_secondary_approval`, no flag). D20 **partially approved — request part**: `client_token` idempotency (§11.7) and a named limiter `movement-requests`, 10 writes/minute per user, on create, update, submit, resubmit and cancel. The booking parts of D20 stay open for Phase 6. B retirement confirmed: no `transport_request*` data is migrated or archived (R3); only the disaster-recovery backup protects it (§18.1).
> 2. **Two release sets.** Phase 4 ships as **4A** (new request workflow; B keeps working) and **4B** (guarded B drop, B code/routes/views/lang removal, officer-dashboard card removal, redirects of old B URLs to `movement.requests.index` for one release). 4B deploys only after 4A is verified live (§18.6).
> 3. **Deferred to Phase 5:** the "suggested published trips" list (§8.2; fully available from Phase 6); cancelling an approved request's bookings and the "no serving trip `in_progress`" guard; the full §8.5 derivation. Phase 4 creates `fulfilment_status`, `fulfilment_dropped_at` and `refreshFulfilment()` covering only `not_applicable`, `unallocated` and `cancelled`. `MovementAvailabilityService` is created with `summary()` only (operational status + `movement_unavailabilities`, aggregated per type, plus the free active driver count); trip windows and paired reservations arrive in Phase 5.
> 4. **Indicative window:** `config('movement.requests.indicative_window_hours')`, default 3; window `[required_arrival − hours, required_arrival)`. Replaces the undefined "default_duration_estimate" in §8.2. The only config key added in Phase 4.
> 5. **`reference_no`** = `MV-{local year}-{id zero-padded to 6}`, set right after the insert inside the same transaction. Unique by construction; no counter table.
> 6. **`travel_date`** is never input: it is the local (`Asia/Amman`) date of the leg's `required_arrival_at`. The column stays for filtering (§7.7).
> 7. **Manager recipients:** `MovementNotifier` resolves candidates through the role and direct-permission queries, then keeps only users for whom `hasPermissionTo('movement.requests.review')` is true (per-user denials, `User.php:46-55`) and `status = 'active'`.
> 8. **Verified:** `departments` exists (`2024_02_01_010200_create_departments_table.php`), so `movement_requests.department_id` is a nullable FK, `nullOnDelete`. The requester's branch is `users.branch_id` (nullable FK, `2014_10_12_000000_create_users_table.php:25`); `movement_requests.branch_id` defaults to it and is metadata only (R5), `nullOnDelete`.
> 9. **Clarifications (no scope change):**
>    - FKs (D19): `requester_id` restrict; `decided_by`, `cancelled_by` null on delete; leg `origin_location_id`/`destination_location_id` restrict (locations soft-delete).
>    - Context (§8.2) in Phase 4 is department, branch and a free-text `context_label`. `context_type`/`context_id` exist but stay NULL until the Events link (Phase 9, D17).
>    - Manager actions (start review, approve, return, reject, cancel) require `movement.requests.review`. A manager's cancel notifies the requester; a requester's cancel notifies the managers (§8.4, §15.5).
>    - `summary()` takes an optional minimum capacity so the panel shows "vehicle types with capacity ≥ passenger count" (§8.2). Driver availability follows §13.2: active, licence not expired by the window end, no overlapping leave.
>    - `preferred_departure_at`, when given, must be before that leg's `required_arrival_at`.
>    - The §11.7 table's `movement-bookings` limiter on "request-submit" is replaced, for requests, by `movement-requests` (D20 request part).
>    - Implementation files beyond the §5.2 tree: `Exceptions/IllegalMovementTransition.php` (the domain exception for illegal transitions, shown as a friendly message). `MovementAudit::record()` takes an optional actor id so workflow audit rows name the acting user.
>    - B inventory (VERIFIED, `grep`): every reference is in the §18.3 list. There is **no** B sidebar item. `tests/Feature/MovementLegacyFleetTripRetirementTest.php` lists the B route names as "must still exist" and is updated in 4B. No other table has an FK to the B tables.
>
> **Revision 5a (2026-11-11), owner-requested Phase 4 follow-up, no new scope:**
> 1. **Leaving `pending_verification` (clarifies Revision 4 item 8 and §7.3/§18.4):**
>    - **Vehicles.** A vehicle leaves `pending_verification` only through the status change (`VehicleStatusRequest`), which refuses while `vehicle_type_id` is NULL or `passenger_capacity` < 1 (`Vehicle::isClassified()`). The edit form requires both (capacity ≥ 1). The create form never offers `pending_verification`.
>    - **Drivers (newly stated).** A driver leaves `pending_verification` only through the driver edit form, which requires `name`. The licence fields stay optional, because D8 approves tracking only; blocking expired licences at assignment is Phase 5 (§13.2). `pending_verification` cannot be chosen on create and cannot be set again once a driver has left it.
>    - Tested in `MovementFleetHttpTest`.
> 2. **Phase 10 scope:**
>    - remove the 4B redirect routes for the old B URLs and their temporary route names (`role.transport.requests.index`, `.process`, `.feedback`), plus any later legacy redirects;
>    - new open decision **D23**: keep those redirects until old `in_app_notifications` rows that link to legacy URLs are purged, or remove them on a fixed date.
> 3. **4A assets (VERIFIED in a disposable `node:18` container, 2026-11-11):**
>    - The project's build command is `npm install` then `npm run production` (`package.json` → `mix --production`). `webpack.mix.js` is meant to write a `.min.js`/`.min.css` next to every file under `public/assets`.
>    - That command currently fails, for reasons outside Movement, and produces no `.min` files:
>      - there is no `package-lock.json`, so a fresh install gets webpack 5.112, which no longer has `webpack/lib/SizeFormatHelpers`, required by laravel-mix 6.0.49;
>      - with an older webpack, `webpack.mix.js:40,45` calls `mix.minify({ src, output })`, but laravel-mix 6 expects `minify(src, output)` (`TypeError: source.replace is not a function`);
>      - with that call fixed, `mix.version()` still fails on `/public/js/app.js` (ENOENT).
>    - The 96 committed `.min` files predate this. Newer pages (`movement-fleet.js`, `kpi-*.js`, `bazaar-*.js`, `movement-requests.js`) have no `.min`, and `AssetVersion::url()` serves the plain file.
>    - **4A therefore has no asset build step.** `movement-requests.js` ships unminified, like `movement-fleet.js` in Phase 3.
>    - Repairing the build (lockfile or pinned webpack, `minify` call, `version` paths) is a project-wide change outside this plan, for the owner to schedule.
> 4. **Test baseline (process, recorded in `CLAUDE.md`):**
>    - `tests/baseline-failures.txt` lists the failing tests of the pre-Movement commit `b677f3f` (the parent of `ea11b87`, the first transport-removal commit), run in the disposable container setup;
>    - `scripts/compare-test-baseline.php` reports new failures and newly passing tests against it.
>
> **Revision 6 (2026-11-18), owner-approved, recorded before Phase 5 coding:**
> 1. **Decisions:**
>    - **D4 Approved** for Phase 5: pre-trip 15 min, post-trip 15 min, excess running 15 %, dwell 5 min, in `config('movement.buffers')`. The merge tolerance and distance (Phase 8) and the booking close time (Phase 6) stay open.
>    - **D22 Approved:** by default the driver waits with the vehicle between paired trips (`driver_waits_between` defaults to the pair's `vehicle_waits_between`); the manager can change it per pair.
>    - **D10 clarified:** Phase 5 uses no Google key (Maps directions link and the keyless embed only). D10 is a Phase 8-only decision and is removed from Phase 5's decision list.
>    - **D1:** the owner has **not** yet confirmed that the legacy import ran or is not needed. 5B does not start until the owner confirms it explicitly.
> 2. **Release sets.**
>    - **5A** (first release): C retirement (code and guarded drop, which must precede the new `movement_trips`, §18.3); `movement_trips`, `movement_trip_stops`, `movement_bookings`; models `Trip`, `TripStop`, `Booking`; `SeatCapacityService`; the full `MovementAvailabilityService`; `TripSchedulingService`; the `MovementRequestWorkflow` changes; `TripPolicy`; the route planner; trip notifications; the sidebar item "Trips".
>    - 5A has a **review stop**. 5A-1 covers the migrations, models, services, policy and their tests, with no UI and no notifications. 5A-2 adds the planner UI, the trip routes and the notifications, and starts only after the owner reviews 5A-1.
>    - **5B** (later release, after 5A is live **and** D1 is confirmed): the guarded drop of the old `vehicles`/`drivers` and their code, routes, views and lang; `Branch::vehicles()`; the admin-overview change (item 7); deletion of `movement:import-legacy-fleet`; the transport-officer dashboard and its route; the `/dashboard/transport*` redirects; removal of `$canAccessTransportSidebar`, which completes the §16 sidebar replacement.
> 3. **Trip transitions and permissions in Phase 5:**
>    - only `draft → scheduled`, `scheduled → draft` and `draft`/`scheduled → cancelled`; publish and unpublish stay in Phase 6;
>    - planning, stops, times, assignment, pairing and allocation use `movement.trips.plan`; schedule and unschedule use `movement.trips.publish`; cancel uses `movement.trips.cancel`.
> 4. **Deallocate and re-allocate** (§11.6) are `TripSchedulingService` operations under `movement.trips.plan`, with the same lock order, revalidation and tests as `allocateRequestLeg()`. Deallocation cancels or reduces the request booking.
> 5. **Resource changes after assignment** (new §13.6 rows):
>    - **Blocked:** while a vehicle or driver is on a non-terminal trip (`draft`, `scheduled`, and `published` from Phase 6), the vehicle cannot be set to `maintenance`, `out_of_service` or `inactive` or be soft-deleted, and the driver cannot be set to `inactive` or be soft-deleted. The error names the blocking trips.
>    - **Allowed but flagged:** unavailability windows (maintenance, leave, other) and licences that expire before the trip ends are allowed. They appear in `conflictsFor()` (the trip's conflicts panel) and block `draft → scheduled` until resolved. A trip that is already scheduled stays scheduled.
> 6. **Licence rule (§13.2, D8):**
>    - A licence is valid for a window `[s, e)` when its local expiry date is on or after the local date of the last instant before `e` (`e − 1 s`). A window ending exactly at local midnight therefore needs the licence only through the previous day.
>    - A NULL `licence_expires_on` means "not tracked", and the driver is assignable.
>    - An active driver with an expired licence stays active, appears in the manager's licence flags (Phase 3), and is not assignable.
>    - `summary()` (Phase 4) uses the same rule, so the counts and the assignment check agree.
> 7. **Admin overview:** in 5B, `AdminReportsService::overview()` counts `App\Modules\Movement\Models\Vehicle` instead of the legacy model, keeping the `vehicles` key, with a test that the admin overview loads. This moves that one item from §17.1/Phase 9 into Phase 5.
> 8. **Moved or deferred:**
>    - the "suggested published trips" list (§8.2) moves entirely to Phase 6;
>    - the manager's reduction of a leg's `passenger_count` with a reason (§11.6) is **deferred, not dropped**; a later revision assigns its phase. Requester edits in `draft`/`returned` are unchanged.
> 9. **§18.3** line references were refreshed against the code (VERIFIED 2026-11-18).
> 10. **Trip `reference_no`** (owner decision, 2026-11-18) = `MT-{local year}-{id zero-padded to 6}`, set right after the insert inside the same transaction (the Revision 5 rule, with a trip prefix).
> 11. **`seat_capacity` before a vehicle is assigned** (owner decision, 2026-11-18):
>    - the column is nullable, and empty on a new draft;
>    - the manager can set it, or the first vehicle assignment fills it with the vehicle's capacity;
>    - it must always be ≤ the assigned vehicle's capacity and ≥ the current max section load (§13.5);
>    - allocation is refused while it is empty.
> 12. **Editing a scheduled trip that has a flagged conflict** (owner decision after the 5A-1 review, 2026-11-18): every edit of a scheduled trip is checked against the result.
>    - An edit that resolves the conflict and leaves the trip valid is allowed, and the trip stays scheduled. Examples: replacing the conflicting vehicle or driver, or moving the times out of a leave or maintenance window.
>    - An edit that leaves any conflict in place is refused, and nothing changes.
> 13. **Assignment before timing** (owner decision, 2026-11-18): a vehicle or driver may be assigned to a draft trip without a complete timetable. `conflictsFor()` then reports `availability_not_checked` until the trip has times, and availability is checked when it does.
> 14. **Retired C URLs** (VERIFIED in code, 2026-11-18): no code ever wrote a link to C's `/dashboard/transport/movements*` URLs into persisted data.
>    - C created no in-app notifications (`MovementsController` only redirected).
>    - `audit_logs` rows written by `TrackUserOperations` store the route *name* (e.g. `role.transport.movements.update`) as text, and no screen renders it as a link.
>    - So C's URLs return 404 after 5A, with no redirects (unlike 4B). Production data itself is not visible to the developer. An optional read-only DBA check before deploy: `SELECT COUNT(*) FROM in_app_notifications WHERE action_url LIKE '%/dashboard/transport/movements%'`; a non-zero result would reopen this item.
> 15. **Approved as proposed** (owner, 2026-11-18):
>    - a pair of draft trips reserves nothing; the reservation starts once a leg is scheduled (§13.7);
>    - request cancellation skips bookings on trips that already ended (completed, cancelled, merged);
>    - the managers' "fulfilment dropped" notification moves to 5A-2.
>
> **Revision 7 (2026-11-30), recorded before 5A-2 coding.** Items 1–4 were approved by the owner on 2026-11-30. Items 5–6 filled gaps the plan leaves open; the owner answered them on 2026-11-30 (5A completion), as recorded under each item.
> 1. **Notification links per recipient** (§15.5; Approved). In Phase 5 the only trip page is the manager planner, so:
>    - users who may open the planner (`TripPolicy::view`) get `movement.trips.show`;
>    - request owners get their request page, `movement.requests.show`;
>    - drivers get no link until a driver page exists (screen 14).
> 2. **Trip cancelled recipients** (Approved): §15.3 applies, which is a superset of §15.5: active bookers, the driver, request owners **and managers**. The §15.5 row is updated.
> 3. **`movement.trip.driver_changed`** (Approved) fires on every driver change of a `draft` or `scheduled` trip (assign, replace, remove), to the new and the previous driver. An edit that keeps the same driver sends nothing.
> 4. **Vehicle-type change notice to bookers** (§15.3 "vehicle/driver change" row; Approved): **deferred, not dropped**. **Assigned to Phase 6** by the owner (2026-11-30); see the Phase 6 scope.
> 5. **Fulfilment drop notice** (**Approved** by the owner, 2026-11-30):
>    - type `movement.request.fulfilment_dropped` (new §15.5 row);
>    - recipients: managers; link `movement.requests.show`;
>    - sent in the transaction that records `fulfilment_dropped_at`, so a refused change sends nothing.
> 6. **Trigger details** (owner answer, 2026-11-30: **approved with one change**):
>    - `movement.trip.rescheduled` fires when a `scheduled` trip's planned times or its stops (set, order, name, address) change, to the active bookers and the driver. Edits of draft trips send nothing; draft trips are announced by `movement.trip.scheduled`.
>    - **Changed by the owner:** a pickup/drop-off flag change of a stop on a `scheduled` trip also sends `movement.trip.rescheduled`, but **only to the bookers whose allocated passengers board or alight at that stop** (not the driver, not other bookers). When the same edit also changes times or stops, the full notice above covers everyone once.
>    - The user who performs an action is never notified of it (**Approved**).
> 7. **5A completion** (Phase 5 gap check, 2026-11-30; no scope change, these items were already in the plan but not yet built):
>    - the review-queue filter "approved requests needing re-planning" (§8.5), with a badge on the request status;
>    - the notice to the drivers of affected trips when a request is cancelled (§8.4, §15.5 `movement.request.cancelled`);
>    - drag to reorder stops (§9.1 step 2), next to the up/down buttons.
>
> **Revision 8 (2026-11-30), owner-approved, recorded with 5B:**
> 1. **D1 confirmed** by the owner on 2026-11-30: the legacy import is **not needed**: the old `vehicles` and `drivers` tables are empty on production (owner, 2026-11-30; Revision 9). `movement:import-legacy-fleet` is deleted in 5B; the 5B pre-flight no longer waits for an import.
> 2. **Redirect target** (§18.3): `/dashboard/transport*` redirects to `/dashboard/movement`. That URL had no route, so 5B adds `movement.home` at `/dashboard/movement`, which redirects to the fleet overview (`movement.fleet.overview`) until the Overview (screen 1, Phase 7) replaces it. The 4B request redirects keep their own target and route names until Phase 10 (D23).
> 3. **Old-masters drop** (`2026_11_30_000100_drop_legacy_vehicle_driver_tables`, category 4, the last Phase 5 migration). Besides the §18.1 row guard and flag, it refuses on MySQL while any other table still has a foreign key to `vehicles` or `drivers`, and it names those keys. `down()` recreates the empty 2024 structure only.
> 4. The admin overview `vehicles` count reads `App\Modules\Movement\Models\Vehicle` (Revision 6 item 7). That overview is not cached; only the relations report is, so no cache refresh is needed for this count.
>
> **Revision 9 (2026-11-30), owner-approved, before Phase 6 planning:**
> 1. **D1 reason:** the old `vehicles` and `drivers` tables are empty on production. This replaces "no reason was stated" in Revision 8 item 1.
> 2. **5B production pre-flight** (Phase 5, "Production — 5B" step 2) must pass before the drop:
>    - count the rows of `vehicles` and `drivers`;
>    - if any rows exist, each must have a matching Movement fleet record (`legacy_source_id`);
>    - unmatched rows are listed, and any unmatched row stops the deploy.
> 3. **Manager's reduction of a leg's `passenger_count`** (§11.6, deferred by Revision 6) is **assigned to Phase 6**, with booking management. It is a manager correction of demand that must be refused below the leg's current allocation, and it uses the same leg-then-trip locking and fulfilment refresh that Phase 6's booking management builds on. No later phase is a better fit: Phases 7–12 do not touch request legs or allocations.
>
> **Revision 10 (2026-12-01), owner-approved, before Phase 6 coding** (answers to the Phase 6 planning questions):
> 1. **D5 Approved:** `auto_confirm` is the default. `manager_approval` is built too and switchable through `movement.booking.mode`. Managers get one `movement.booking.created` notice per join (no digest).
> 2. **D9 Approved for Phase 6:** counts only, no passenger names.
> 3. **D20 booking part Approved:** at most 10 passengers per join (`movement.booking.max_passengers_per_join`); one active join booking per user per trip; limiter `movement-bookings`, 10 writes/minute per user, on join and cancel.
> 4. **D4 booking close Approved: 60 minutes** (`movement.booking.close_minutes_before_departure`).
>    - Publishing sets `booking_closes_at` = planned departure − 60 min.
>    - Retiming a published trip recomputes it, unless the manager set it manually.
>    - A manual value is kept on retime. The planner shows it as manual and can reset it to automatic.
>    - The manual state is stored in a new column `movement_trips.booking_closes_manually` (boolean, default false). This is **Phase 6's only schema change** (owner-approved). It is category 5 (§18.0): additive, on a table that already holds data; `down()` refuses while any trip has a manual close time.
> 5. **`allows_join`:** the manager controls it in the planner, default on. Joining is always closed while a trip is not `published`.
> 6. **Rollback flag `movement.booking.joining_enabled`** (env `MOVEMENT_JOINING_ENABLED`, default true). When false, it blocks new publishes and new joins only. Existing bookings, cancels and manager actions keep working.
> 7. **Minimal published-trips list in Phase 6:**
>    - shows upcoming published trips with joining open: date, route summary and free seats;
>    - links to the public trip page;
>    - replaced by Phase 7's schedule (screen 9).
> 8. **Manager-created bookings** (`source='manager'`, §7.10, §14.1) are **deferred to Phase 9**. They are a day-of-operation tool: booking on someone's behalf or adding walk-in passengers at the stop. That belongs with Phase 9's manager execution controls and no-show handling. Phase 9 reuses Phase 6's `BookingService` and trip locking, with no schema change.
> 9. **Booking edits:** cancel and re-book only. A join booking's span or passenger count is not edited (refines §11.7).
> 10. **Notification links:** trip notices link to the public trip page (screen 10) from 6B. This replaces Revision 7 item 1 for bookers and request owners. Request decisions keep linking to the request page. Drivers still get no link until screen 14.
> 11. **Suggested published trips** (§8.2):
>     - matches saved locations only: a leg whose origin and destination are saved locations, and a published trip with stops for both, pickup before drop-off;
>     - the same local date as the leg;
>     - enough free seats on that span for the leg's passengers;
>     - free-text places get no suggestions.
> 12. **New notification types** (§15.5):
>     - `movement.trip.vehicle_changed`: to active bookers when the vehicle type changes on a scheduled or published trip;
>     - `movement.trip.unpublished`: only when a published trip drops to draft because its vehicle or driver was removed; a manual unpublish sends no notice to bookers, because their bookings are kept and the trip still runs;
>     - `movement.request.leg_reduced`: to the requester when the manager reduces a leg.
> 13. **Leg reduction** (§11.6, Revision 9):
>     - approved requests only, reason required;
>     - refused below the leg's current allocation;
>     - takes the leg lock and refreshes fulfilment;
>     - UI on the request page, manager view only.
> 14. **`completed` fulfilment** stays in Phase 9 and is removed from the Phase 6 scope.
> 15. **Sub-phases:** 6A (backend: publish/unpublish and the published-trip edit rules, booking close, `allows_join`, `BookingService`, `BookingPolicy`, `TripPolicy` publish/unpublish, config keys, the flag and the limiter; no UI, no notifications) → **review stop** → 6B (routes, screens 10–12, the published-trips list, the suggested trips, publish controls, all Phase 6 notifications).
> 16. **Published-trip edit rules** (§15.3, fixing the Phase 5 limits):
>     - edits are allowed on `draft`, `scheduled` and `published` trips;
>     - every edit of a scheduled or published trip must leave it valid;
>     - removing the vehicle or driver drops a scheduled or published trip to `draft`; a published trip is unpublished, keeps its bookings and loses its booking close time;
>     - the rescheduled, flag-change and driver-change notices apply to published trips as they do to scheduled ones.
> 17. **Leg reduction permission** (owner decision, 2026-12-01): `movement.requests.review`, through `MovementRequestPolicy::reduceLeg`. It changes approved demand, so it stays with the approver.
>    - Every trip notification is written inside the operation's transaction, so a refused or rolled-back edit sends nothing.
>
> **Revision 11 (2026-12-03), owner-approved, recorded before 6B coding:**
> 1. **Booker's receipt** (§15.5 vs Revision 7 item 6). In Phase 6 the booker is always the user who joins, so "the actor is never notified" would cancel the §15.5 booker confirmation. **Decision:** `movement.booking.created` goes to the booker as an explicit exception to the actor rule (in `manager_approval` mode it tells them the booking is pending). Managers still get one notice per join (D5), and the actor rule applies to every other notice.
> 2. **Public trip page of a trip that is not published** (screen 10; Revision 10 item 10 links trip notices there, including for scheduled, unpublished and cancelled trips). **Decision:**
>    - a published trip's page is open to every active user;
>    - any other trip's page is open only to users with a booking on it (any status), the owners of its request bookings, and users who may open the planner (`TripPolicy::view`); everyone else gets 404;
>    - those users see the status, stops, times and their own bookings, with no join form. The D7 rule (no driver, booker, fleet number or plate) applies to every public page.
>
> **Revision 12 (2026-12-06), owner-approved, recorded before Phase 7 coding** (answers to the Phase 7 plan check):
> 1. **D16 Approved:** no calendar library. The schedule's day, week and month views are server-rendered grids (§16 "Calendar implementation").
> 2. **Day view vs D7.** The public day view has **one row per trip** on the hour axis, labelled with the route and the vehicle type. It replaces §16's "rows per vehicle" on the public schedule; per-vehicle detail stays on screen 4 for managers (`movement.vehicles.manage`).
> 3. **Which trips the schedule shows** (screen 9, Revision 11):
>    - every active user sees published trips;
>    - a user also sees non-published trips that have not ended (draft, scheduled) on which they have a booking, marked with their status;
>    - planners (`TripPolicy::viewAny`) see every status through a status filter.
> 4. **From, to and via filters:** dropdowns of saved locations (the Revision 10 item 11 rule: a stop with that `location_id`; from before to). An optional "stop name contains" text field also matches free-text stop names. Every filter combines with the others.
> 5. **Fleet overview absorbed by the Overview** (screen 1):
>    - `/dashboard/movement/fleet-overview` (`movement.fleet.overview`) redirects to the Overview, and its sidebar item is replaced;
>    - `movement.home` points at the Overview (replaces Revision 8 item 2's interim target);
>    - checked in code: nothing stores a link to the old URL (no notification or audit row is written with it). Old bookmarks are covered by the redirect.
> 6. **Phase 6's minimal published-trips list** is replaced by the schedule. `movement.published.index` redirects to it; the trip page, join and suggestions routes keep their names.
> 7. **Manager panels and details, by permission:**
>    - Overview "today's trips" and "conflicts": `movement.trips.plan`;
>    - Overview "pending requests": `movement.requests.review`;
>    - Overview "licences expiring": `movement.drivers.manage` or `movement.drivers.view_details`;
>    - screen 4 per-vehicle list: `movement.vehicles.manage`;
>    - screen 5 driver names and timeline: `movement.drivers.view_details` (`movement.drivers.manage` also qualifies, as in `DriverPolicy::viewAny`).
> 8. **Time handling** (§9.5): day and week boundaries are local (`Asia/Amman`). A trip crossing midnight appears on both days, cut at midnight in the grid, with its real times shown.
> 9. **Month view:** each day cell shows trip chips (time and route), with "+N more" linking to that day's view.
> 10. **Default windows:** the Overview and screens 4–5 use now → +24 h; the schedule uses today → +7 days.
> 11. **JSON availability endpoint** (Phase 7 scope): the existing `movement.availability.summary` also accepts a `from`/`until` local window, alongside its Phase 4 `required_arrival_at` form. Aggregates only (D7).
>
> **Revision 13 (2026-12-06), owner-approved, recorded after Phase 7 and before Phase 8 planning** (plan only; no code):
> 1. **Week start approved:** weeks start on **Sunday** (the Jordanian working week) in the schedule's week and month views. This confirms the Phase 7 implementation choice.
> 2. **Phases 8–12 merged into three.** Only phase numbers change; decision IDs (D1–D23) and revision numbers are unchanged.
>
>    | Old phase | New phase |
>    |---|---|
>    | 8 Trip consolidation and merging | **8 Planner tools**, merging part (required; sub-phases 8A, 8B) |
>    | 9 Google Maps Platform (optional) | **8 Planner tools**, Maps part (optional, behind its flag; sub-phase 8C, only if D10 is Approved; deferred if D10 is "no key") |
>    | 10 Driver workspace and execution tracking | **9 Operations and reporting**, operations part (sub-phases 9A, 9B) |
>    | 11 Reports, integrations, remaining notifications | **9 Operations and reporting**, reporting part (sub-phase 9C) |
>    | 12 Role retirement, documentation, final cleanup | **10 Final cleanup** (scope unchanged; separate and last because it is destructive and depends on time after deploy) |
>
> 3. **Every reference renumbered** with the table above: earlier revision notes, moved-item owners (Phases 5 and 6), the §9.2 and §9.3 Maps notes, the §19 diagram and "Required vs optional", §20 risks, and §22 (decision notes and "Blocks"). Code and test comments that cite old numbers are listed in item 6, not edited.
> 4. **Gap fixed:** Phase 5 moved planning-time consolidation (§12.2, "combine legs") to Phase 8, but the old Phase 8 scope did not list it. The new Phase 8 scope lists it.
> 5. **Dependency findings from the merge:**
>    - §12.4 allows a revert only while "no stop of the target has been executed". Execution tracking arrives in Phase 9, so in Phase 8 the guard is the target's status (`scheduled` or `published`; no `in_progress` transition exists yet). Phase 9 adds the executed-stop check (listed in its scope).
>    - Merge notices to drivers carry no link until screen 14 (Phase 9), as Revision 7 item 1 already says for other driver notices.
>    - Manager-created bookings (Phase 9) must move with a merge like the other sources; `TripMergeService` moves bookings regardless of `source`, and Phase 9 adds a merge test with a manager booking.
>    - Reports (9C) read execution data (actual times, no-shows), so they come after 9A–9B.
>    - The Maps part (old Phase 9) depended only on Phase 5. Inside Phase 8 it now waits for merging; nothing in merging depends on it.
>    - No item of a merged phase depends on a later phase other than those listed above.
> 6. **Code and tests that cite old phase numbers** (comments and one test name; left as they are, since renaming is not needed for correctness):
>    - `app/Modules/Movement/Models/Trip.php:15`: "Merging (Phase 8) and execution (Phase 10)" (execution is now Phase 9);
>    - `app/Modules/Movement/Services/BookingService.php:29` and `Http/Controllers/Bookings/BookingDecisionController.php:18`: "Manager-created bookings are Phase 10" (now Phase 9);
>    - `app/Console/Commands/MovementLegacyRoleHolders.php:10`: "retires in Phase 12" (now Phase 10);
>    - `tests/Feature/MovementLegacyFleetTripRetirementTest.php:11,57,59` and the test name `test_legacy_b_redirect_routes_remain_until_phase_12` (now Phase 10);
>    - `tests/Feature/MovementTripSchedulingServiceTest.php:617`: "execution arrives in Phase 10" (now Phase 9);
>    - `database/migrations/2026_11_18_000200_create_movement_trips_table.php:13`: "Phases 6–10" (historical migration; never edited).
>    No lang or config key cites a phase number. The comments are updated when their phase next touches the file.
>
> **Revision 14 (2026-12-06), owner-approved, recorded before 8A coding** (answers to the Phase 8 planning questions):
> 1. **D4 merge part Approved:** candidate time tolerance ±60 minutes and distance threshold 2 km, as config defaults (`movement.merge.time_tolerance_minutes`, `movement.merge.distance_km`; §9.3, §12.1).
> 2. **D10: "no key" for now.** The Maps part (8C) is **deferred, not dropped**; manual entry of running times stays. Phase 8 = 8A + 8B. The Maps scope stays in the Phase 8 section, marked deferred, and returns only after D10 is approved.
> 3. **Same user with an active join on two of the trips** (the target and a source, or two sources): the merge is **refused**, naming the user(s), so the manager cancels one booking first. No automatic combining (`active_join_key`, §7.10, §11.7).
> 4. **Paired source trip:** the merge clears its pairing as cancelling does (§13.7, `clearPairing`). The preview returns a clear warning first: the pair, and the vehicle- and driver-wait reservations that will be dropped. Its notification follows cancelling's (8B). A paired target keeps its pair; its reservation is re-validated.
> 5. **Old links to a merged source trip's public page** (screen 10): redirect to the target (following a chain of merges) for anyone allowed to see the target (`TripPolicy::viewPublic`); otherwise the 404 stays (Revision 11).
> 6. **Revert notice:** its own key, `movement.trip.merge_reverted` (§15.5; 8B).
> 7. **§12.2 planning-time consolidation is not built.** It is covered by the existing Phase 5 flow: create one trip (optionally from a leg), add the stops, and allocate several approved legs to it (`allocateRequestLeg`, §11.6). That gives the same trip with one request booking per leg, under the same locks and checks, with no new code. Removed from the Phase 8 scope (Revision 13 item 4 is superseded). The `trip.planned_from_requests` audit action is not written; each allocation audits `booking.allocated`.
> 8. **Lock order fix** (§5.2): `TripSchedulingService::lockTripContext` no longer locks a request leg after the trips. When the leg set or the pairing changed between the pre-read and the trip locks, the transaction rolls back and is retried (`MovementTransaction`); the merge service uses the same rule. Built in 8A.
> 9. **§12.3:** the "lock bookings of T and S1..Sn FOR UPDATE" step is dropped. Bookings rely on their trip's lock, as §5.2 and the code do.
> 10. **Stops added by a merge:** the manager enters the running minutes of every new section in the preview (no Maps; as in Phase 5). The merge refuses while one is missing.
> 11. **Comments citing old phase numbers** (Revision 13 item 6): updated where they would mislead a reader; the historical migration comment and the test name `…_until_phase_12` stay as they are.
>
> **Revision 15 (2026-12-07), owner-approved, recorded with the 8A follow-up** (answers to the 8A questions):
> 1. **Exact revert of the target's times.** `movement_trip_merges` gains `target_timing_before` JSON (§7.11): the target's departure before and after the merge, and, for each target stop whose preceding section the merge changed, its previous stop, running seconds and distance. A revert puts those sections back where the original neighbour is back, and restores the departure when nothing retimed the target since. Owner-approved change to the 8A create migration (`2026_12_06_000100`), made before any deployment or merge existed; still category 3.
> 2. **The target keeps its timing anchor.** A depart-at trip keeps its departure; an arrive-by trip keeps its arrival at the anchor stop, so its departure moves earlier; a "latest" trip gets the latest departure that meets every deadline, including the moved bookings. The preview shows the new times; deadlines and resources are re-checked under the locks as before.
> 3. **The anchor is stored** (the plan did not store it; the owner chose this on 2026-12-07): `movement_trips.timetable_anchor` (`depart_at` | `arrive_by` | `latest`, nullable: null = timed before the column, treated as depart-at) and `timetable_anchor_stop_id` (FK `movement_trip_stops`, null on delete), written by `setTimetable()` (§7.8, §9.4). New migration `2026_12_07_000100`, category 5: `down()` refuses while any trip has an anchor. Only the merge and its revert follow the anchor; the other stop edits keep today's rule (the departure stays).
>
> **Revision 16 (2026-12-08), owner-approved, recorded before 9A coding** (answers to the Phase 9 planning questions; plan only):
> 1. **D13 Approved as a runtime setting: driver self-service, off by default.**
>    - **Storage:** the existing application settings table (`settings`, `App\Models\Setting`), key `movement_driver_self_service`, value `'1'` (on) or `'0'` (off); a missing row means off. No schema change, no deploy needed to switch it.
>    - **Who changes it:** users with `movement.trips.execute` (the permission that already records execution on any trip; held by `movement_manager` and `super_admin`). Every change is audited (`settings.driver_self_service_changed`, old and new value).
>    - **One switch** covers the whole driver workspace: viewing own trips, acknowledging, and recording departures, arrivals and no-shows. It applies only to drivers linked to an active user account (§13.3) who hold `movement.driver.workspace`; a driver without an account never acts.
>    - **Off:** managers record all execution (times and no-shows); every driver action is refused; nothing in the UI points drivers to a workspace.
>    - **On:** a linked driver acts on the trips assigned to their own driver record only; managers can still record and correct anything.
>    - **Corrections:** managers (`movement.trips.execute`) can correct any recorded time or no-show, with a reason, audited, in both modes.
>    - `movement_driver` still holds only `movement.driver.workspace`; drivers never get `movement.trips.execute` (that would cover every trip). This closes the §14.2 note "adding `movement.trips.execute` for own trips needs D13".
> 2. **D21 Approved:** no-show seats stay counted for the whole span (§11.1, §13.6).
> 3. **D9 for Phase 9 Approved:** only when driver self-service is on and the driver has an account, the driver workspace shows, per stop, each booking's booker name and passenger count, so the driver can mark a no-show. No individual passenger names anywhere. Counts only everywhere else. The manager's execution panel shows booker names per stop in both modes.
> 4. **Breakdown reassignment (§13.6, vehicle reassigned once `in_progress`) is deferred.** In-progress trips stay non-editable (`EDITABLE_STATUSES`). Listed in the Deferred backlog.
> 5. **Schedule visibility:** in-progress trips appear for everyone who can see published trips (the schedule and the public trip page, `TripPolicy::viewPublic`); completed trips only for their bookers and for planners. Built in 9A.
> 6. **Running late:** the trip keeps its planned busy window (`blocked_from`/`blocked_until`); a trip still `in_progress` past its planned arrival shows as a conflict on the Overview. The Overview is UI, so this is built in 9B.
> 7. **Walk-ins Approved** as a manager-created booking (`source='manager'`) with the manager as the booker, a passenger count and a contact note (stored in `movement_bookings.notes`, required for a walk-in). The contact note is visible to managers only: never on public pages, driver views or notifications. On-behalf bookings name an active user as the booker; their note is optional and is equally manager-only.
> 8. **D17:** the Events "Request transport" link is deferred out of Phase 9 (Deferred backlog).
> 9. **Licence-expiry command dropped:** the Overview already flags expired and expiring licences (D8). The §15.5 row and the Phase 9 scope item are removed.
> 10. **Reports:** 9C builds five: trips by date and route; vehicle utilisation; seat utilisation and occupancy (the two §17.2 seat rows); driver workload; cancellations. The other §17.2 rows (requests by status, maintenance/unavailability, merged trips) are deferred (Deferred backlog).
> 11. **D15 Approved:** in-app notifications only.
> 12. **New section "Deferred backlog"** (after §22) lists every item deferred so far, each with its reason and the decision it waits on. None of them is part of Phase 10.
> 13. **9A implementation rules** (stated here so they are reviewable; no other decision is needed for 9A):
>     - **Order of recording:** the departure from the first stop starts the trip (`scheduled`/`published → in_progress`, `actual_departure_at`); the arrival at the last stop completes it (`in_progress → completed`, `actual_arrival_at`) and refreshes the fulfilment of the requests it serves (§8.5). Each new time must come after every time already recorded on the trip; intermediate stops may be skipped, but a skipped time cannot be recorded afterwards (only corrected by a manager once recorded). No time may be in the future.
>     - **Drivers record the current time;** managers may also enter an earlier time.
>     - **No-show:** a `confirmed` booking on an `in_progress` or `completed` trip, once its pickup stop's actual (else planned) departure has passed (§13.6). It keeps its seats (D21). For a request booking, §8.5 and §11.6 count `confirmed` only, so a no-show lowers that request's fulfilment and notifies the managers, as any drop does (§15.2).
>     - **Corrections** change a recorded time (keeping the recorded order) or turn a no-show back into `confirmed`. Undoing a start or a completion is not supported.
>     - **Acknowledgement:** the trip's own driver (self-service on), while the trip is `scheduled` or `published`. Assigning a different driver clears it.
>     - **Manager-created bookings** (`movement.bookings.manage`, `BookingPolicy::createForOthers`): on `draft`, `scheduled` or `published` trips with seats set, under the trip lock with the section seat check (§11.4); they ignore joining switches and the booking close time, are always `confirmed`, and move with merges like every booking. Managers can cancel them with a reason (`BookingService::cancel`).
>     - **Merge revert guard** (§12.4): refused once any stop of the target has a recorded time, in addition to the status check.
>
> **Revision 17 (2026-12-08), owner-approved, recorded after 9A and before 9B** (answers to the 9A questions):
> 1. **New permission `movement.settings.manage`** (§14.1) for Movement runtime settings; it guards the driver self-service switch instead of `movement.trips.execute` (supersedes that part of Revision 16 item 1). Seeded additively and idempotently by `MovementPermissionSeeder`; granted to `movement_manager`. `super_admin` also holds it, through the §14.2 rule that it gets every `movement.*` permission explicitly (plus `Gate::before`). No other role gets it.
> 2. **Deferred reports confirmed:** three (requests by status, maintenance/unavailability, merged trips); §23 is unchanged.
> 3. **A no-show on a request booking counts as served** (supersedes that part of Revision 16 item 13): *A* and *S* in §8.5 and the §11.6 leg aggregate count `confirmed` **and `no_show`** bookings. A no-show therefore never lowers fulfilment and sends no "fulfilment dropped" notice. Reports show no-shows separately (9C).
> 4. **Walk-ins after the start** (supersedes that part of Revision 16 item 13): manager-created bookings are also allowed on an `in_progress` trip, only from a stop the trip has not yet departed or passed (a stop is passed once a later stop has a recorded time), with the per-section seat check under the trip lock. Consequence, for the same case: a manager may cancel such a booking, with a reason, while the trip is in progress and its pickup stop has not been departed or passed; after that, a no-show is the tool.
> 5. **Revision 16 item 13 choices approved** (drivers record the current time; skipped times are not back-filled; no undo of a start or completion; a driver change clears the acknowledgement; managers cancel manager bookings with a reason). Because a start and a completion cannot be undone, **the UI asks for confirmation before starting or completing a trip** (9B).
>
> **Revision 18 (2026-12-08), recorded at the close of Phase 9.** Item 1 is **proposed and awaits owner approval**; nothing depends on it. Items 2–3 record how 9C reads §17.1–17.2 where the plan is silent, for owner review. Item 4 follows the owner's Phase 9 prompt ("nothing outside Movement except the settings table, `AdminReportsService` and the reports hub").
> 1. **Report filter "branch/context metadata" (§17.2): not built; new open decision D24.** Trips carry no branch (R5); `branch_id` and `context_*` exist only on requests and bookings, so the filter has no single meaning for trip-level reports. Proposed edit to §17.2, pending approval: either (a) for trip reports, "trips with at least one counting booking of that branch/context", and for cancellations, the request and booking rows of that branch/context; or (b) remove the filter from §17.2. Until D24 is answered, the reports filter by date range, vehicle type, vehicle and driver.
> 2. **Report definitions used by 9C** (`MovementReportService`; each report page states its own):
>    - *trips by date and route:* by local date of planned departure; drafts and merged trips excluded; columns by status ("upcoming" = scheduled or published);
>    - *vehicle utilisation, seats, driver workload:* `in_progress` and `completed` trips only, as §17.2 says for vehicle utilisation; blocks and unavailability windows are clipped to the range, and overlapping windows merged;
>    - *seats:* `running_k` from the planned stop times; load counts confirmed and no-show bookings (D21); no-shows shown separately (passengers, and the utilisation without them, Revision 17 item 3); the busiest section is the first with the highest load;
>    - *driver workload:* driving hours from the recorded departure and arrival, else the planned time for the missing end; "trips per day" is per day with at least one trip;
>    - *cancellations:* by `cancelled_at`; reason as entered ("no reason" when empty); role = the cancelling user's role names ("unknown" when the user is gone or it was the system). Requests have no vehicle or driver, so they are left out while a vehicle type, vehicle or driver filter is set;
>    - *D7:* viewers without `movement.vehicles.manage` see vehicles as "type #n"; viewers who cannot view drivers see "Driver #n"; for them the vehicle and driver filters are not offered (and refused). Reports never read booking notes, so the walk-in contact note never appears.
> 3. **No "remaining notifications" were left for 9C:** the only Phase 9 notices are trip started and trip completed (9B, §15.3).
> 4. **Sidebar link (§17.1 row "Reports hub … and sidebar"):** the link is a "Reports" item in the Movement navigation group (`movement-navigation.blade.php`), gated by `movement.reports.view`, not an item in `layouts/app.blade.php`. The reports-hub card shows only to holders of `movement.reports.view`.
>
> **Revision 20 (2026-12-08), owner-approved, recorded before the end-user guide** (documentation outside the phases; no application code changes):
> 1. **Exception to "no demo or fake seed data" (§18, CLAUDE.md hard rules), for the user guide only.** `database/seeders/MovementDemoSeeder.php` creates fictitious Arabic demo data (demo users per role, fleet, locations, requests, trips, bookings, notifications) so the guide's screenshots can be produced. It refuses unless `APP_ENV` is `local` or `testing`; it is never called by `DatabaseSeeder`, `rightDatabaseSeeder` or any other seeder, and it is never part of the deployment runbook (whose smoke tests confirm it is not run in production). A test proves the refusal under `APP_ENV=production`.
> 2. **End-user guide** in Arabic under `docs/user-guide/` (61 use cases, UC-01 to UC-61), with screenshots regenerated by `docs/user-guide/tools/` in disposable containers: the app clock frozen with `libfaketime` and the browser clock with Playwright's `page.clock`, at Tuesday 2026-12-15 09:00 Asia/Amman. CDN assets are cached into the screenshot image at build time and served by Playwright at run time, so the app, the database and the browser stay on an internal network.
> 3. **Housekeeping:** the module README's views and sidebar paths corrected; the plan's commit hashes updated after the 2026-12-08 rebase onto `origin/movement-module` (Revision 16 to Phase 10).

> **Revision 19 (2026-12-08), owner-approved, recorded after Phase 9 and before Phase 10** (answers to the Phase 9 report; plan only). Context from the owner: nothing from the Movement module or the legacy transport features has been used in production; there are no legacy notifications, no users relying on the legacy roles and no legacy data to keep.
> 1. **D24: the §17.2 branch/context report filter is dropped for now** and moved to the Deferred backlog (§23) with its two options. §17.2's filter list no longer includes it.
> 2. **Revision 18 item 2 (the 9C report definitions) approved as listed.**
> 3. **Revision 18 item 4 approved:** the Reports link stays in the Movement navigation group.
> 4. **Phase 9 flags approved:** `super_admin` holds `movement.settings.manage`; managers may cancel a manager booking on a running trip before its pickup stop (Revision 17 item 4); executive managers see anonymised vehicles and drivers (D7, Revision 18 item 2).
> 5. **D23 resolved: remove every legacy redirect now, in Phase 10.** No notice links to a legacy URL in production. This supersedes the §17.1 "redirect `/dashboard/reports/transport`" part (built in 9C): the old URL returns 404 after Phase 10, like every other legacy URL. Redirects between current Movement routes stay.
> 6. **Phase 10 scope (owner prompt):**
>    - remove every legacy redirect and temporary route name added in Phases 1–9 (the 4B request redirects `role.transport.requests.*`, the 5B `/dashboard/transport*` catch-alls, `role.reports.transport.index`, the Revision 4 fleet-overview redirect `movement.fleet.overview` and the Phase 7 minimal-list redirect `movement.published.index`); old URLs return 404;
>    - retire `transport_officer`, `movement_editor` and `movement_viewer` **directly**, in one release, through an idempotent seeder step in the project's role style, refusing if any user still holds one. This supersedes §14.2 retirement-procedure step 1 ("do not delete role rows in the same release"): with no production usage there is nothing to reassign, and the deployment pre-flight proves zero holders. The roles' role–permission links go with them; their only permission, `agenda.view`, is shared and stays;
>    - remove every code reference to the three roles (seeders, role guide, directory, lang, Events role lists and `config/execution_needs.php`, where the transport decision role becomes `movement_manager` only, as §17.1 foresaw) and `MovementLegacyRoleHolders`; transition tests become "gone" tests;
>    - a module README and one deployment runbook (`docs/movement-deployment-runbook.md`) for everything from 4A to Phase 10, with a read-only pre-flight;
>    - the plan's Phase 10 items stay: `docs/database-design.md` §7, the audit and proposal docs marked historical, and stale phase-number references fixed.

> **Revision 21 (2026-12-12), owner-approved, recorded before merging `movement-module` into the release branch** (release v3; plan and tooling only, no application code changes). Context: the module is merged into `codex/add-ramadan-iftar-planning-details` together with the Events and Evaluation work, and later work on those modules happens on other branches.
> 1. **The branch guard is narrowed to Movement files only.** `.claude/hooks/movement-branch-guard.sh` no longer guards migrations by date (the `2026_09_10_000100` cutoff is removed: other modules' migrations after that date are not Movement work) and no longer guards the shared seeders `RolesSeeder.php` and `rightDatabaseSeeder.php` (they seed every module's roles). Still guarded off this branch: `app/Modules/Movement/*`, `routes/movement.php`, this plan, `CLAUDE.md`, `.claude/*`, `database/seeders/Movement*`, `app/Console/Commands/Movement*`, `config/movement.php`, `tests/*/Movement*`, the legacy-drop test, any `database/*movement*` file, and the three `*_drop_legacy_*` migrations (together, every Movement migration).
> 2. **Movement-owned lines in the shared seeders stay under this plan.** A change to the Movement roles or permissions in `RolesSeeder` or `rightDatabaseSeeder` still needs a revision here, even though the hook no longer blocks the file.
> 3. **The merge itself** changes no Movement file. Conflicts in shared files (`routes/web.php`, `layouts/app.blade.php`, `AdminReportsService`, `config/execution_needs.php`, `DatabaseSeeder`, lang files, README) are resolved by keeping both sides; the Phase 10 removal of the legacy transport roles stays in force on the merged branch.
>
> **Revision 22 (2026-12-13), owner-approved (2026-12-13), recorded before any code** (release v5, item 3.4 of `docs/release-v3/implementation-plan.md`). Context: owner decision Q2 (2026-12-12): *"Movement evaluation = performance indicators derived from its existing data, with no new manual input."* This is the owner request that §17.1 ("KPI system") and §23 ("`movement` KPI module") wait on. Owner answers (2026-12-13): item 1 approved as written; item 2 **(b)**; item 3 **(a)**.
> 1. **New Phase 11: derived performance indicators** (§19). **DB:** none. **New permission:** none (reuses `movement.reports.view`, D12). **New config key:** `movement.kpi.on_time_tolerance_minutes`, default 10. In scope:
>    - `Services/MovementKpiService.php`, read-only: `summary(array $filters): array` with the 9C filters (local date range ≤ 366 days, vehicle type). It reuses the `MovementReportService` calculations (shared private logic moves to one place; no second definition of any figure). All times are UTC through `MovementTime`, bucketed by `Asia/Amman` day.
>    - The indicators. Each is `null` (shown as "—") when its denominator is zero, and never invented:
>
>      | # | Indicator | Definition (existing columns only) |
>      |---|---|---|
>      | K1 | On-time departure | `in_progress`/`completed` trips with `actual_departure_at` ≤ `planned_departure_at` + tolerance ÷ those trips with an `actual_departure_at` |
>      | K2 | On-time arrival | `completed` trips with `actual_arrival_at` ≤ `planned_arrival_at` + tolerance ÷ `completed` trips with an `actual_arrival_at` |
>      | K3 | No-show rate | no-show passengers ÷ (confirmed + no-show) passengers on `in_progress`/`completed` trips (the 9C seats definition, D21) |
>      | K4 | Seat utilisation | the 9C seats-report total, with and without no-shows (Revision 17 item 3) |
>      | K5 | Vehicle utilisation | the 9C vehicle-utilisation total |
>      | K6 | Driver workload | the 9C driver totals: driving hours per driver with at least one trip, and trips per driver-day |
>      | K7 | Request decision time | average and median hours `submitted_at` → `decided_at` of requests decided in the range |
>      | K8 | Request outcomes | approved, rejected and cancelled requests ÷ requests submitted in the range; fulfilment = approved requests whose `fulfilment_status` is `completed` ÷ approved requests whose last leg is in the range |
>      | K9 | Cancellations | cancelled trips ÷ non-draft trips planned in the range; cancelled bookings ÷ bookings on those trips |
>      | K10 | Merges | merges in the range (`merged_at`), of which reverted (`reverted_at`); trips saved = merges not reverted |
>
>    - An indicators page in the Movement reports (`movement.reports.kpi`, `movement.reports.view`), with CSV like the other reports. No vehicle or driver names (aggregates only, so D7 holds).
>    - **Integration point for the Evaluation module.** Movement exposes `MovementKpiService::summary()` only, and imports no Evaluation code. The "Movement" tab of the Evaluation dashboard is built on the release branch after the merge, outside this plan, and shows the tab only to holders of `movement.reports.view`.
>    - Tests: `MovementKpiTest` checks each indicator against raw seeded rows, the empty range (no division by zero), the filters, the permission and the CSV. The tests run in disposable containers, as for Phases 0–10.
> 2. **Branch filter (D24 reopened). Answer: (b), Approved.** The release plan wants the Evaluation dashboard filtered by branch, but trips have no branch (R5). The options, for the owner:
>    - **(a)** Requests (K7, K8) and bookings (K3, K9 bookings) by their own `branch_id`. Trip indicators (K1, K2, K4–K6, K9 trips, K10) count the trips with at least one counting booking of that branch. This is option (a) of D24.
>    - **(b)** No branch filter. The Movement figures are organisation-wide only, and the Evaluation tab says so.
>
>    Recommendation (not an approval): **(b)** for this release. It keeps R5 untouched, and option (a) can be added later without changing any definition.
> 3. **The three deferred §17.2 reports** (requests by status; maintenance/unavailability; merged trips) are in the release plan's §3.4. **Answer: (a), Approved: they are built in Phase 11.** The options are: **(a)** include them in Phase 11 as report pages with CSV, with the same filters and permission; or **(b)** keep them in §23. K7, K8 and K10 already cover their headline totals.
> 4. **Applied with this revision:** §17.1 "KPI system" becomes "Phase 11"; §23 drops the "`movement` KPI module" row (and the three report rows if item 3 is (a)); §19 gains Phase 11 with the scope above; §22 records the D24 answer. The "3 months of real data" caveat in §17.1 stays true: until the module is deployed, the indicators show "—".

## Labels

| Label | Meaning |
|---|---|
| **CONFIRMED** | Explicitly approved by the business (the requirements brief) |
| **VERIFIED** | Confirmed in source code (file:line given) |
| **PROPOSED** | Architectural recommendation from this plan |
| **DECISION REQUIRED** | Needs business approval before the related phase starts |
| **UNVERIFIABLE** | Cannot be established from the repository alone |

---

## 1. Executive summary

The organisation needs one organisation-wide transport service with these capabilities:

- The **Movement Department Manager** (`movement_manager`) registers the fleet and the drivers.
- Branch Relations Officers and Branch Managers request trips.
- The manager approves requests and plans real routes with ordered stops.
- Any staff member can see the published schedule and **reserve seats on a shared trip**. Capacity is enforced **per route section**, not per trip.
- The manager can **merge** compatible trips onto one vehicle.

**Decision:**

- Build `App\Modules\Movement` as a new module with its own normalised schema, prefixed `movement_*`.
- **Retire all three existing transport sub-systems:**
  - **A** — the old `trips`, `trip_segments`, `trip_rounds`. It was never used and is removed outright.
  - **B** — transport requests.
  - **C** — driver daily movements.
- Nothing from B or C fits the shared-trip and section-capacity model well enough to keep its tables. From the existing code the module keeps only:
  - the requirement intent;
  - the dynamic-row form pattern;
  - the shared infrastructure: Spatie permissions, `NotificationService`, `AuditLog`, `GoogleMaps` helper, layout and asset pipeline.

**Core design in one line:**

> A **Request** expresses demand → the manager plans a **Trip** (one vehicle, one driver, ordered **Stops**) → demand is served by **Bookings** that occupy a contiguous range of route **Sections** (pickup stop → drop-off stop) → capacity holds when, for every Section, the passengers on it ≤ trip seat capacity.

**Delivery:** 11 phases, 0–10 (§19), ordered by dependency. Revision 13 merged the old Phases 8–12 into Phases 8–10.

- Availability, conflict prevention and the essential section-capacity check move **into** the assignment and allocation phase (5). The suggested order put them after, but trips cannot be assigned, and request legs cannot be allocated, safely without them.
- Google Maps Platform APIs are an **optional** part of a later phase (Phase 8). Phase 5 works with keyless Google Maps URLs and the existing embed helper.

---

## 2. Confirmed business requirements

| # | Requirement | Label |
|---|---|---|
| R1 | Movement is a new operational system. No prior system was adopted | CONFIRMED |
| R2 | Legacy A (`trips`, `trip_segments`, `trip_rounds`) is fully removed: no archive, no data migration, no backward compatibility | CONFIRMED |
| R3 | B and C are not authoritative. Reuse only what genuinely fits | CONFIRMED |
| R4 | Standalone module `App\Modules\Movement` owning models, controllers, requests, services, routes, permissions, views, assets, translations, reports and lifecycle. **Approved exception (Revision 3a):** artisan commands live in `app/Console/Commands/Movement*.php`, because Laravel 8 auto-loads commands only from there | CONFIRMED |
| R5 | **No branch isolation.** Vehicles, drivers, requests and schedule are organisation-wide. Branch, event and department are metadata only | CONFIRMED |
| R6 | The Movement Department Manager manages vehicles and drivers, reviews and approves requests, plans routes, assigns resources, publishes and merges trips | CONFIRMED |
| R7 | New trip requests: Branch Relations Officers and Branch Managers, configurable later for more roles or specific users | CONFIRMED |
| R8 | All authenticated users: view the published schedule, fleet availability, vehicle types and capacities, the available-driver count; request to join a published trip | CONFIRMED |
| R9 | Round trips with their own return details | CONFIRMED |
| R10 | Route planning with ordered stops, planned times, duration and distance, and Google Maps support | CONFIRMED |
| R11 | Shared trips with **per-section capacity**, pickup before drop-off, safe under concurrency | CONFIRMED |
| R12 | Manager-controlled trip merging with audit, notifications and reversal; never automatic | CONFIRMED |
| R13 | Drivers can be linked to system users through a controlled process; no automatic account creation | CONFIRMED |
| R14 | Jordan local time, trips crossing midnight, full datetimes | CONFIRMED |
| R15 | The Movement Manager is the primary approver. Any additional stage is optional | CONFIRMED |

---

## 3. Existing system findings (re-verified for this plan)

| Finding | Evidence | Label |
|---|---|---|
| Three unlinked transport sub-systems (A, B, C) plus shared `vehicles` and `drivers` | Audit §0, §2 | VERIFIED |
| `vehicles.branch_id` is NOT NULL with cascade, so vehicles are branch-owned, which contradicts R5 | `2024_02_01_012000_create_vehicles_table.php:16` | VERIFIED |
| `drivers` has no `user_id`, licence, type or capacity fields | `2024_02_01_012100…:11-18` | VERIFIED |
| Laravel 8 without `doctrine/dbal`, so `->change()` column modifications are unavailable | `composer.json:11` (`laravel/framework ^8.75`), no `doctrine/dbal` | VERIFIED |
| Default DB connection is `mysql`; the test sqlite lines are commented out | `config/database.php:18`, `phpunit.xml:24-25` | VERIFIED |
| `config/app.php` timezone is **hard-coded `UTC`**. No Jordan conversion layer exists; notifications render in `config('app.timezone')` | `config/app.php:71`, `layouts/app/partials/notifications-menu.blade.php:86` | VERIFIED |
| Role keys: `movement_manager` (مدير الحركة), `relations_officer` (مسؤول العلاقات بالفرع), `supervisor` (**رئيس فرع**, the Branch Manager). There is **no `branch_manager` key** | `RolesSeeder.php:74-98`, `config/site_role_guide.php:8-9` | VERIFIED |
| Legacy roles `transport_officer`, `movement_editor`, `movement_viewer` exist; the movement roles hold only `agenda.view` | `RolesSeeder.php:90,94-95,257,264-266` | VERIFIED |
| Per-user permission grants **and per-user denials** are already supported | `User.php:46-55` (`deniedPermissions`, overridden `hasPermissionTo`), `UsersController.php:162-166` | VERIFIED |
| `Gate::before` grants super_admin everything; Spatie `role:` middleware likely bypasses it | `AuthServiceProvider.php:22-28`; Audit §5.2 | VERIFIED / INFERRED |
| Module-owned permission seeder precedent: additive `updateOrCreate` + `givePermissionTo`, explicit super_admin grant | `database/seeders/BazaarRolePermissionSeeder.php` | VERIFIED |
| Module convention: controllers in `app/Modules/Events/Http/Controllers/<Area>`, requests in `Http/Requests/<Area>`, models with `STATUS_*` constants, views in `resources/views/pages/events/<area>`, routes grouped in `routes/web.php` | `routes/web.php:19-23,259`, `Bazaar.php:11-20` | VERIFIED |
| Module translation files exist per area (`ramadan_iftars.php` in ar+en; `bazaars.php` in ar only) | `resources/lang/{ar,en}/` | VERIFIED |
| In-app notification API: `NotificationService::notifyUsers(Collection $users, string $type, string $title, ?string $message, ?string $actionUrl, array $meta)` | `app/Services/NotificationService.php:22` | VERIFIED |
| Audit log: `AuditLog(user_id, action, module, entity_type, entity_id, old_values, new_values)` with index `(entity_type, entity_id)`. The `TrackUserOperations` middleware also writes to it | `AuditLog.php:12-25`, `2024_02_01_012600…:22`, `Kernel.php:41,48` | VERIFIED |
| Row-locking precedent: `lockForUpdate()` inside transactions | `ActivityEvaluationService.php:34`, `RamadanGuidanceAdminController.php:16` | VERIFIED |
| Calendars elsewhere are **server-rendered Blade grids**; date inputs use `flatpickr`; no JS calendar library is installed | `MonthlyActivityCalendarController`, `pages/events/ramadan/calendar.blade.php`, `public/assets/js/agenda-events-index.js:393` | VERIFIED |
| Google Maps support is **keyless**: Maps URLs (`/maps/dir/?api=1&destination=`), legacy `maps.google.com/maps?q=…&output=embed`, coordinate extraction from pasted Maps links. No API key is configured anywhere | `app/Support/GoogleMaps.php:7-80`; no `GOOGLE*` keys in `config/` | VERIFIED |
| Asset pipeline minifies every `public/assets/**/*.js\|css` to `.min.*`; pages load them via `AssetVersion::url()` | `webpack.mix.js:35-46`, `pages/transport/movements/form.blade.php:97` | VERIFIED |
| Events "transport" execution need stores `vehicles_count`, `vehicle_type (bus\|car)`, `passengers_count`, `trip_direction (go_only\|round_trip\|return_only)`, `start_from`, `start_to` as JSON. Decision roles `transport_officer`, `movement_manager` | `MonthlyActivityPlanningController.php:321-327,2271-2279`, `config/execution_needs.php:21` | VERIFIED |
| `resources/lang/{ar,en}/green-wheelz-movements.php` describe a different domain (supply/collection movements) and are referenced nowhere in code | grep: no references | VERIFIED — **out of scope, do not touch** |
| Production row counts, and who holds `transport_officer` / `movement_editor` / `movement_viewer` in production | — | UNVERIFIABLE |
| Local toolchain: the default `php` CLI is 7.4, but the codebase needs PHP 8 (`match` in `config/site_role_guide.php:175`), so use `php8.2`. `vendor/spatie` is absent locally, and `pdo_sqlite` is not installed | `php -v`, `php8.2 artisan --version` → 8.83.29 | VERIFIED (local only) |
| Test convention: 52 feature tests use `RefreshDatabase` on the **default connection** (`phpunit.xml` keeps the sqlite override commented out). Running them locally would wipe the configured MySQL database. DB-free tests (route contracts, pure unit tests) are safe to run | `phpunit.xml:24-25`, `tests/Feature/*` | VERIFIED |

---

## 4. Reuse, replace, remove

| Item | Verdict | Reason |
|---|---|---|
| **A**: `trips`, `trip_segments`, `trip_rounds` + `Trip`, `TripSegment`, `TripRound` models, 3 controllers, 14 routes, 3 views, lang, sidebar, reports | **Remove** (CONFIRMED) | Never used (R2) |
| **B**: `transport_requests`, `transport_request_trips`, `transport_request_actions`, `transport_request_feedback` + models, controller, view | **Replace, then remove** (PROPOSED) | One leg per request, no stops, no section capacity, unguarded statuses, vehicle never assigned (Audit §4.2). The new `movement_requests` + `movement_request_legs` cover the intent. Feedback is deferred to an optional phase |
| **C**: `movement_days`, `movement_trips` + models, controller, views, JS | **Replace, then remove** (PROPOSED) | The driver-per-day header can't express shared trips, stops or bookings. It also deletes and recreates its rows on every edit (Audit T-14). Driver schedules become a *view* over assigned trips |
| `vehicles`, `drivers` tables | **Replace with `movement_vehicles`, `movement_drivers`, then remove** (PROPOSED) | `branch_id` is NOT NULL with cascade and contradicts R5. Laravel 8 without dbal cannot alter it cleanly. Many columns are missing. A **one-time, verified import** of any real rows is offered (§18.4) |
| Roles `movement_manager`, `relations_officer`, `supervisor` | **Reuse** | Verified keys that match the business titles |
| Role `transport_officer` | **Retire** after reassigning holders (DECISION REQUIRED D3) | Its responsibility is now `movement_manager`'s |
| Roles `movement_editor`, `movement_viewer` | **Retire** (DECISION REQUIRED D3) | Viewing is now open to every authenticated user (R8). An editor has no defined responsibility unless the business wants a deputy dispatcher |
| `App\Support\GoogleMaps` | **Reuse**: coordinate parsing from pasted links, Maps URLs | Keyless, already proven in Monthly activities |
| Dynamic-row form pattern (`<template>` + JSON hydration, `pages/transport/movements/form.blade.php:45-97`) | **Reuse the pattern** for route stops | Works and fits the project's UI |
| `NotificationService`, `InAppNotification` | **Reuse** | Shared infrastructure |
| `AuditLog` | **Reuse** for field-level changes and lifecycle transitions (`module = 'movement'`) | Indexed by entity; avoids a parallel history table |
| `DynamicWorkflowService` | **Do not use** (PROPOSED) | Single-approver flow (R15). A model-level transition table is simpler. Revisit only if D2 adds a second stage |
| `ConflictDetectionService` | **Do not reuse** | Hard-wired to Agenda/Monthly (`ConflictDetectionService.php:5-6`) |
| `branch.isolation` middleware | **Never apply** | R5 |

---

## 5. Proposed module architecture

### 5.1 Glossary (aligned with standard transit terminology)

```
Route ──────────────────────────────────────────────────────────────►
Stop 1 (Amman) ── Section 1 ── Stop 2 (Salt) ── Section 2 ── Stop 3 (Jerash) ── Section 3 ── Stop 4 (Irbid)
                  └──────── Ride span of a booking Amman→Jerash = Sections 1..2 ────────┘
```

| Term | Meaning | Stored as |
|---|---|---|
| **Route** | The ordered list of stops of one trip | `movement_trip_stops` rows of a trip |
| **Stop** | A place where the vehicle arrives, dwells and departs | `movement_trip_stops` |
| **Section** | The stretch between two consecutive stops. It is the atomic capacity unit, i.e. the brief's "route segment" | Derived: section *k* = stop *k* → stop *k+1* |
| **Ride span** | A booking's pickup → drop-off, covering one or more consecutive sections | `movement_bookings.pickup_stop_id`, `dropoff_stop_id` |

Timing terms:

| Term | Formula |
|---|---|
| Dwell time | `planned_departure_at − planned_arrival_at` at one stop |
| Running time | Next stop's arrival − this stop's departure |
| Travel time (per section) | Dwell + running |

Running time = **free-flow running time** (the map estimate) + **excess running time** (a traffic/operational buffer, §9.4).

### 5.2 Folder structure (PROPOSED — follows the Events/Bazaar convention)

```
app/Modules/Movement/
├── Http/
│   ├── Controllers/
│   │   ├── MovementDashboardController.php        # overview + public availability
│   │   ├── ScheduleController.php                 # public schedule: list/day/week/month
│   │   ├── PublicTripController.php               # public trip details + seat matrix
│   │   ├── AvailabilityController.php             # JSON: counts for a time window
│   │   ├── Fleet/VehicleTypeController.php
│   │   ├── Fleet/VehicleController.php
│   │   ├── Fleet/DriverController.php             # incl. link/unlink user
│   │   ├── Fleet/UnavailabilityController.php     # maintenance / leave windows
│   │   ├── Fleet/LocationController.php           # saved places
│   │   ├── Requests/MovementRequestController.php      # requester CRUD (draft/returned), submit, cancel
│   │   ├── Requests/MovementRequestReviewController.php # manager queue + approve/reject/return
│   │   ├── Trips/TripPlanningController.php        # draft trip, stops, times, assignment
│   │   ├── Trips/TripPublicationController.php     # schedule/publish/unpublish/cancel
│   │   ├── Trips/TripMergeController.php           # candidates, preview, merge, revert
│   │   ├── Trips/TripExecutionController.php       # start/stop/complete (manager or driver)
│   │   ├── Bookings/BookingController.php          # join trip, my bookings, cancel own
│   │   ├── Bookings/BookingDecisionController.php  # manager confirm/reject/cancel
│   │   ├── DriverWorkspaceController.php           # optional phase
│   │   └── MovementReportController.php
│   └── Requests/                                   # one Form Request per write action
├── Models/
│   ├── VehicleType.php, Vehicle.php, Driver.php, Unavailability.php, Location.php
│   ├── MovementRequest.php, MovementRequestLeg.php
│   ├── Trip.php, TripStop.php, Booking.php, TripMerge.php
├── Policies/                                       # MovementRequestPolicy, TripPolicy, BookingPolicy, DriverPolicy
├── Services/
│   ├── SeatCapacityService.php        # pure section-load maths (no DB writes)
│   ├── MovementAvailabilityService.php# vehicle/driver free-in-window queries
│   ├── TripSchedulingService.php      # timing, assignment, publish (transactions + locks)
│   ├── BookingService.php             # join/confirm/cancel under trip lock
│   ├── MovementRequestWorkflow.php    # request transition table + side effects
│   ├── TripMergeService.php           # candidates, merge, revert
│   └── MovementNotifier.php           # recipient resolution → NotificationService
├── Support/
│   ├── MovementTime.php               # Asia/Amman ⇄ UTC conversion helpers
│   └── MovementPermission.php         # permission-name constants
└── README.md
config/movement.php                    # timezone, buffers, booking mode, maps flags
routes/movement.php                    # required from routes/web.php inside the auth group
resources/views/pages/movement/**      # same convention as pages/events/bazaars
resources/lang/{ar,en}/movement.php
public/assets/js/pages/movement-*.js, public/assets/css/pages/movement-*.css
database/migrations/2026_xx_xx_*_movement_*.php
database/seeders/MovementPermissionSeeder.php, MovementReferenceDataSeeder.php
# No demo/fake data seeder. Tests build their own data inline or through factories.
```

**Phase 1 creates only:**
- `config/movement.php` (timezone and the legacy-drop guard flag);
- `app/Modules/Movement/Support/MovementTime.php`;
- the legacy-A drop migration;
- tests.

Every other file above is created by the phase that first needs it (Revision 3):
- `MovementPermission` constants and `MovementPermissionSeeder`: Phase 2;
- routes file, sidebar partial and lang file: Phase 3;
- models, each with its Policy: Phases 3–6;
- services: Phases 4–8.

No empty placeholders are committed.

Design notes (PROPOSED):

- **Thin controllers.** Each action follows the same steps: authorize through the Policy, validate through the Form Request, call one service method, redirect.
- **Global lock order** (every service that writes Movement data takes row locks in this order, ascending id within each group):
  1. `movement_request_legs`
  2. `movement_trips`
  3. `movement_vehicles`
  4. `movement_drivers`

  Bookings and stops are always written while holding their trip's lock, so they need no separate lock ordering. A consistent order prevents lock cycles and therefore deadlocks. Any deadlock that still occurs (InnoDB error 1213) is retried once by `DB::transaction($callback, 2)`.
- **About seven focused services, no repositories, DTOs or interfaces.** `SeatCapacityService` is pure and unit-testable. Every write that must be race-safe lives in `TripSchedulingService`, `BookingService` or `TripMergeService`.
- **Policies** are registered in `AuthServiceProvider::$policies`, which already has that mechanism (`AuthServiceProvider.php:13-16`).
- **Routes:** a separate `routes/movement.php` gives the module ownership of its routes with one `require` line in `web.php`. Today every route lives in `web.php`, so either is acceptable. DECISION REQUIRED (minor, technical): D14.
- **No service provider is needed.** The `App\\` PSR-4 root already autoloads `app/Modules` (`composer.json:25-26`).

---

## 6. Database ER diagram (PROPOSED)

```mermaid
erDiagram
    users ||--o| movement_drivers : "user_id (nullable, unique)"
    movement_vehicle_types ||--o{ movement_vehicles : "vehicle_type_id"
    movement_vehicles ||--o{ movement_unavailabilities : "vehicle_id (nullable)"
    movement_drivers ||--o{ movement_unavailabilities : "driver_id (nullable)"

    users ||--o{ movement_requests : "requester_id"
    branches |o--o{ movement_requests : "branch_id (metadata)"
    movement_requests ||--|{ movement_request_legs : "outbound / return"
    movement_locations |o--o{ movement_request_legs : "origin/destination_location_id"

    movement_vehicles |o--o{ movement_trips : "vehicle_id"
    movement_drivers |o--o{ movement_trips : "driver_id"
    movement_trips |o--o| movement_trips : "paired_trip_id (round trip)"
    movement_trips |o--o{ movement_trips : "merged_into_trip_id"
    movement_trips ||--|{ movement_trip_stops : "ordered by sequence"
    movement_locations |o--o{ movement_trip_stops : "location_id (snapshot kept)"

    movement_trips ||--o{ movement_bookings : "trip_id"
    movement_trip_stops ||--o{ movement_bookings : "pickup_stop_id"
    movement_trip_stops ||--o{ movement_bookings : "dropoff_stop_id"
    movement_request_legs |o--o{ movement_bookings : "request_leg_id (null = join booking)"
    users ||--o{ movement_bookings : "booked_by_user_id"

    movement_trips ||--o{ movement_trip_merges : "target_trip_id"
    movement_trips ||--o{ movement_trip_merges : "source_trip_id"
```

Eleven new tables.

- **There is no occupancy table.** Section load is derived from bookings under a trip lock (§11). A trip has few stops and at most `capacity` booked passengers, so the computation is trivial.
- **There is no separate assignment table.** Vehicle and driver are columns on the trip; every change is recorded in `audit_logs`.

---

## 7. Proposed tables and relationships (PROPOSED)

Conventions:

- `id` bigint PK and `timestamps()` on every table.
- **All datetimes are stored in UTC** in `DATETIME` columns (§9.5).
- Status values are strings backed by model constants (Bazaar precedent).
- FKs to `users` and `branches` are **`restrictOnDelete`** for ownership columns and **`nullOnDelete`** for actor columns. This is the module's own deletion policy (D19, recommendation). It does not depend on, and is not blocked by, the separate application-wide question of soft-deleting users and branches (D11). Neither table soft-deletes today (Audit T-01/T-02).

### 7.1 `movement_vehicle_types` — reference data, manager-maintained

| Column | Notes |
|---|---|
| `code` string unique | `bus`, `minibus`, `van`, `car`, … |
| `name_ar`, `name_en` | |
| `size_class` string | `small` / `medium` / `large` (constants; D6) |
| `default_capacity` unsigned smallint nullable | pre-fills the vehicle form |
| `is_active` bool, `sort_order` int, `softDeletes` | |

Configurable rather than hard-coded, because the fleet mix will change and Events already uses `bus|car`.

### 7.2 `movement_vehicles`

| Column | Notes |
|---|---|
| `fleet_number` string unique | internal identifier. **Manager views only.** It is not shown to ordinary users unless D7 approves |
| `plate_number` string unique nullable | manager views only (D7) |
| `vehicle_type_id` FK restrict, **nullable** | required by the forms; NULL only for imported rows still `pending_verification` (Revision 4) |
| `manufacturer`, `model` string nullable; `model_year` smallint nullable | |
| `passenger_capacity` unsigned smallint, **nullable** | seats **excluding** the driver; ≥ 1 when set; required by the forms; NULL only for imported rows still `pending_verification` (Revision 4) |
| `operational_status` string | see §13.1 |
| `status_reason` string nullable; `status_changed_at` datetime; `status_changed_by` FK users null | |
| `home_location_id` FK `movement_locations` nullable, nullOnDelete | D6 |
| `legacy_source_id` unsigned bigint nullable unique | legacy `vehicles.id`, import idempotency (Revision 4) |
| `notes` text nullable; `softDeletes` | |

- Index: `operational_status`.
- **No `branch_id`** (R5). The optional `home_location_id` records where the vehicle is parked (D6 Approved).
- `fleet_number` and `plate_number` stay unique including soft-deleted rows; a deleted vehicle is restored, never re-created (Revision 4).

### 7.3 `movement_drivers`

| Column | Notes |
|---|---|
| `user_id` FK users **nullable unique**, nullOnDelete | the driver account link (§13.3) |
| `name`, `phone` | the name is kept even when linked (a snapshot for history) |
| `licence_number` nullable unique; `licence_category` nullable; `licence_expires_on` date nullable | D8 |
| `employment_status` string | `active`, `inactive`, `pending_verification`. Only `active` drivers are assignable; imported drivers start as `pending_verification` (§18.4) |
| `legacy_source_id` unsigned bigint nullable unique | legacy `drivers.id`, import idempotency (Revision 4) |
| `notes` text; `softDeletes` | |

`user_id` and `licence_number` stay unique including soft-deleted rows (Revision 4).

A driver leaves `pending_verification` only through the edit form, which requires `name`. The licence fields stay optional (D8), and `pending_verification` is never selectable on create or after leaving it (Revision 5a).

### 7.4 `movement_unavailabilities` — maintenance, leave and blocks

| Column | Notes |
|---|---|
| `vehicle_id` FK nullable restrict; `driver_id` FK nullable restrict | exactly one is set (Form Request rule + model guard; no CHECK constraint, Revision 4) |
| `type` string | `maintenance`, `leave`, `inspection`, `other` |
| `starts_at`, `ends_at` datetime UTC | `ends_at > starts_at` |
| `reason` text; `created_by` FK users null | |

- Indexes `(vehicle_id, starts_at, ends_at)` and `(driver_id, starts_at, ends_at)`.

### 7.5 `movement_locations` — saved places (PROPOSED, recommended)

| Column | Notes |
|---|---|
| `name_ar`, `name_en` nullable | e.g. "مركز خلدا", "Irbid branch" |
| `address` nullable; `latitude`, `longitude` decimal(10,7) nullable; `google_place_id` nullable; `maps_url` nullable | |
| `branch_id` FK nullable null-on-delete | "this place is a branch site" — metadata only |
| `is_active`, `softDeletes` | |

Why add this table:

- The schedule filters by start, destination and intermediate stop.
- Merge detection needs to recognise "the same place".

Free text cannot support either reliably. Requesters may still enter a custom place (text + optional pasted Maps link); the manager normalises it while planning.

### 7.6 `movement_requests` — demand header

| Column | Notes |
|---|---|
| `reference_no` string unique | `MV-{local year}-{id zero-padded to 6}`, set after insert in the same transaction (Revision 5) |
| `requester_id` FK users restrict | owner |
| `branch_id` FK branches nullable, nullOnDelete | **metadata** (R5), defaults to the requester's `users.branch_id` (Revision 5) |
| `department_id` FK `departments` nullable, nullOnDelete (Revision 5); `context_type` string nullable; `context_id` unsigned bigint nullable; `context_label` string nullable | event or organisational context (§17.1). There is **no FK** to Events tables |
| `trip_direction` string | `one_way` / `round_trip` |
| `purpose`, `notes` text | |
| `status` string | decision lifecycle (§8.4) |
| `fulfilment_status` string, indexed | derived operational state (§8.5), recomputed transactionally |
| `fulfilment_dropped_at` datetime nullable | set when fulfilment regresses and needs re-planning (§8.5) |
| `client_token` char(36) nullable unique | idempotent submission (§11.7) |
| `submitted_at`, `decided_at` datetime nullable; `decided_by` FK users null; `decision_comment` text nullable | latest decision; full history goes to `audit_logs` |
| `cancelled_at`, `cancelled_by`, `cancellation_reason` | |
| `softDeletes` | drafts only |

- Indexes `(status, submitted_at)`, `requester_id`, `(context_type, context_id)`.

### 7.7 `movement_request_legs` — outbound and return

| Column | Notes |
|---|---|
| `movement_request_id` FK cascade (parent never hard-deleted) | |
| `leg_type` string | `outbound`, `return`; **unique `(movement_request_id, leg_type)`** |
| `origin_location_id`, `destination_location_id` FK nullable | |
| `origin_text`, `destination_text`, `origin_maps_url`, `destination_maps_url` nullable | custom places |
| `passenger_count` unsigned smallint > 0 | the return may differ from the outbound |
| `travel_date` date (local) | derived from the local date of `required_arrival_at`, never input (Revision 5) |
| `required_arrival_at` datetime UTC | deadline at the destination |
| `preferred_departure_at` datetime UTC nullable | |
| `notes` | |

### 7.8 `movement_trips` — the scheduled vehicle run

| Column | Notes |
|---|---|
| `reference_no` unique | `MT-{local year}-{id zero-padded to 6}` (Revision 6) |
| `status` string | §15.3 |
| `vehicle_id` FK nullable restrict; `driver_id` FK nullable restrict | assignment |
| `seat_capacity` unsigned smallint **nullable** | snapshot ≤ vehicle capacity; the manager may hold back seats. Empty on a new draft until the manager sets it or the first vehicle assignment fills it; allocation needs it (Revision 6) |
| `planned_departure_at`, `planned_arrival_at` datetime | denormalised from the first and last stop |
| `timetable_anchor` string nullable; `timetable_anchor_stop_id` FK stops nullable (Revision 15) | how the timetable was set (`depart_at` / `arrive_by` / `latest`); a merge keeps it |
| `pre_trip_buffer_minutes`, `post_trip_buffer_minutes` smallint | defaults from `config/movement.php` |
| `blocked_from`, `blocked_until` datetime | `planned_departure_at − pre`, `planned_arrival_at + post`; the vehicle and driver are busy in this window |
| `paired_trip_id` FK self nullable; `vehicle_waits_between` bool; `driver_waits_between` bool | a round trip served as two linked trips; reservation semantics in §13.7 |
| `allows_join` bool default true; `booking_closes_at` datetime nullable; `booking_closes_manually` bool default false (Revision 10) | public joining controls (D5); the close time is automatic (departure − `close_minutes_before_departure`) unless set manually |
| `estimated_distance_m` int nullable; `estimated_duration_s` int nullable; `route_source` string | `manual` / `routes_api` |
| `merged_into_trip_id` FK self nullable | |
| `published_at`, `published_by`, `cancelled_at`, `cancelled_by`, `cancellation_reason` | |
| `actual_departure_at`, `actual_arrival_at` nullable; `driver_acknowledged_at` nullable | execution |
| `created_by` FK users null | |

- Indexes `(vehicle_id, blocked_from, blocked_until)`, `(driver_id, blocked_from, blocked_until)`, `(status, planned_departure_at)`.

### 7.9 `movement_trip_stops`

| Column | Notes |
|---|---|
| `movement_trip_id` FK cascade | |
| `sequence` unsigned smallint | **unique `(movement_trip_id, sequence)`** |
| `location_id` FK nullable; `name`, `address`, `latitude`, `longitude`, `maps_url` | **snapshot** columns, so later edits to a location never rewrite history |
| `planned_arrival_at`, `planned_departure_at` datetime nullable | first stop has no arrival; last stop has no departure |
| `running_seconds_from_previous` int nullable; `distance_m_from_previous` int nullable | |
| `allows_pickup`, `allows_drop_off` bool | |
| `actual_arrival_at`, `actual_departure_at` nullable | |

- Index `location_id`.
- **Stops are never deleted and recreated wholesale** (unlike C). Bookings reference stop IDs with `restrictOnDelete`, so a stop that has bookings cannot be removed.

### 7.10 `movement_bookings` — a reservation of seats on a ride span

| Column | Notes |
|---|---|
| `movement_trip_id` FK restrict | |
| `request_leg_id` FK nullable restrict | set when the booking serves an approved request; null for a "join" booking |
| `source` string | `request` / `join` / `manager` |
| `booked_by_user_id` FK users restrict | owner |
| `branch_id` nullable, `context_type`/`context_id`/`context_label` nullable | metadata for reporting (R5) |
| `pickup_stop_id`, `dropoff_stop_id` FK `movement_trip_stops` restrict | must belong to the same trip, with pickup.sequence < dropoff.sequence |
| `passenger_count` unsigned smallint > 0 | per-booking maximum for `join` bookings (D20) |
| `contact_phone` nullable; `notes` | |
| `status` string | `pending`, `confirmed`, `rejected`, `cancelled`, `no_show` (§15.4) |
| `client_token` char(36) nullable, **unique** | idempotency key from the submitting form (§11.7) |
| `active_join_key` string, nullable, **stored generated column**, **unique** | `IF(source='join' AND status IN ('pending','confirmed'), CONCAT(movement_trip_id,'-',booked_by_user_id), NULL)`. Database backstop for "one active join booking per user per trip" (§11.7). Laravel 8 supports it through `->storedAs()` |
| `decided_by`, `decided_at`, `decision_comment`; `cancelled_by`, `cancelled_at`, `cancellation_reason` | |

- Indexes `(movement_trip_id, status)`, `booked_by_user_id`, `request_leg_id`.
- Passenger names are **not** stored (D9). If the business needs a manifest, add `movement_booking_passengers` later.

### 7.11 `movement_trip_merges`

| Column | Notes |
|---|---|
| `target_trip_id`, `source_trip_id` FK restrict | |
| `booking_map` JSON | `{booking_id: {from_trip_id, from_pickup_stop_id, from_dropoff_stop_id, to_pickup_stop_id, to_dropoff_stop_id}}` |
| `added_target_stop_ids` JSON | stops inserted into the target during the merge |
| `target_timing_before` JSON (Revision 15) | the target's departure before/after, and the original section values of the target stops whose section changed, for an exact revert |
| `reason` text; `merged_by`, `merged_at` | |
| `reverted_by`, `reverted_at`, `revert_reason` nullable | |

This dedicated table is justified because reversing a merge needs structured data. An `audit_logs` row alone would not be enough.

**Migration policy for this table (PROPOSED):**
- The create migration's `down()` **refuses to run** (throws a `RuntimeException` explaining why) when the table contains any row. Reversal data must never be silently dropped by a routine `migrate:rollback`.
- Once production holds merge records, later schema changes use **new forward-only corrective migrations**; the create migration is never rolled back.
- **Consequence:** rolling back past this migration in an environment with merges requires a deliberate, documented operation (backup, then an explicit purge), not a routine rollback.

### 7.12 Deletion strategy and history

| Data | Rule |
|---|---|
| Vehicles, drivers, vehicle types, locations | Soft-delete. Hard delete is blocked by `restrict` FKs once referenced |
| Requests | Only drafts can be (soft-)deleted. Otherwise use `cancelled` |
| Trips | Never deleted. Use `cancelled` or `merged` |
| Bookings | Never deleted. Use `cancelled` or `rejected` |
| Stops | Can be removed only while no booking references them |
| History | Every status transition, assignment change, stop change, merge and revert writes `audit_logs` with `module='movement'`, `action='<entity>.<event>'` (e.g. `trip.vehicle_assigned`), `old_values`/`new_values` and the comment. The UI timeline reads `audit_logs` by `(entity_type, entity_id)`, which uses the existing index |

---

## 8. Request and approval workflow

### 8.1 Who can request (CONFIRMED R7; mapping VERIFIED)

- Business "Branch Relations Officer" → role `relations_officer`.
- Business "Branch Manager" → role **`supervisor`** (`name_ar` رئيس فرع).

Both receive the permission **`movement.requests.create`**. Further roles or individual users get the same permission later through the existing role/user permission screens, with no code change (`UsersController.php:162-166`).

### 8.2 Request content and form behaviour (PROPOSED)

- **Header fields:** direction (`one_way` / `round_trip`), purpose, notes, optional context (event / department / branch, prefilled from the requester's branch).
- **Outbound leg:**
  - origin and destination: a saved location, or a custom place with an optional Maps link;
  - passenger count;
  - travel date;
  - **required arrival datetime**;
  - optional preferred departure;
  - notes.
- **Return leg** (round trip only): the same fields. Route and passenger count may differ.
- **While the form is filled in:**
  - An indicative-availability panel shows vehicle types with capacity ≥ passenger count that are free in the window `[required_arrival − `movement.requests.indicative_window_hours` (default 3), required_arrival) (Revision 5)`, plus the free-driver count. It is labelled "indicative — final assignment by the Movement Department".
  - (Phase 6, Revisions 5 and 6) A *suggested published trips* list shows trips on the same date that serve both places in order, nudging the requester to **join** rather than open a new request.

### 8.3 Round trips (PROPOSED)

- A round-trip request has two legs. Each leg is served by one or more bookings on one or more trips.
- When the same vehicle serves both directions, the manager links the outbound and return trips through `paired_trip_id`.
- Vehicle and driver reservation between the two trips, and the effect of cancelling, rescheduling or reassigning one of them, are defined in **§13.7**.

### 8.4 Status lifecycle (PROPOSED; primary approver = Movement Manager, CONFIRMED R15)

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> submitted : requester submits
    submitted --> under_review : manager opens review (optional explicit step)
    submitted --> approved
    under_review --> approved : manager approves
    submitted --> returned
    under_review --> returned : manager returns (comment required)
    returned --> submitted : requester edits & resubmits
    submitted --> rejected
    under_review --> rejected : manager rejects (comment required)
    draft --> cancelled
    submitted --> cancelled
    under_review --> cancelled
    returned --> cancelled
    approved --> cancelled : requester or manager, before any serving trip is in_progress (reason required)
    rejected --> [*]
    cancelled --> [*]
    approved --> [*] : operational progress continues in fulfilment_status (§8.5)
```

The request `status` covers **only the decision lifecycle**:

`draft`, `submitted`, `under_review`, `returned`, `approved`, `rejected`, `cancelled`

The values `scheduled` and `completed` from Revision 1 are **removed from the request status vocabulary**. Operational progress is tracked separately in `fulfilment_status` (§8.5), so allocation can never be mistaken for scheduling.

| From → To | Actor | Guard / side effect |
|---|---|---|
| draft → submitted | requester | Legs valid; `required_arrival_at` in the future; notify managers |
| submitted → under_review | manager | optional |
| submitted/under_review → approved | manager | Notify the requester. No resources are allocated yet |
| submitted/under_review → returned | manager | **Comment required**; notify the requester |
| submitted/under_review → rejected | manager | **Comment required**; notify the requester |
| returned → submitted | requester | Edits allowed only in `draft` and `returned` |
| any open state → cancelled | requester (own) or manager | **Reason required** once past draft. Not allowed once a serving trip is `in_progress`. In one transaction (lock order §5.2), cancels the request's `pending`/`confirmed` bookings, which releases seats, and sets `fulfilment_status = cancelled`. Notifies the manager, the requester and affected trip drivers |

- Illegal transitions are rejected by a `TRANSITIONS` constant map on `MovementRequest`, checked in `MovementRequestWorkflow`.
- Every transition writes `audit_logs`.
- **No second stage (D2 Approved, Revision 5):** the Movement Manager is the only approver. `pending_secondary_approval` is not built.

### 8.5 Fulfilment status (PROPOSED)

`movement_requests.fulfilment_status` is **derived** data. It is stored only for filtering and recomputed by `MovementRequestWorkflow::refreshFulfilment()` inside the **same transaction** as any change that can affect it:
- a booking is created, confirmed, cancelled or moved;
- a trip changes status, vehicle or driver;
- a merge or a revert.

It is `not_applicable` until the request is `approved`. It becomes `cancelled` when the request is cancelled.

**Per leg L**, with *R* = the leg's `passenger_count`:

| Quantity | Definition |
|---|---|
| **A** (allocated) | Σ `passenger_count` of bookings with `request_leg_id = L`, booking status **`confirmed` or `no_show`** (a no-show counts as served, Revision 17), on trips with status ∈ {`draft`, `scheduled`, `published`, `in_progress`, `completed`} |
| **S** (scheduled) | The same sum restricted to trips with status ∈ {`scheduled`, `published`, `in_progress`, `completed`}. Entering `scheduled` already requires a validated vehicle, driver and timetable (§13.5), so *S* only counts passengers on resourced, validated trips |

Bookings on `cancelled` or `merged` trips are never counted. Merged bookings are counted on their new trip.

**Request-level totals:**
- *A_tot* = Σ A and *S_tot* = Σ S over the legs; *R_tot* = Σ R.
- *A ≤ R* holds per leg (§11.6), so *A_tot = R_tot* only when every leg is fully allocated, and likewise for *S*.

| `fulfilment_status` | Condition (evaluated in this order) | Meaning |
|---|---|---|
| `cancelled` | request status = cancelled | |
| `not_applicable` | request status ≠ approved | not yet approved, or rejected |
| `completed` | S_tot = R_tot and every serving trip is `completed` | |
| `scheduled` | S_tot = R_tot | **fully scheduled** |
| `partially_scheduled` | A_tot = R_tot and 0 < S_tot < R_tot | fully allocated, some on validated trips |
| `allocated` | A_tot = R_tot and S_tot = 0 | **fully allocated but not yet scheduled** (draft trips only) |
| `partially_allocated` | 0 < A_tot < R_tot | |
| `unallocated` | A_tot = 0 | approved but not allocated |

**When a serving trip is cancelled or becomes invalid** (for example `scheduled → draft` because its driver was removed), the recalculation lowers `fulfilment_status` accordingly. Any drop records `fulfilment_dropped_at` (nullable datetime column) and notifies the managers. The review queue offers a filter "approved requests needing re-planning" (`fulfilment_dropped_at` not null and status below `scheduled`), so an unresolved fulfilment is always visible. The flag clears when the request reaches `scheduled` again.

---

## 9. Route planning and Google Maps

### 9.1 Manager flow (PROPOSED)

1. From an approved request, or several (§12.2), choose **Plan trip**. This creates a draft trip.
2. Build the ordered stops:
   - saved location, Places search (optional phase), or pasted Maps link;
   - drag to reorder;
   - mark each stop as pickup and/or drop-off.
3. Enter or fetch running time and distance per section, plus dwell minutes per stop.
4. Choose the **anchor**:
   - "arrive by" (default: the earliest binding deadline among bookings), or
   - "depart at".
   The system computes all planned stop times (§9.4).
5. Assign the vehicle and driver. Only resources free in `blocked_from…blocked_until` are offered (§13).
6. Create the request bookings: each approved leg gets a booking on its pickup/drop-off stops.
7. Choose **Schedule** (resources locked, visible to the owners and the driver), then **Publish** (visible to everyone, joinable).

### 9.2 Integration options compared

| | 1. Maps URLs / deep links | 2. Maps Embed | 3. Maps Platform APIs (Places Autocomplete + Routes API) |
|---|---|---|---|
| What it gives | Opens Google Maps with origin, destination and waypoints; directions in a new tab or the mobile app | An iframe map in the page; directions mode with origin, destination and waypoints | In-page place search with coordinates and place IDs; **server-computed distance and duration per section**; traffic-aware estimates for a given departure time |
| Writes data back to our system | No | No | Yes (coordinates, place ID, duration, distance) |
| API key | **None** | The official Maps Embed API needs a browser key. The legacy `maps.google.com/maps?q=…&output=embed` form currently used by `GoogleMaps::embedUrl` (VERIFIED) is keyless but unofficial and may change | Browser key (Maps JavaScript + Places) restricted by HTTP referrer and API. **Server key** (Routes API) restricted by IP, kept in `.env` and read via `config/services.php` |
| Backend work | Build the URL (extend `GoogleMaps` with waypoints) | Build the embed URL | `RouteEstimator` service calling Routes API `computeRoutes` with intermediate waypoints; cache results on the stops; timeouts and manual fallback |
| Frontend work | A link | An iframe | Load Maps JS with the Places library; autocomplete inputs; optional route polyline |
| Cost / quota | Free | Embed API is free of charge (UNVERIFIABLE here — confirm on Google's current pricing page) | **Billed per request / session**, with free usage thresholds that Google revised in 2025. Exact prices are UNVERIFIABLE here; obtain a current quote. Usage is bounded because calls happen only when the manager plans or edits a route, never on public page views |
| Limits | A small number of waypoints, which differs by platform | Waypoint limits apply | Routes API supports many intermediate waypoints; arrival-time anchoring is not available for driving, so it is back-calculated (§9.4) |

**Recommendation (PROPOSED):**

- **Phase 5 (required):** options 1 + 2.
  - Stops come from saved locations or pasted links (coordinates parsed by the existing `GoogleMaps::queryFromUrl`).
  - The manager enters running minutes and distance manually.
  - "Open route in Google Maps" builds a directions URL with origin, waypoints and destination.
  - An embedded preview is shown.
  - No keys and no cost.
- **Phase 8, Maps part (optional, DECISION REQUIRED D10):** option 3.
  - Places Autocomplete for stop entry.
  - A server-side Routes API call that fills running time and distance per section, with `route_source='routes_api'` and a timestamp.
  - Requires: a billing account, two restricted keys, a monthly budget cap and an alert.
  - Feature flag `movement.maps.platform_enabled`. When off or failing, the system falls back to manual entry.
- No external API is called during planning or tests. Tests fake `RouteEstimator`.

### 9.3 Configuration (PROPOSED)

`config/movement.php` grows phase by phase. Each key is added by the phase that first reads it, so no unused configuration exists ahead of time:

```php
'timezone' => env('MOVEMENT_TIMEZONE', 'Asia/Amman'),                                   // Phase 1
'legacy' => ['allow_drop_with_rows' => env('MOVEMENT_ALLOW_LEGACY_DROP', false)],        // Phase 1 (§18.1)
'buffers' => ['pre_trip_minutes' => 15, 'post_trip_minutes' => 15, 'excess_running_percent' => 15, 'default_dwell_minutes' => 5], // Phase 5
'booking' => ['mode' => env('MOVEMENT_BOOKING_MODE', 'auto_confirm'), 'close_minutes_before_departure' => 60, 'max_passengers_per_join' => 10, 'joining_enabled' => env('MOVEMENT_JOINING_ENABLED', true)], // Phase 6 (D5, D20, D4; Revision 10)
'maps' => ['platform_enabled' => env('MOVEMENT_MAPS_PLATFORM', false)],                 // Phase 8 (Maps part; old Phase 9)
```

- Keys go in `config/services.php` → `google_maps.browser_key` / `server_key`, read from `.env`. They are never committed and never rendered for the server key.
- Buffer values are approved (D4, Revision 6): 15 / 15 / 15 % / 5.

### 9.4 Departure calculation from the arrival deadline (PROPOSED)

For stops 1..n:

- `run_k` is the free-flow running time of section *k*.
- `dwell_j` is the dwell time at intermediate stop *j*.
- The offset of arrival at stop *j* from the first departure is:

```
offset(j) = Σ_{k<j} run_k × (1 + excess%)  +  Σ_{1<i<j} dwell_i
```

- Each booking whose leg has a deadline gives a constraint at its drop-off stop *j*: `departure ≤ required_arrival_j − offset(j)`.
- **Latest first departure** = min over all constrained stops, rounded **down** to 5 minutes.
- The manager may choose an earlier departure, never a later one; a later one fails validation.
- Each stop's planned times are then filled forward.

Worked example (Asia/Amman local times, excess 15%, dwell 5 min):

| Section | Free-flow | With excess |
|---|---|---|
| Amman → Salt | 35 min | 40 min |
| Salt → Jerash | 50 min | 58 min |
| Jerash → Irbid | 40 min | 46 min |

| Constraint | Offset | Latest departure |
|---|---|---|
| Group A must reach **Irbid by 10:00** | 40 + 5 + 58 + 5 + 46 = 154 min | 07:26 |
| Group B must reach **Salt by 08:15** | 40 min | 07:35 |

- The latest departure is min(07:26, 07:35) = 07:26, rounded down to **07:25**.
- Planned stop times:

| Stop | Arrive | Depart |
|---|---|---|
| Amman | — | 07:25 |
| Salt | 08:05 | 08:10 |
| Jerash | 09:08 | 09:13 |
| Irbid | 09:59 | — |

- `blocked_from` = 07:10 and `blocked_until` = 10:14 with 15-minute pre/post buffers.

### 9.5 Time handling (PROPOSED; VERIFIED context)

- `config/app.php:71` is UTC and **must not be changed globally**: other modules depend on it.
- Movement stores **UTC datetimes**.
- `MovementTrip` / `MovementTime` convert:
  - **input:** Form Requests parse local `Y-m-d H:i` in `Asia/Amman` and convert to UTC;
  - **output:** accessors and Blade helpers convert to `Asia/Amman`.
- Day buckets for calendars and filters are computed in local time: the local day `D` is `[D 00:00 +03, D+1 00:00 +03)` converted to UTC.
- Trips crossing midnight need no special case, because every value is a full datetime.
- Jordan currently observes UTC+3 all year. Using the IANA zone `Asia/Amman` keeps the code correct if that changes.
- Every validation compares UTC to UTC (`now()` is UTC).
- Tests cover a 23:30 → 01:15 trip and a day-boundary filter.

---

## 10. Shared trip and booking model

### 10.1 Separation of concepts (PROPOSED)

| Concept | Entity | Owner |
|---|---|---|
| Request for transportation (demand) | `movement_requests` + `movement_request_legs` | requester |
| Scheduled/published trip (supply) | `movement_trips` | manager |
| Route | `movement_trip_stops` | manager |
| Reservation | `movement_bookings` | booker; manager for request bookings |
| Pickup/drop-off ride span | `pickup_stop_id`, `dropoff_stop_id` on the booking | |
| Vehicle/driver assignment | `movement_trips.vehicle_id`, `driver_id` + `audit_logs` history | manager |

A request leg may be served by **several** bookings on **several** trips, for example 45 passengers split over a 30-seat bus and a 15-seat minibus.
- Allocation is protected against over-allocation across trips (§11.6).
- Allocation and scheduling are tracked separately in `fulfilment_status` (§8.5). A fully allocated request is **not** "scheduled" until all its passengers sit on trips that have passed the `scheduled` validation.

### 10.2 Joining a published trip (R8)

Any authenticated user can join; there is no permission check beyond `auth` (CONFIRMED). The user:

1. picks a pickup stop with `allows_pickup` and a drop-off stop with `allows_drop_off`, where pickup comes **before** drop-off in sequence;
2. enters a passenger count;
3. optionally enters context metadata.

Joining is allowed when:

- the trip status is `published`;
- `allows_join` is true;
- `now < booking_closes_at`.

**Confirmation mode (DECISION REQUIRED D5):**

- **Recommended: `auto_confirm`.** The capacity check (§11) runs under the trip lock first; **only if it passes** is the booking inserted directly as `confirmed`. If it fails, nothing is inserted and the user sees the remaining seats for their span. The manager is notified and can cancel any booking with a reason. This removes manager bottlenecks for routine seat-sharing.
- **Alternative: `manager_approval`.** The booking is inserted as `pending`. **Pending bookings never reserve seats.** There is no temporary-hold mechanism in this design. When the manager confirms, capacity is re-checked inside a transaction under the trip lock. If seats are no longer available, the confirmation fails with a clear message and the booking stays `pending` until it is rejected, withdrawn or retried.
- Both modes are supported by the same `BookingService`; only the config flag differs. The single capacity policy is in §11.1.

**Direction compatibility** follows from the route order: pickup sequence < drop-off sequence. A user travelling the opposite way needs the paired return trip or a different trip.

---

## 11. Section-based seat availability algorithm

### 11.1 Definitions

- Stops are numbered by `sequence` 1..n. Section *k* (1 ≤ k ≤ n−1) runs from stop *k* to stop *k+1*.
- A booking *b* with pickup sequence *p* and drop-off sequence *d* (p < d) occupies sections **p … d−1**. It does not occupy section *d*: passengers leave at stop *d*.
- **Capacity policy (single rule, both confirmation modes):**

  | Booking status | Counts toward section load? |
  |---|---|
  | `confirmed` | **Yes** |
  | `no_show` | **Yes** (seats stay reserved; see §13.6) |
  | `pending` | **No**. No temporary holds exist |
  | `rejected`, `cancelled` | No |

  Bookings on a trip in status `cancelled` or `merged` are never counted for that trip.
- `load[k] = Σ passenger_count(b)` over counting bookings with `p_b ≤ k < d_b`.
- `available(p, d) = seat_capacity − max_{k=p}^{d−1} load[k]`.

### 11.2 Computation (`SeatCapacityService`, pure PHP)

```
diff = array_fill(1, n, 0)
foreach counting booking b (§11.1): diff[p_b] += pax_b ; diff[d_b] -= pax_b
running = 0
for k = 1 .. n-1: running += diff[k]; load[k] = running
```

- This is O(bookings + stops).
- The full matrix of available seats for every pickup/drop-off pair, shown on the trip page, costs O(n²) with a running max. With n ≤ 15 that is trivial.

### 11.3 Worked example

Route: 1 Amman → 2 Salt → 3 Jerash → 4 Irbid. Seat capacity = 30.

| Booking | Ride span | Pax | Sections occupied |
|---|---|---|---|
| A (Branch X, event) | Amman → Irbid | 15 | 1, 2, 3 |
| B (Branch Y) | Amman → Salt | 10 | 1 |
| C (staff join) | Salt → Irbid | 12 | 2, 3 |

| Section | Bookings on it | Load | Free |
|---|---|---|---|
| 1 Amman–Salt | A+B | 25 | 5 |
| 2 Salt–Jerash | A+C | 27 | 3 |
| 3 Jerash–Irbid | A+C | 27 | 3 |

Availability matrix (free seats for pickup → drop-off):

| from \ to | Salt | Jerash | Irbid |
|---|---|---|---|
| Amman | 5 | min(5,3) = 3 | 3 |
| Salt | — | 3 | 3 |
| Jerash | — | — | 3 |

Consequences:

- A new booking Amman → Salt × 5 **succeeds**. Section 1 load becomes 30.
- After that, Amman → Jerash × 1 **fails**, because section 1 is full, **even though** sections 2 and 3 have 3 free seats.
- Jerash → Irbid × 3 still **succeeds**, because it does not touch section 1.

A single trip-wide total would have wrongly reported 30 − (15 + 10 + 12) = −7. The per-section model correctly lets B's seats be reused after Salt.

### 11.4 Enforcement rules

| Rule | Where |
|---|---|
| Pickup and drop-off stops belong to `booking.movement_trip_id` | Form Request (`exists` scoped by trip) + re-check in `BookingService` |
| `pickup.sequence < dropoff.sequence`; pickup allows pickup; drop-off allows drop-off | `BookingService` |
| For every section in the span, `load[k] + pax ≤ seat_capacity` | `BookingService` (join, confirm) and `TripSchedulingService::allocateRequestLeg()` (request bookings, **from Phase 5**), both under the trip lock and both through `SeatCapacityService` |
| Stop edits on a trip with bookings: inserting stops is allowed (sequences shift, relative order is kept); deleting or reordering a referenced stop is blocked; lowering `seat_capacity` or changing to a smaller vehicle is re-validated against the current max load | `TripSchedulingService` |

### 11.5 Concurrency (PROPOSED; MySQL InnoDB)

Every booking write follows this sequence:

```php
DB::transaction(function () use ($tripId, $input) {
    $trip = Trip::whereKey($tripId)->lockForUpdate()->firstOrFail();   // serialises all writers for this trip
    $bookings = $trip->bookings()->active()->get(['pickup_stop_id','dropoff_stop_id','passenger_count']);
    // compute load via SeatCapacityService, validate, then insert/update the booking
});
```

- Two simultaneous joiners on the same trip queue on the trip row lock, so neither can oversell.
- Stop, capacity, vehicle and merge changes take the **same** trip lock.
- The pattern already exists in the project (`ActivityEvaluationService.php:34`).
- The trip lock alone does **not** protect a request leg served by several trips. That case is covered in §11.6.

### 11.6 Request-leg allocation across trips (PROPOSED; built in Phase 5)

**Problem:** two managers could allocate the same remaining passengers of one leg to two different trips at the same moment. Each would hold a different trip lock, so per-trip locking would not stop them.

`TripSchedulingService::allocateRequestLeg(RequestLeg $leg, Trip $trip, Stop $pickup, Stop $dropoff, int $pax)` runs in one transaction, with locks taken in the global order (§5.2):

1. `SELECT … FROM movement_request_legs WHERE id = :leg FOR UPDATE`. This serialises every allocation for this leg, whichever trip it targets.
2. `SELECT … FROM movement_trips WHERE id = :trip FOR UPDATE` (plus any other trips touched by the same operation, ascending id).
3. **Revalidate everything under the locks:**
   - The request is `approved`.
   - The trip status ∈ {`draft`, `scheduled`, `published`}.
   - The stops belong to the trip, in order, with the pickup and drop-off flags set.
   - **Leg aggregate:** `allocated = Σ passenger_count` of bookings with `request_leg_id = leg`, status **`confirmed` or `no_show`** (Revision 17), on trips with status ∈ {`draft`, `scheduled`, `published`, `in_progress`, `completed`} (the same set as *A* in §8.5). It must satisfy `allocated + pax ≤ leg.passenger_count`. `pending`, `rejected` and `cancelled` bookings, and bookings on `cancelled`/`merged` trips, are **excluded** from this aggregate. Request bookings are created directly as `confirmed`, because the request was already approved.
   - **Section capacity:** `SeatCapacityService` (§11.2) on the trip's counting bookings + the new span, for every section.
4. Insert the booking (`source='request'`, `status='confirmed'`).
5. Call `MovementRequestWorkflow::refreshFulfilment()`.
6. Write `audit_logs`, then commit.

**Re-allocation** (moving passengers of a leg from trip X to trip Y) is one transaction: lock the leg, then trips X and Y in ascending id; cancel or reduce the old booking and insert the new one; recheck both aggregates.

**Deallocation** (Revision 6) cancels or reduces a request booking. It takes the same locks (the leg, then the trip) and refreshes fulfilment in the same transaction.

**Reductions** to `leg.passenger_count`, allowed only while the request is `returned`/`draft`, or by the manager with a reason, are rejected if the new count would fall below the current allocation. The manager's reduction with a reason was deferred by Revision 6 and is **assigned to Phase 6** (Revision 9). It takes the leg lock (§5.2), is refused below the leg's current allocation, and refreshes fulfilment.

### 11.7 Duplicate bookings, idempotency and rate limiting (PROPOSED; D20 for limits)

| Concern | Business rule | Safeguards |
|---|---|---|
| Same user, same trip | **At most one active (`pending`/`confirmed`) `join` booking per user per trip.** To change seats or span, the user edits or cancels that booking. Different users, and manager or request bookings, are not limited by this rule | **App:** check under the trip lock before insert. **DB backstop:** unique stored generated column `active_join_key` (§7.10). The unique index alone is not relied on: it cannot express span or limit rules, and its violation is caught and translated into the same friendly message |
| Same span booked twice by accident (double click, retried POST) | Repeating a submission must not create a second booking | Each booking form carries a server-generated UUID `client_token` (hidden field, also stored in the session for that form). Insert uses the unique `client_token`. A repeat with the same token returns the **existing** booking and shows "already booked" instead of creating one. The same mechanism applies to request submission (`movement_requests.client_token`, unique nullable) |
| Concurrent attempts by the same or different users | Never oversell; never two active join bookings for one user/trip | The trip-row lock (§11.5) serialises them; the generated-column unique index catches anything that slips through |
| Passenger count per booking | Join bookings may not exceed `config('movement.booking.max_passengers_per_join')` (recommended default 10, **D20**). Larger groups use a movement request. Request and manager bookings are bounded only by the leg and the capacity | Form Request `max:` rule plus a `BookingService` re-check |
| Abuse or rapid repeats | Reasonable limits on user-facing writes | Named rate limiter `movement-bookings` (recommended 10 writes/minute per user; D20) registered in `RouteServiceProvider::configureRateLimiting()` and applied with `throttle:movement-bookings` to the join and cancel routes. Request writes use `throttle:movement-requests` (Revision 5, D20 request part). Manager booking routes are not throttled |

---

## 12. Trip consolidation and merging

### 12.1 Candidate detection (manager-triggered, never automatic — CONFIRMED R12)

`TripMergeService::candidatesFor(Trip $target)` runs only when the manager opens the "Merge" panel. It lists trips and approved, unscheduled request legs that meet all of these:

1. **Same local date**, and a planned or required time window within a tolerance (default ±60 minutes, configurable; D4).
2. **Route compatibility.** Every pickup/drop-off place of the candidate matches a stop of the target **in the same order**: same `location_id`, or coordinates within *X* km (haversine) when only coordinates exist. If a stop is missing, the candidate is "compatible with stop insertion" and the extra stop and added minutes are shown.
3. **Capacity.** Combined section loads stay ≤ target `seat_capacity`, computed with `SeatCapacityService` on the merged booking set.
4. **Resources.** The target's vehicle and driver remain free for the possibly extended `blocked_from…blocked_until`.
5. **Deadlines.** The recomputed stop times still meet every booking's required arrival.

The result is a ranked list with reasons: shared sections, extra minutes, seat headroom. **The manager selects explicitly.**

### 12.2 Merging requests before scheduling (planning-time consolidation)

> **Not built (Revision 14 item 7).** The existing flow covers it: create one trip, add the stops, allocate each approved leg (§11.6). The text below is kept for reference.

- The manager selects several approved request legs and chooses "Plan one trip".
- The planner pre-builds stops from their places, ordered by proximity to the main direction, and the manager adjusts them.
- One trip is created with one request booking per leg.
- There is no `movement_trip_merges` row, because nothing existed to merge; the audit log records `trip.planned_from_requests` with the leg IDs.

### 12.3 Merging scheduled or published trips

```mermaid
sequenceDiagram
    participant M as Manager
    participant S as TripMergeService
    participant DB as DB (transaction)
    M->>S: preview(target T, sources S1..Sn)
    S-->>M: merged stops, times, section loads, resource check, affected bookings
    M->>S: confirm(reason)
    S->>DB: lock request legs of all affected bookings (ascending id) FOR UPDATE
    S->>DB: lock T and S1..Sn (ascending id) FOR UPDATE
    S->>DB: lock T's vehicle (and the S vehicles being released) — ascending id
    S->>DB: lock T's driver (and the S drivers being released) — ascending id
    Note over S,DB: no booking-row locks: bookings are guarded by their trip's lock and re-read fresh (Revision 14 item 9)
    S->>DB: re-validate everything (see rules) — abort whole transaction on any failure
    S->>DB: insert missing stops into T; move bookings (trip_id + stop ids remapped)
    S->>DB: S.status = merged, S.merged_into_trip_id = T (S keeps its stops & history)
    S->>DB: insert movement_trip_merges(booking_map, added_target_stop_ids, reason)
    S->>DB: audit_logs entries for T, each S, each moved booking
    S-->>M: done → notify affected bookers, drivers of T and S, managers
```

Rules:

- Only `scheduled` or `published` trips can be merged, never `in_progress`, `completed`, `cancelled` or `merged`.
- **Locking:** follows the global lock order (§5.2): request legs, then trips, then vehicles, then drivers. Every concurrent booking, allocation and assignment uses the same order, so the merge cannot deadlock against them, and nothing it validated can change before commit.
- **Revalidation inside the transaction**, immediately before writing. The preview result is never trusted:
  1. all trips still have the expected statuses, and the target's `updated_at` matches the preview (otherwise "trip changed, re-preview");
  2. per-section capacity of T with the merged counting bookings (§11.1);
  3. every moved request booking still satisfies its leg aggregate (§11.6; unchanged sums, but re-read under the leg lock);
  4. T's vehicle and driver are free for T's new `blocked_from…blocked_until` (§13.4), excluding T itself and the source trips being merged;
  5. paired-trip reservations (§13.7) of T and of each S are recomputed;
  6. every booking deadline is met with the recomputed stop times;
  7. stop order and pickup/drop-off flags are valid for every moved booking.
- Moved bookings keep their status. Their owners are notified of the new time and vehicle.
- Merged source trips release their vehicle and driver. Availability ignores `merged` and `cancelled` trips.
- `refreshFulfilment()` runs for every affected request in the same transaction.

### 12.4 Reversal

Reversal is allowed while the target is `scheduled` or `published` and no stop of the target has been executed.

1. The source trip returns to **`draft`**, with `vehicle_id` and `driver_id` cleared and its stops kept. The original resources may have been reassigned meanwhile, so they are **not** reclaimed automatically. The trip can only re-enter `scheduled` through the normal draft → scheduled transition, which re-validates vehicle, driver, timetable and capacity (§13.5). Its bookings stay `confirmed`. Their owners are told the trip "is being re-planned". `fulfilment_status` of the affected requests drops accordingly (§8.5).
2. Bookings listed in `booking_map` that are still active move back to their original stop IDs. Bookings created on the target after the merge stay on the target.
3. Stops listed in `added_target_stop_ids` are removed from the target only if no booking references them.
4. The merge row gets `reverted_at` and `revert_reason`; the audit log and notifications mirror the merge.
5. The revert uses the same lock order and in-transaction revalidation as the merge:
   - the target keeps valid capacity after the removals;
   - the moved-back bookings fit the source trip's sections.

---

## 13. Vehicle and driver availability rules

### 13.1 Vehicle status vs availability

**Operational status** is set manually by the manager and describes the vehicle's condition now:

| Status | Meaning | Assignable? |
|---|---|---|
| `operational` | Roadworthy and in the active fleet | Yes, if free in the window |
| `maintenance` | In the workshop for an open-ended period | No |
| `out_of_service` | Broken or awaiting a decision | No |
| `inactive` | Retired or sold; hidden from public counts (soft-deleted only if never used) | No |
| `pending_verification` | Real condition not yet confirmed by the manager, e.g. every record imported from the legacy `vehicles` table (§18.4). Counted as **unavailable** | No, until the manager sets a verified status |

**"In service" is derived, not stored.** It means a trip of this vehicle has `blocked_from ≤ now < blocked_until` and status `scheduled`, `published` or `in_progress`. Storing it would go stale.

**Availability in a window [s, e)** is true when all of these hold:

- `operational_status = operational`;
- no `movement_unavailabilities` row for the vehicle with `starts_at < e AND ends_at > s`;
- no trip with this `vehicle_id`, status ∈ {scheduled, published, in_progress}, `blocked_from < e AND blocked_until > s`, excluding the trip being edited;
- no paired-trip vehicle reservation overlapping [s, e) (§13.7).

Planned future maintenance is an unavailability window. The manual status describes the current condition.

### 13.2 Driver availability

A driver is available in [s, e) when all of these hold:

- `employment_status = active`;
- the licence has not expired by `e` (if tracked; D8). Precisely: the local expiry date is on or after the local date of `e − 1 s`, and a NULL expiry date counts as not tracked (Revision 6);
- no overlapping unavailability (leave);
- no overlapping trip window;
- no overlapping paired-trip driver reservation (§13.7).

The **public count** is the number of drivers available in the window. No names are shown to ordinary users.

**Public vs manager visibility (applies to §13.1 and §13.2):**
- **Ordinary authenticated users see aggregates only:**
  - counts of vehicles that are operational, unavailable and free in the window, **per vehicle type**;
  - capacity distribution per type, e.g. "3 buses × 30 seats, 2 minibuses × 14";
  - the free-driver count.
- They see **no** fleet number, plate, individual vehicle status, driver name or phone (D7).
- The movement manager (`movement.vehicles.manage` / `movement.drivers.view_details`) sees per-vehicle and per-driver detail, including the blocking trip or unavailability reason.

### 13.3 Driver ↔ user linking (CONFIRMED R13; PROPOSED process)

- `movement_drivers.user_id` is nullable and unique.
- The manager links a driver to an existing active user (`users.status = 'active'`, Revision 4) through a searchable picker. Linking requires `movement.drivers.manage`.
- **No automatic account creation.** If no account exists, the manager asks a user administrator to create one through the existing Users screen. That screen is guarded by `users.manage`; see `UsersController`.
- The administrator then assigns the role `movement_driver` (new; D3) or grants `movement.driver.workspace` directly.
- Unlinking keeps all history, because trips reference `driver_id`, not `user_id`.

### 13.4 `MovementAvailabilityService` (PROPOSED API)

```php
vehicleIsFree(Vehicle $v, CarbonInterface $from, CarbonInterface $until, ?int $ignoreTripId = null): bool
driverIsFree(Driver $d, CarbonInterface $from, CarbonInterface $until, ?int $ignoreTripId = null): bool
freeVehicles(CarbonInterface $from, CarbonInterface $until, ?int $minCapacity = null): Collection
freeDriverCount(CarbonInterface $from, CarbonInterface $until): int
summary(CarbonInterface $from, CarbonInterface $until): array   // public dashboard figures by type
conflictsFor(Trip $trip): array                                 // human-readable reasons
```

Each query uses the indexes `(vehicle_id, blocked_from, blocked_until)` and `(driver_id, …)`.

### 13.5 Assignment race safety

`TripSchedulingService::assign()` runs in a transaction:

1. Lock the trip row and, if it is paired, its paired trip (ascending id).
2. Lock the vehicle row, then the driver row (`lockForUpdate`), following the global order in §5.2.
3. Re-run `vehicleIsFree` / `driverIsFree`, including the paired reservation window (§13.7).
4. Re-check `seat_capacity ≤ vehicle.passenger_capacity` and `seat_capacity ≥` the current max section load (§13.6).
5. Save, write `audit_logs` and refresh the fulfilment of the affected requests.

Concurrent assignments of the same vehicle serialise on the vehicle row. MySQL has no exclusion constraints, so this lock is the guard. Publishing re-runs every check:

- times are monotonic: stop *k* departure ≥ arrival, and stop *k+1* arrival > stop *k* departure;
- a vehicle and a driver are assigned;
- seat capacity ≤ vehicle capacity and ≥ max section load;
- every booking deadline is met.

### 13.6 Operational consistency rules

The confirmed requirements only demand the outcomes "no overlapping assignment" and "no segment over capacity" (R11, R14). The specific rules below are PROPOSED; the ones marked with a D-number need business approval.

| Situation | Rule |
|---|---|
| **Vehicle capacity edited** (the master record) after trips are scheduled | A trip keeps its own `seat_capacity` snapshot, so historical trips never change. Lowering `passenger_capacity` below the `seat_capacity` of any **non-terminal** trip (`draft`, `scheduled`, `published`) using this vehicle is **rejected**, and the affected trips are listed. The manager must first reassign the vehicle or reduce those trips' `seat_capacity`; a reduction is allowed only if it stays ≥ the trip's max section load. Raising capacity never changes existing trips automatically |
| **Vehicle reassigned** on a `scheduled`/`published` trip | Lock order §5.2. The new vehicle must be free (§13.4, incl. §13.7), and its capacity must be ≥ the trip's max section load. `seat_capacity` is re-snapshotted as `min(new vehicle capacity, previous seat_capacity)` unless the manager enters another valid value. Audit `trip.vehicle_reassigned` with old/new values. Notify the bookers if the vehicle type changes. Not allowed once `in_progress` except by the manager with a reason (breakdown); the incident is logged. **Breakdown reassignment is deferred (Revision 16 item 4; Deferred backlog): in-progress trips stay non-editable** |
| **Driver reassigned** after scheduling | Same locking and availability rules. Notify both the old and the new driver. Audit `trip.driver_reassigned`. If no driver is assigned, the trip drops to `draft` (§15.3) and the fulfilment of the affected requests is refreshed |
| **No-show passengers** | `no_show` can be recorded only after the pickup stop's actual or planned departure, by the manager or the trip's driver (D13). The seats **stay counted** for that trip (§11.1), because the seats were held and the sections at or after pickup are already in motion. Releasing no-show seats for later stops is **not** supported (D21 Approved, Revision 16). The driver records no-shows only while driver self-service is on (D13 Approved as a runtime setting, Revision 16 item 1). Reports show booked vs boarded vs no-show separately |
| **Bookings or assignments changed after the fact** | Reports read the **current** state of bookings and trips, plus snapshots: `seat_capacity`, stop names and coordinates, `planned_*` times, and `actual_*` times. Every change of vehicle, driver, time, stop, capacity or booking status is in `audit_logs` (`module='movement'`), so "what was planned at publication" can be reconstructed. Cancelled and merged records are kept, never deleted (§7.12). Reports state whether they count by current state or by state at completion (completion state = the state when the trip moved to `completed`, recorded in the audit log) |
| **Legacy A** | Contributes nothing to history or reports; it is removed entirely (R2) |
| **Vehicle status change or soft delete while on a trip** (Revision 6) | Refused while the vehicle is on a non-terminal trip (`draft`, `scheduled`; `published` from Phase 6) when the new status is `maintenance`, `out_of_service` or `inactive`, and refused for a soft delete. The error names the blocking trips |
| **Driver deactivation or soft delete while on a trip** (Revision 6) | Refused while the driver is on a non-terminal trip. The error names the blocking trips |
| **Unavailability window or licence expiry overlapping an assigned trip** (Revision 6) | Allowed. Reported by `conflictsFor()` and shown in the trip's conflicts panel. It blocks `draft → scheduled` until resolved; a trip that is already scheduled stays scheduled. On a scheduled trip, an edit that resolves the conflict and leaves the trip valid is allowed; an edit that leaves it in place is refused (Revision 6 item 12) |

### 13.7 Paired outbound/return trips (PROPOSED; D22 for defaults)

Two trips linked by `paired_trip_id` (set symmetrically on both) are an *outbound* and a *return* run that the manager intends to serve with the same vehicle.

| Aspect | Rule |
|---|---|
| Vehicle between the legs | `vehicle_waits_between = true` (set on the pair) means the vehicle is **reserved** for `[outbound.blocked_from, return.blocked_until)`. Availability (§13.1) treats that whole span as busy for the vehicle. `false` means only each trip's own block counts, so the vehicle may serve other trips in between |
| Driver between the legs | Separate flag **`driver_waits_between`** (default = same as the vehicle flag, D22 Approved, Revision 6). `true` reserves the driver for the whole span; `false` means only each trip's own block counts. Drivers are never implicitly reserved |
| How the reservation is evaluated | No extra table. `MovementAvailabilityService` computes, for every paired trip pair with a non-terminal outbound or return, the reservation window `[min(blocked_from), max(blocked_until))` for the resource whose wait-flag is true. Overlap queries include those windows, excluding the pair being edited |
| Same vehicle and driver on both legs | Required when `*_waits_between = true`; validated on pairing, scheduling and every reassignment |
| One leg **cancelled** | The pairing is cleared on both trips (`paired_trip_id = null`), so the reservation window disappears. The other leg keeps its own block. The manager and the affected bookers are notified |
| One leg **rescheduled** | The span is recomputed. The extended span is validated against other trips and unavailability under the locks below. Rejected if it conflicts |
| One leg **reassigned** (vehicle or driver) | If the corresponding wait-flag is true, the same resource must be assigned to both legs in the same transaction, or the flag must be turned off first |
| Locking | Pair operations lock both trips (ascending id), then the vehicle and driver (§5.2), then re-run the span overlap check before commit |

---

## 14. Permissions and roles

### 14.1 Permissions (PROPOSED; seeded additively by `MovementPermissionSeeder`, Bazaar style, `module = 'movement'`)

| Permission | Purpose |
|---|---|
| `movement.requests.create` | Create, edit and cancel **own** trip requests |
| `movement.requests.view_all` | See every request |
| `movement.requests.review` | Approve, reject, return |
| `movement.trips.plan` | Create and edit draft trips, stops and times; assign vehicle and driver |
| `movement.trips.publish` | Schedule, publish, unpublish |
| `movement.trips.merge` | Merge and revert |
| `movement.trips.cancel` | Cancel trips |
| `movement.trips.execute` | Record departure and arrival on any trip |
| `movement.bookings.manage` | Confirm, reject or cancel anyone's booking; create manager bookings |
| `movement.vehicles.manage` | Vehicles, vehicle types, vehicle unavailability |
| `movement.drivers.manage` | Drivers, driver leave, user linking |
| `movement.drivers.view_details` | Driver names, phones and licences beyond the public count |
| `movement.locations.manage` | Saved places |
| `movement.reports.view` | Movement reports |
| `movement.driver.workspace` | Driver workspace (only for users linked to a driver record) |
| `movement.settings.manage` | Movement runtime settings: the driver self-service switch (Revision 17) |

**Authenticated-only abilities (no permission, CONFIRMED R8):**

- view the published schedule, public trip details and the seat matrix;
- view fleet and driver availability summaries;
- join a published trip;
- view and cancel own bookings (before closing time).

These are enforced by `auth` + Policies. Policies also ensure the user record is `status = active`.

**Middleware convention (PROPOSED):**

- Use `permission:` (Bazaar precedent, `routes/web.php:260`) or `can:`. Both resolve through the Gate.
- The seeder grants **super_admin all `movement.*` explicitly** (Bazaar precedent). `Gate::before` is a second safety net.
- **Never use `role:` middleware in this module.** This removes the Audit §5.2 inconsistency.

### 14.2 Role mapping

| Role | Movement responsibility | Grants |
|---|---|---|
| `movement_manager` (VERIFIED) — Movement Department Manager | Manages and approves movement operations | All `movement.*` **except `movement.requests.create` and `movement.driver.workspace`**. The manager does not create requests by default: R7 names only Relations Officers and Branch Managers. If the business wants the manager to request too, grant `movement.requests.create` per user or add it to the role (D12). Manager-created *bookings* (`source='manager'`, §7.10) are an operational tool under `movement.bookings.manage`, not request creation |
| `relations_officer` (VERIFIED) — Branch Relations Officer | Requester | `movement.requests.create` |
| `supervisor` (VERIFIED) — Branch Manager (رئيس فرع) | Requester | `movement.requests.create`. Sees **own requests only** at launch (D12 Approved) |
| `super_admin` | Full access | all `movement.*` (explicit) + Gate::before |
| `movement_driver` (**new**, D3 Approved) | Driver workspace | `movement.driver.workspace` only. Own-trip execution comes from that permission plus the driver self-service setting (D13, Revision 16 item 1); drivers never get `movement.trips.execute` |
| `executive_manager` (VERIFIED key) | Reports | `movement.reports.view` (D12 Approved) |
| `reports_viewer` | — | No movement permission (D12 Approved: reports go to `movement_manager`, `super_admin`, `executive_manager` only) |
| `transport_officer` | Superseded by `movement_manager` | Retire (D3): reassign holders, remove from sidebar, role guide and `config/execution_needs.php` (Events-owned config, coordinate) |
| `movement_editor` | No defined responsibility | Retire, or redefine as **deputy dispatcher** with `trips.plan` + `bookings.manage` (D3) |
| `movement_viewer` | Redundant (everyone can view) | Retire (D3) |
| Everyone else | Public abilities only | — |

**Retirement procedure:**

1. Do not delete role rows in the same release.
2. Phase 2 inventories holders (UNVERIFIABLE now).
3. After reassignment, a later seeder or migration removes the role only if it has zero holders.

### 14.3 Authorization matrix

Legend: ✅ allowed · own = own records only · — not allowed

| Action | Movement Manager | Relations Officer | Branch Manager (`supervisor`) | Other authenticated | Driver (linked) | Super Admin |
|---|---|---|---|---|---|---|
| View public schedule, trip details, seat matrix | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| View **aggregate** fleet availability (counts by type, capacity distribution, free-driver count) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| View individual vehicles (fleet no., plate, per-vehicle status, blocking reason) | ✅ | — | — | — | — | ✅ |
| View driver names, phones, licences | ✅ | — | — | — | own | ✅ |
| Create trip request (`movement.requests.create`) | — by default (grantable per user / D12) | ✅ | ✅ | — (grantable per user) | — | ✅ |
| Edit / submit / cancel request | all (cancel) | own | own | — | — | ✅ |
| View requests | all | own | own (+branch, D12) | — | — | ✅ |
| Approve / reject / return request | ✅ | — | — | — | — | ✅ |
| Plan route, stops, times | ✅ | — | — | — | — | ✅ |
| Assign vehicle / driver | ✅ | — | — | — | — | ✅ |
| Schedule / publish / unpublish trip | ✅ | — | — | — | — | ✅ |
| Merge / revert trips | ✅ | — | — | — | — | ✅ |
| Cancel trip | ✅ | — | — | — | — | ✅ |
| Join published trip (create booking) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Cancel booking | all | own | own | own | own | ✅ |
| Confirm / reject bookings (approval mode) | ✅ | — | — | — | — | ✅ |
| Manage vehicles, types, unavailability | ✅ | — | — | — | — | ✅ |
| Manage drivers, leave, link users | ✅ | — | — | — | — | ✅ |
| Manage saved locations | ✅ | — | — | — | — | ✅ |
| Acknowledge assignment | — | — | — | — | own trips (self-service on, D13) | — |
| Record departure / arrival, no-shows | ✅ | — | — | — | own trips (self-service on, D13) | ✅ |
| Correct a recorded time or no-show (reason) | ✅ | — | — | — | — | ✅ |
| Switch driver self-service on or off (`movement.settings.manage`, audited; Revision 17) | ✅ | — | — | — | — | ✅ |
| Movement reports | ✅ | — | — | — | — | ✅ |

There is **no branch isolation** anywhere in this matrix (CONFIRMED R5). "Own" is ownership by user, not by branch.

---

## 15. Lifecycles, notifications and audit

### 15.1 Movement request

See §8.4.

### 15.2 Approved request → fulfilment

`fulfilment_status` is derived (§8.5), so its transitions follow from data changes rather than user actions. Any regression sets `fulfilment_dropped_at` and notifies the managers.

```mermaid
stateDiagram-v2
    [*] --> not_applicable
    not_applicable --> unallocated : request approved
    unallocated --> partially_allocated : first confirmed request booking
    partially_allocated --> allocated : A_tot = R_tot (all on draft trips)
    partially_allocated --> partially_scheduled : A_tot = R_tot, some on scheduled trips
    allocated --> partially_scheduled : a serving trip reaches scheduled
    partially_scheduled --> scheduled : S_tot = R_tot
    allocated --> scheduled : all serving trips scheduled at once
    scheduled --> completed : all serving trips completed
    scheduled --> partially_scheduled : serving trip back to draft (e.g. driver removed)
    scheduled --> partially_allocated : serving trip/booking cancelled
    partially_scheduled --> partially_allocated : serving trip/booking cancelled
    allocated --> partially_allocated : serving trip/booking cancelled
    partially_allocated --> unallocated : last allocation removed
    not_applicable --> cancelled
    unallocated --> cancelled
    partially_allocated --> cancelled
    allocated --> cancelled
    partially_scheduled --> cancelled
    scheduled --> cancelled : request cancelled before departure
```

### 15.3 Trip

```mermaid
stateDiagram-v2
    [*] --> draft : manager creates (from requests or blank)
    draft --> scheduled : valid stops+times, vehicle+driver free (resources now blocked)
    scheduled --> draft : manager unschedules, or vehicle/driver removed (resources released)
    published --> draft : vehicle/driver removed (unpublished; bookings kept, owners notified)
    scheduled --> published : manager publishes (visible to all, joinable if allows_join)
    published --> scheduled : unpublish (existing bookings kept; no new joins)
    scheduled --> in_progress : departure recorded
    published --> in_progress : departure recorded
    in_progress --> completed : arrival at last stop recorded
    draft --> cancelled
    scheduled --> cancelled : reason required
    published --> cancelled : reason required (all bookings cancelled + notified)
    scheduled --> merged : merged into another trip
    published --> merged : merged into another trip
    merged --> draft : merge reverted (vehicle/driver cleared; must pass draft → scheduled validation again)
    completed --> [*]
    cancelled --> [*]
```

| Transition | Guard | Notify |
|---|---|---|
| draft → scheduled | §13.5 checks | driver (assigned); request owners of the bookings |
| scheduled → published | same checks re-run | request owners ("your trip is published") |
| any → cancelled | reason; not in_progress or completed | every active booker, driver, request owners; managers |
| vehicle/driver change | availability under lock | old and new driver; bookers (vehicle type or time change only) |
| time or stop change on scheduled/published | deadlines still met; referenced stops kept | affected bookers, driver |
| → in_progress / completed | by manager or own driver | managers (optional), request owners on completion |

### 15.4 Booking

```mermaid
stateDiagram-v2
    [*] --> confirmed : auto_confirm, inserted only after capacity check passes / request & manager bookings
    [*] --> pending : manager_approval mode (holds NO seats)
    pending --> confirmed : manager confirms (capacity re-checked in transaction under trip lock)
    pending --> pending : confirm attempt fails for capacity (stays pending)
    pending --> rejected : manager rejects (comment required)
    pending --> cancelled : owner withdraws
    confirmed --> cancelled : owner (before booking_closes_at) or manager (reason)
    confirmed --> no_show : optional, recorded at execution
    confirmed --> [*] : trip completed
```

### 15.5 Notifications (via `NotificationService::notifyUsers`, in-app; VERIFIED API)

Recipients called "managers" are resolved by `MovementNotifier` as active users holding `movement.requests.review`: candidates from the role and direct-permission queries, filtered with `hasPermissionTo()` so per-user denials win (Revision 5).

| Event | Recipients | `type` |
|---|---|---|
| Request submitted / resubmitted | managers | `movement.request.submitted` |
| Request approved / rejected / returned | requester | `movement.request.decided` |
| Request cancelled by requester | managers (+ drivers of affected trips) | `movement.request.cancelled` |
| Trip scheduled | assigned driver, owners of request bookings | `movement.trip.scheduled` |
| Trip published | owners of request bookings | `movement.trip.published` |
| User joins a trip | the booker (receipt; the one exception to the actor rule, Revision 11); managers (one notice per join; D5, Revision 10) | `movement.booking.created` |
| Booking confirmed / rejected (approval mode) | booker | `movement.booking.decided` |
| Booking cancelled by manager | booker | `movement.booking.cancelled` |
| Vehicle type changed on a scheduled or published trip (Revision 10) | active bookers | `movement.trip.vehicle_changed` |
| Published trip dropped to draft because its vehicle or driver was removed (Revision 10) | active bookers, request owners | `movement.trip.unpublished` |
| Leg reduced by the manager (Revision 10) | requester | `movement.request.leg_reduced` |
| Trips merged / reverted | bookers moved, drivers of source and target, request owners | `movement.trip.merged` |
| Trip rescheduled (time or stops) | active bookers, driver; a stop flag change only the bookers boarding or alighting at that stop (Revision 7) | `movement.trip.rescheduled` |
| Trip cancelled | active bookers, driver, request owners, managers (Revision 7) | `movement.trip.cancelled` |
| Driver assigned / changed | new driver, previous driver; draft or scheduled trips (Revision 7) | `movement.trip.driver_changed` |
| Request fulfilment dropped (Revision 7) | managers | `movement.request.fulfilment_dropped` |

- Email or SMS is **out of scope**: in-app only (D15 Approved, Revision 16 item 11).
- The licence-expiry notice is dropped (Revision 16 item 9): the Overview flags licences (D8).
- Notification text uses `resources/lang/{ar,en}/movement.php`.

### 15.6 Audit

Every state change and assignment writes `AuditLog::create([... 'module' => 'movement', 'action' => '…', 'entity_type' => Model::class, 'entity_id' => …, 'old_values' => …, 'new_values' => […, 'comment' => …]])`. This is the existing pattern; see `ActivityEvaluationsController.php:69`.

---

## 16. Screen and navigation plan

**Sidebar (PROPOSED):**

- A single "الحركة / Movement" group, rendered by a module partial included in `layouts/app.blade.php`. Each phase shows only the items that exist, each gated by its permission (Revision 4).
- It replaces the legacy transport items at `:238-240` and `$canAccessTransportSidebar` at `:63-66` (VERIFIED 2026-11-18). Those stay until B and C are retired; the replacement **completes in Phase 5** (Revision 4): the C item goes in 5A, and the vehicles/drivers items and `$canAccessTransportSidebar` go in 5B (Revision 6).
- Items are shown per ability:
  - Overview
  - Schedule
  - My bookings
  - My requests (`requests.create`)
  - Review queue (`requests.review`)
  - Trips (`trips.plan`)
  - Fleet (`vehicles.manage`)
  - Drivers (`drivers.manage`)
  - Locations (`locations.manage`, Revision 4)
  - Reports (`reports.view`)
  - My trips (driver)

General conventions for every screen:

- Bootstrap cards and tables as in Bazaar pages, RTL first.
- Tables collapse to stacked cards below the `md` breakpoint.
- Server-rendered pages, with small page JS files under `public/assets/js/pages/movement-*.js`.
- Empty states use the project's muted-text pattern. Loading spinners are shown only on the JSON availability panel.

| # | Screen | Audience / permission | Main actions | Data | Key validation | Mobile notes |
|---|---|---|---|---|---|---|
| 1 | Overview | all authenticated | Pick a time window | Aggregates only: vehicles total / operational / unavailable / free-in-window **per type**, capacity distribution per type, drivers total / free / assigned counts; manager-only panels (per-vehicle detail): today's trips, pending requests, conflicts, licences expiring | window `from < to` | KPI tiles 2-per-row |
| 2 | Fleet management | `vehicles.manage` | CRUD vehicles and types, change status (with reason), add maintenance windows | fleet no., plate, type, capacity, status, next unavailability | unique fleet/plate; capacity ≥ 1; status in set | stacked cards |
| 2b | Saved locations (Revision 4) | `locations.manage` | CRUD; paste a Google Maps link to fill latitude/longitude (`GoogleMaps::locationQuery`) | name ar/en, address, lat/lng, Maps URL, optional branch (metadata), active | lat −90..90, lng −180..180; at least one name | stacked cards |
| 3 | Driver management | `drivers.manage` | CRUD, leave windows, link/unlink user | name, phone, licence expiry, linked user, status | unique `user_id`; linked user must be active | stacked cards |
| 4 | Vehicle availability | all (summary); manager (details) | Choose window, type, minimum capacity | public: counts per type and capacity class free in the window (no fleet numbers, plates or per-vehicle status, D7); manager: per-vehicle list with blocking trip or unavailability | — | list |
| 5 | Driver availability | all (count); `drivers.view_details` (names) | Choose window | count; manager: per-driver timeline | — | list |
| 6 | New request | `requests.create` | Draft, submit; add return leg | legs; indicative availability; suggested published trips | arrival in future; pax ≥ 1; return after outbound | single-column form |
| 7 | Request review | `requests.review` | Approve, reject, return (comment), plan trip, combine legs | queue by deadline; request timeline | comment required on reject/return | accordion rows |
| 8 | Route planner | `trips.plan` | Add/reorder stops, times, anchor, assign, schedule, publish; "open in Google Maps"; embed preview | stops, computed times, section loads, conflicts panel | §13.5 publish checks | stops as vertical list; map below |
| 9 | Schedule / calendar | all | List (default), day, week, month; filters: date range, from, to, via stop, vehicle type, min free seats, time range | published trips: time, from→to, stops, type, capacity, booked, free (max-span), status | — | list view default on phones |
| 10 | Trip details | all (public part) / manager (full) | Join; view seat matrix | stops with times, vehicle **type** and seat capacity, booked/remaining seats, section loads bar, pickup×drop-off availability matrix; **no driver, booker, fleet-number or plate data** for the public | — | matrix scrolls horizontally inside its card |
| 11 | Join trip | all | Pick pickup/drop-off from allowed stops, pax, context | live seats for the chosen span | §11.4 | bottom-sheet style form |
| 12 | Booking management | own: everyone; all: `bookings.manage` | Cancel own; confirm/reject/cancel (manager) | bookings by trip/status | reason on manager cancel | cards |
| 13 | Merge | `trips.merge` | Candidates → preview → confirm with reason; revert | before/after stops, section loads, extra minutes, affected bookings | §12 | step wizard |
| 14 | Driver workspace (only while driver self-service is on; D13, Revision 16) | `driver.workspace` + linked driver | Acknowledge, view route, open in Google Maps, record departure/arrival and no-shows | own upcoming trips and stops; per stop each booking's booker name and passenger count (D9 for Phase 9); no passenger names, no contact notes | only own trips | mobile-first |
| 15 | Reports | `reports.view` | Filter, CSV export | §17.2 | date range ≤ 1 year | tables scroll |

**Calendar implementation (PROPOSED):**

- Reuse the server-rendered month-grid approach (VERIFIED in Monthly, Bazaar and Ramadan).
- Day view: rows per vehicle, columns per hour, rendered with CSS grid. Week view: 7 columns.
- No new JS calendar dependency. FullCalendar would be a new dependency and is not justified (D16 if the business wants drag-and-drop).

---

## 17. Reports and integrations

### 17.1 Integrations (narrow, one-way, no shared models)

| Integration | Approach | Label |
|---|---|---|
| Events "transport" execution need (Monthly, Ramadan, Bazaar) | **Link, do not auto-create.** The monthly-activity page shows a "Request transport" button for users with `movement.requests.create`. It opens the request form prefilled from the need JSON: `passengers_count`, `start_from`, `start_to`, `trip_direction` (`go_only` → one_way; `round_trip` → round_trip; `return_only` → one_way with the places swapped), date. The request stores `context_type='monthly_activity'`, `context_id`, `context_label`. Movement never imports Events models; Events reads the link status through a single read method `MovementRequest::forContext($type, $id)` | PROPOSED; auto-creation = DECISION REQUIRED D17 |
| `config/execution_needs.php` decision roles for `transport` | Change to `movement_manager` only when `transport_officer` is retired. This is an Events-owned config change, done with Events owners | DECISION REQUIRED D3/D17 |
| Monthly-activity edit rights for `transport_officer` / `movement_manager` (`routes/web.php:329-332,343`; `InteractsWithMonthlyActivities.php:30-31`) | Out of Movement scope. Recommend the Events owners review it; **no change in Movement phases** | DECISION REQUIRED D18 |
| Annual Agenda | None. Agenda events may appear as `context_type='agenda_event'` metadata only | PROPOSED |
| Main dashboard | Optional "upcoming trips I booked" card | Optional |
| Super-admin reports (`AdminReportsService:196,226`; `pages/admin/reports/partials/operations.blade.php:11`) | Point `vehicles` → `Movement\Vehicle::count()` (key unchanged) **in 5B**, with the old-master drop (Revision 6). A `trips` count (`Movement\Trip::count()`) stays in Phase 9. Refresh the report cache after deploy | `vehicles`: done in 5B; `trips`: **done in 9C** (`fe4b495`) |
| Reports hub (`ReportsController.php:17`) and sidebar (`layouts/app.blade.php:247`) | Repoint the card and link to `movement.reports.index`; redirect `/dashboard/reports/transport` | **Done in 9C** (`fe4b495`); the sidebar link is in the Movement group (Revision 18 item 4) |
| KPI system | Derived indicators (K1–K10) in Phase 11 (Revision 22); `MovementKpiService::summary()` is the only read point for the Evaluation dashboard. Figures stay "—" until there is real execution data | **Phase 11** (Revision 22) |
| Audit log, notifications | §15 | PROPOSED |

### 17.2 Reports (`movement.reports.view`; filters: date range, vehicle type, vehicle, driver; CSV export. No branch/context filter: D24 answered (b), Revision 22 item 2)

| Report | Calculation |
|---|---|
| Requests by status | count by `status` and month; average submit → decision time |
| Trips by date and route | trips by local date; route = first → last stop names (+ via) |
| Vehicle utilisation | Σ(`blocked_until − blocked_from`) of completed or in-progress trips ÷ available hours in range (excluding unavailability) per vehicle |
| Passenger (seat) utilisation | per trip Σ_k load[k] × running_k ÷ (seat_capacity × Σ running_k), i.e. seat-minutes used ÷ offered |
| Seat occupancy by section | load[k] / capacity per section; peak section per trip |
| Driver workload | trips, driving hours and trips per day per driver |
| Maintenance / unavailability | windows by vehicle, type and reason; hours out of service |
| Merged trips | merges, trips saved, vehicle-hours saved (estimated from source trip blocks), reverts |
| Cancelled trips / requests / bookings | counts by reason, and by actor role |

All reports read UTC data and bucket by `Asia/Amman` day. Queries are eager-loaded and paginated, and the export is streamed.

---

## 18. Migration and legacy cleanup strategy

**Rule:** no existing migration file is ever edited (protected cutoff `2026_09_10_000100_add_event_applicability_to_target_groups_table`). All changes are **new** migrations dated after today, e.g. `2026_11_…`.

### 18.0 Migration categories and rollback policy (PROPOSED)

`migrate:rollback` is **not** a general safety net. Its behaviour depends on the category of the migration:

| Category | Examples | `down()` policy | Production rollback |
|---|---|---|---|
| **1. Schema-only, no operational data** | Index additions; config-like columns; a create migration *before* go-live | Plain reversible `down()` | Allowed |
| **2. Creates an operational table** that will accumulate real records | `movement_requests`, `movement_trips`, `movement_bookings`, `movement_vehicles`, … | `down()` **refuses to run when the table has rows** (throws a `RuntimeException` naming the table) | Allowed only while empty (e.g. a failed deploy of that phase). Once records exist, fix forward |
| **3. Retains reversal/history data** | `movement_trip_merges` | Same guard as category 2 (§7.11); never rolled back once used | Never after first use |
| **4. Destructive legacy retirement** | dropping A, B, C and the old `vehicles`/`drivers` | `up()` is guarded (§18.1). `down()` recreates the **empty structure only** (§18.2) | Restores schema, never data. Data comes only from the disaster-recovery backup |
| **5. Forward-only correction** | Any schema change to a category 2/3 table after production data exists | New migration; `down()` may be a no-op or the inverse change if it is lossless | Fix forward |

Every guarded `down()` documents its behaviour in a class docblock. The phase acceptance criteria name the category of each new migration.

### 18.1 Pre-flight for every destructive release (PROPOSED)

1. Take a full **disaster-recovery database backup** and test that it restores on staging.
   - This is an operational safety measure with the normal backup retention.
   - It is **not** a business archive: no archive tables, no CSV/SQL exports kept as records, no later import of legacy data, and no application-level access to it (R2, R3).
2. Run a read-only inventory query (by the DBA) of row counts for the tables about to be dropped and, before Phase 2, the holders of the three legacy roles.
3. Each drop migration **refuses to run** if a table to be dropped contains rows, unless `config('movement.legacy.allow_drop_with_rows')` is true (env `MOVEMENT_ALLOW_LEGACY_DROP=true`) for that deploy. This is the explicit "backup verified" switch. It is read through config, not `env()`, so it still works with `config:cache`.
4. `down()` recreates the dropped tables' **empty structure** (category 4). The runbook states that data comes back only from the backup.

### 18.2 Legacy A removal (Phase 1; CONFIRMED R2)

**Code removal checklist** (all VERIFIED references):

| Area | Items |
|---|---|
| Models | `app/Models/Trip.php`, `TripSegment.php`, `TripRound.php` |
| Relations | `Vehicle::trips()` (`Vehicle.php:24-27`), `Driver::trips()` (`Driver.php:18-21`), `User::tripsCreated()` (`User.php:166-169`) |
| Controllers | `Web/Transport/TripsController.php`, `Roles/Transport/TripSegmentsController.php`, `Roles/Transport/TripRoundsController.php` |
| Routes | `routes/web.php:405-411,419-423` + `use` lines 57, 59, 60 |
| Views | `resources/views/pages/transport/trips/*` |
| Navigation | sidebar `layouts/app.blade.php:237`; officer dashboard card `roles/transport_officer/dashboard.blade.php:7-11` |
| Reports | `TransportReportsController` + `pages/reports/transport.blade.php` read only `trips`, so both are deleted. Route `role.reports.transport.index` becomes a `Route::redirect` to `/dashboard/reports/overview`, the same precedent as the retired Agenda/Monthly reports (`routes/web.php:444-446`). The hub card (`ReportsController.php:17`) and the sidebar item (`layouts/app.blade.php:247`) are removed until Phase 9 adds Movement reports |
| Admin reports | `AdminReportsService.php:18,226`: remove the `trips` key **and** `operations.blade.php:11` in the same commit. A stale cached payload with an extra key is harmless; refresh the report cache after deploy |
| Translations | `roles.transport.trips.*`, `.segments.*`, `.rounds.*`, `roles.transport_officer.actions.scheduling`, `roles.reports.transport.*`, `reports.operations.trips` (ar, en) |
| Role guide | `SiteRoleGuideController.php:84` (controller names), `config/site_role_guide.php:20` (page "الرحلات") |
| Seed data | `MovementSeeder` never touched A; it is removed for its own reasons (§18.5) |
| Docs | `docs/database-design.md:76` (`trips` row) |

**Not part of A, untouched in Phase 1:**
- `vehicles`, `drivers`;
- B (`transport_request*`) and C (`movement_days`, `movement_trips`);
- their routes and views;
- the officer dashboard (minus the one trips card);
- the Green Wheelz lang files.

**Migration** `2026_11_10_000100_drop_legacy_fleet_trip_tables` (category 4):

- `up()`:
  - check each table with `Schema::hasTable`; tables already absent are skipped, so the migration is idempotent across environments;
  - for each table that still contains rows, abort with a `RuntimeException` unless the guard flag (§18.1) is set;
  - drop `trip_rounds`, `trip_segments`, then `trips` (children first).
- FKs:
  - **inbound:** only `trip_segments.trip_id` and `trip_rounds.trip_id` (VERIFIED: no other table references `trips`);
  - **outbound** (`trips` → `drivers`, `vehicles`, `users`): dropped with the table.
- `down()`:
  - recreates the three tables' **empty structure**, identical to the original 2024 migrations, so a code rollback to the previous release finds the schema it expects;
  - **irreversible for data:** rows are never restored.
  - This is a schema-parity safety net. It does **not** retain legacy A as an archive or keep any compatibility behaviour in the new module.

### 18.3 B and C retirement (Phase 4 and Phase 5)

- **B** (`transport_request_feedback`, `transport_request_actions`, `transport_request_trips`, `transport_requests`):
  - Removed when the new request workflow goes live (end of Phase 4).
  - Code: `TransportRequestsController`, models, `roles/transport/requests/index.blade.php`, routes, officer dashboard card, lang `roles.transport.requests.*`. **Done in 4B** (Revision 5). The old URLs were redirects at `web.php:398-400` until Phase 10, which removed them (D23, Revision 19); they now return 404.
- **C** (`movement_trips`, then `movement_days`) — **5A** (Revision 6):
  - Must be dropped **before** creating the new `movement_trips` table, because of the name collision.
  - Hence the drop migration is dated before `create_movement_trips_table` in Phase 5.
  - FKs (VERIFIED): `movement_trips.movement_day_id` → `movement_days` (cascade), `movement_trips.vehicle_id` → `vehicles`, `movement_days.driver_id` → `drivers`, `movement_days.created_by` → `users`. No other table references C.
  - Code (VERIFIED 2026-11-18):
    - `Web/Transport/MovementsController`;
    - models `app/Models/MovementDay.php`, `app/Models/MovementTrip.php`;
    - views `pages/transport/movements/*`;
    - JS `pages-transport-movements-form(.min).js`;
    - routes `web.php:401-407` and the `use` line `web.php:57`;
    - sidebar item `layouts/app.blade.php:240`;
    - officer-dashboard card `roles/transport_officer/dashboard.blade.php:17-21`;
    - lang `roles.transport.movements.*`.
  - Old C URLs: no redirects; they return 404, because no persisted data links to them (Revision 6 item 14).
- **Old `vehicles`, `drivers`:** dropped last in Phase 5 (**5B**, Revision 6), after A, B and C, because every inbound FK goes away with them.
  - Code (VERIFIED 2026-11-18): `Web/Transport/VehiclesController`, `DriversController`, views, routes `web.php:386-395` and `use` lines `web.php:55-56`, `Branch::vehicles()` (`Branch.php:58-61`), lang `roles.transport.vehicles/drivers.*`, `app/Models/Vehicle.php`, `app/Models/Driver.php`, `movement:import-legacy-fleet`.
- Then remove (5B):
  - `Roles/TransportOfficer/DashboardController`, its view and route `web.php:408` (`use` line `web.php:26`);
  - the sidebar items `layouts/app.blade.php:238-239` and `$canAccessTransportSidebar` (`:63-66`).
- **Old URL redirects (PROPOSED, cheap):** `/dashboard/transport*` → `/dashboard/movement`, kept for one release. **Removed in Phase 10** (D23, Revision 19): the old URLs return 404.
- All of these are category 4 migrations with the §18.1 pre-flight.

### 18.4 One-time import of real vehicles and drivers (DECISION REQUIRED D1)

- Only if the Phase 0 inventory shows real (non-demo) rows. Demo rows are recognisable: `TRN-10x`/`BUS-x` and the 4 names from the removed `MovementSeeder`, recorded in this plan's git history.
- An idempotent artisan command copies them into `movement_vehicles` / `movement_drivers`:
  - `vehicle_no` → `fleet_number`, `plate_no` → `plate_number`.
  - **Status (safe default):** every imported vehicle gets `operational_status = pending_verification`, whatever its legacy value, because the legacy `status` was free text and was never operationally maintained. In particular, legacy `in_service` must **not** become `operational`. The legacy value is copied into `status_reason` for reference, e.g. "Imported; legacy status: in_service".
  - Imported drivers get `employment_status = pending_verification`.
  - Type and capacity are entered by the manager.
- **Mandatory manager review:** imported records appear in a "Needs verification" list. They are unassignable and counted as unavailable until the manager sets a verified status.
- It writes a mapping report. No request, day or trip data is imported (R3).
- **Command (Revision 4):** `movement:import-legacy-fleet` (`app/Console/Commands/MovementImportLegacyFleet.php`, R4 exception). `--dry-run` is the default; writing needs `--execute`. Idempotent through `legacy_source_id` (soft-deleted rows included). Skips the demo rows, legacy vehicles without `vehicle_no`, and duplicate fleet/plate numbers (reported, not imported). Production: run without `--execute` first and decide (D1).

### 18.5 Seeders

| Action | Phase |
|---|---|
| Remove the `MovementSeeder` call from `DatabaseSeeder.php:32` and delete `database/seeders/MovementSeeder.php` (VERIFIED: referenced only there; it seeds fake drivers, vehicles and C movement days). **No replacement demo seeder** is introduced. Tests create their own data | 1 |
| `MovementPermissionSeeder`: additive `updateOrCreate` of permissions; `givePermissionTo` for `movement_manager` (per §14.2, *without* `requests.create`), `relations_officer`, `supervisor`, `super_admin`; never revokes. Called from `rightDatabaseSeeder` **after** `CompleteRolePermissionSeeder`, so all roles exist first on fresh/dev installs (Revision 3). A missing role is skipped with a warning, never created. In production it is run on its own (§19 Phase 2, "Production"; Revision 3a) | 2 |
| `MovementReferenceDataSeeder`: `firstOrCreate` vehicle types by `code` (bus, minibus, van, car) with ar/en names, `size_class` and NULL `default_capacity`; never overwrites or deletes; safe in production (Revision 4). Called from `rightDatabaseSeeder` after `MovementPermissionSeeder`; in production run on its own | 3 |
| `UsersSeeder.php:70,73-75`: drop the demo `transport_officer` / `movement_editor` / `movement_viewer` users once those roles retire (D3) | 12 |
| `RolesSeeder.php:90,94-95`: stop seeding retired roles **after** holders reach zero. `movement_driver` added in Phase 2 (D3) for fresh/dev installs; production creates it with `permission:create-role`, because `RolesSeeder` is not purely additive (Revision 3a) | 2 / 12 |

### 18.6 Deployment and rollback

- Every phase ships behind its own migrations, categorised per §18.0.
- **Rollback by category:**
  - Category 1 migrations, and category 2 tables that are still empty, can be rolled back with `migrate:rollback --step`.
  - Category 2 and 3 migrations whose tables hold records **refuse**; the fix is forward.
- Destructive steps (§18.2, §18.3) are isolated in **dedicated migrations and releases**, with the pre-flight checklist. They are reversible structurally, and for data only from the backup.
- Feature flags in `config/movement.php`, added by the phase that needs them, let the public schedule and joining be switched off without any schema rollback.
- No destructive migration is executed by developers against production or a shared database; deploys follow the runbook.

---

## 19. Phased implementation roadmap

The suggested order is adjusted:
- Availability, conflict prevention **and the essential section-capacity check** move into the assignment phase (5), because the trip planner cannot assign resources or allocate request legs safely without them.
- Maps Platform becomes an optional later part (Phase 8, behind its flag), because manual planning has no external dependency.
- Notifications ship **with** each workflow phase; Phase 9 only adds the remaining items.

```mermaid
flowchart LR
  P0[0 Decisions & inventory] --> P1[1 Foundation + remove A]
  P1 --> P2[2 Permissions & roles]
  P2 --> P3[3 Fleet, drivers, locations, unavailability]
  P3 --> P4[4 Requests & approval + retire B]
  P4 --> P5[5 Trip planning, availability, section capacity, leg allocation + retire C & old masters]
  P5 --> P6[6 Publish, public joining, seat matrix]
  P6 --> P7[7 Public schedule & availability dashboard]
  P6 --> P8[8 Planner tools: merging + optional Maps Platform]
  P6 --> P9[9 Operations & reporting: driver workspace, execution, reports, integrations]
  P7 --> P9
  P8 --> P9
  P9 --> P10[10 Final cleanup: role retirement, docs]
  P9 --> P11[11 Derived indicators and deferred reports]
```

### Phase 0 — Requirements, architecture approval, inventory
- **Objective:** close the decisions that block Phases 2–5.
- **Scope:**
  - D1–D5, D14, D19, D20;
  - DBA read-only inventory (§18.1-2);
  - confirm the Google Maps budget stance (D10).
- **Phase 1 does not wait for Phase 0.** Phase 1 needs no open decision: legacy A removal is confirmed by R2, and the drop migration's row guard protects against an unexpected inventory result.
- **Files:** docs only. **DB impact:** none (read-only queries by the DBA).
- **Risks:** starting Phase 2+ before D3/D5 forces rework.
- **Acceptance:** decisions recorded in §22 with owner and date; the inventory table is attached.

### Phase 1 — Module foundation and legacy A removal
- **Objective:** establish the minimal module foundation and remove what is confirmed dead. Nothing else.
- **In scope (exhaustive):**
  1. `config/movement.php`, with **only**:
     - `timezone` (env `MOVEMENT_TIMEZONE`, default `Asia/Amman`);
     - `legacy.allow_drop_with_rows` (env `MOVEMENT_ALLOW_LEGACY_DROP`, default `false`).
  2. `app/Modules/Movement/Support/MovementTime.php`: converts local `Asia/Amman` input to UTC and UTC to local for display, and gives the UTC bounds of a local calendar day. It is the single conversion point required by §9.5, testable without a database.
  3. Remove legacy A code and references (§18.2 checklist), including the transport-report redirect.
  4. Migration `2026_11_10_000100_drop_legacy_fleet_trip_tables` (category 4, guarded, idempotent).
  5. Remove the `MovementSeeder` call and delete the seeder (§18.5).
  6. Tests (below).
- **Explicitly out of scope (later phases):**
  - `routes/movement.php` (D14) and `resources/lang/*/movement.php`;
  - the sidebar partial;
  - permissions and roles (Phase 2);
  - any model, table or service of the new module;
  - booking, capacity, scheduling or merge logic;
  - changes to B, C, `vehicles` or `drivers`;
  - demo or fake data of any kind;
  - Google Maps;
  - global timezone or user/branch deletion behaviour.
- **Files:**
  - as in §18.2;
  - `config/movement.php`, `app/Modules/Movement/Support/MovementTime.php`, the new migration;
  - `database/seeders/DatabaseSeeder.php`, `database/seeders/MovementSeeder.php` (deleted);
  - new tests.
- **DB:** the guarded drop of `trip_rounds`, `trip_segments`, `trips`. It is **not** executed against production or any shared database by the implementer.
- **Dependencies:** none. **Decisions:** none beyond R2.
- **Risks:**
  - stale admin-report cache: refresh it after deploy;
  - missed references: a test asserts the absence of the A classes and routes.
- **Security:** removes 14 unused routes guarded by inconsistent `role:` middleware.
- **Acceptance:**
  - the app boots (`php8.2 artisan route:list`);
  - no A references remain in `app/`, `routes/`, `resources/`, `config/` or `database/seeders/`;
  - the `role.reports.transport.index` name still resolves, as a redirect;
  - B and C routes are unchanged.
- **Tests** (DB-free where possible, because the suite's `RefreshDatabase` targets the default MySQL connection, §3):
  - a route-contract test: the A route names are absent, the report redirect is present, and the B and C routes are still registered;
  - `MovementTime` unit tests (UTC ⇄ Amman, midnight crossing, local-day bounds);
  - a migration test that runs `up()`/`down()` against an **isolated in-memory SQLite connection** and is skipped when `pdo_sqlite` is unavailable. It covers the guard refusing when rows exist, the drop with the flag, the idempotent re-run and the `down()` structure;
  - a test that `DatabaseSeeder` no longer references `MovementSeeder`.
- **Rollback:** code revert; the migration's `down()` restores the **empty** structure; data only from the backup (category 4).

### Phase 2 — Permissions and roles
- **Objective:** a granular permission model before any feature ships.
- **In scope (exhaustive, Revision 3):**
  1. `app/Modules/Movement/Support/MovementPermission.php`: constants for the 15 permissions in §14.1, plus a helper listing all of them.
  2. `database/seeders/MovementPermissionSeeder.php`:
     - additive `updateOrCreate` (`module = 'movement'`, `guard_name = 'web'`, `name_ar`/`name_en`);
     - `givePermissionTo` exactly per §14.2;
     - explicit super_admin grant;
     - never revokes; idempotent.
     It is appended to `rightDatabaseSeeder` after `CompleteRolePermissionSeeder`.
  3. The `movement_driver` role, added to `RolesSeeder` additively with `name_ar`/`name_en` (D3).
  4. A read-only artisan command `movement:legacy-role-holders` (`app/Console/Commands/MovementLegacyRoleHolders.php`, the approved R4 exception, Revision 3a) that lists the holders of `transport_officer`, `movement_editor` and `movement_viewer`, with counts. It writes nothing. **Deleted in Phase 10** (Revision 19): the deployment runbook pre-flight checks the holders instead.
- **Out of scope:**
  - Policies (created with their models, Phases 3–6);
  - `routes/movement.php`, the sidebar partial and the lang file (Phase 3);
  - any route, model, table or UI;
  - retiring or modifying the legacy roles (Phase 10);
  - role-guide updates (Phase 10, together with the retirements).
- **Files:** `MovementPermission.php`, `MovementPermissionSeeder.php`, `rightDatabaseSeeder.php`, `RolesSeeder.php` (add `movement_driver` only), the command, tests.
- **Default grants:** exactly §14.2. `movement_manager` does **not** receive `movement.requests.create` or `movement.driver.workspace`.
- **DB:** permission and role rows only (additive). No migrations.
- **Decisions:** D3, D12, D14, all Approved.
- **Risks:** granting too broadly. **Security:** super_admin explicitly granted; no `role:` middleware is introduced.
- **Acceptance (Revision 3):** tests assert the permission **grants** per role (`hasPermissionTo`):
  - each role holds exactly its §14.2 movement permissions;
  - a per-user grant works and a per-user denial wins (`User.php:46-55`);
  - super_admin holds every `movement.*` explicitly, and `Gate::before` also allows it;
  - re-running the seeder is idempotent and removes nothing;
  - the legacy roles are untouched;
  - the holder command performs no writes;
  - if `movement_driver` is missing, the seeder warns, skips it and does not create it (Revision 3a);
  - the production sequence below changes no existing role label or non-movement grant (Revision 3a).

  The HTTP/Policy rows of the §14.3 matrix are tested by the phase that implements each action.
- **Tests:** a DB-free constants test, plus seeder/grant feature tests run in a disposable MySQL container. **Rollback:** permissions are additive; leaving them in place is harmless.
- **Production (Revision 3a; Approved by the project owner in Revision 4).** Do **not** run `rightDatabaseSeeder` or `RolesSeeder` for this phase. After a DB backup, on staging first and then production:
  1. `php artisan permission:create-role movement_driver web` (creates the role only if it is missing; changes nothing else);
  2. `php artisan db:seed --class=MovementPermissionSeeder --force`;
  3. set the `movement_driver` labels in Access → Roles: `سائق الحركة` / `Movement Driver`. Until then the role list shows the key;
  4. `php artisan movement:legacy-role-holders` (read-only); keep the output for Phase 10. **Superseded** by `docs/movement-deployment-runbook.md` (Revision 19): the command is deleted and the runbook's pre-flight checks the holders.

### Phase 3 — Fleet, drivers, saved locations, unavailability
- **Objective:** the manager can register and maintain resources.
- **In scope (Revision 4):**
  - Tables (category 2, in FK order): `movement_vehicle_types`, `movement_locations`, `movement_vehicles` (with `home_location_id`, `legacy_source_id`), `movement_drivers` (with `legacy_source_id`), `movement_unavailabilities`.
  - Models `VehicleType`, `Vehicle`, `Driver`, `Unavailability`, `Location` with value constants; Policies for each, registered in `AuthServiceProvider::$policies`, permission-based only.
  - Screens 2 (fleet, incl. vehicle types and a status change with a required reason), 2b (saved locations), 3 (drivers, incl. link/unlink user), vehicle/driver unavailability windows, and the public fleet overview (aggregates only, D7).
  - Manager views: a "Needs verification" list for `pending_verification` records and licence flags (expired / expiring within 30 days, D8).
  - Driver↔user linking (§13.3): searchable picker of active users; no account creation.
  - Audit (`module = 'movement'`, `action = '<entity>.<event>'`) for create, update, status change, link/unlink, delete and restore.
  - `MovementReferenceDataSeeder` (§18.5, `firstOrCreate`).
  - `movement:import-legacy-fleet` (§18.4, D1).
  - `routes/movement.php` (D14, prefix `/dashboard/movement`, names `movement.`), the sidebar partial and `resources/lang/{ar,en}/movement.php` with only this phase's keys.
  - Capacity edits are unrestricted: the §13.6 trip-dependent rules arrive with trips in Phase 5.
- **Out of scope:** trips, stops, bookings, requests; `MovementAvailabilityService` and availability windows; assignment and the expired-licence block (Phase 5); removing B, C or the old `vehicles`/`drivers`; the driver workspace; Google Maps APIs; role retirement; demo data.
- **DB:** 5 new tables (additive).
- **Decisions:** D1, D6, D7, D8, D19, all Approved (D11 is **not** a blocker).
- **Risks:** duplicate plates on import. Use unique constraints and an import report. Imported records start as `pending_verification` (§18.4).
- **Security:** sensitive driver fields gated by `drivers.view_details`; no `role:` middleware.
- **Acceptance:** CRUD, uniqueness including soft-deleted rows, status-change audit entries, soft deletes and restore, no branch field on vehicles or drivers, public overview without identifiers or names.
- **Tests:**
  - migrations: up/down, `down()` refuses with rows, FK order, full-chain `migrate:fresh`;
  - Form Requests: uniqueness incl. trashed, capacity ≥ 1, status sets, `ends_at > starts_at`, exactly one of vehicle/driver;
  - HTTP/Policy rows of §14.3 implemented here (manager and super_admin allowed; relations officer, supervisor and ordinary users denied; a per-user denial wins);
  - privacy snapshot of the public overview;
  - linking (inactive or already-linked user rejected; unlink keeps history);
  - audit rows; reference seeder idempotent; import (dry run writes nothing, execute, demo skip, duplicates, re-run).
- **Migration category:** 2 (operational tables). **Rollback:** `migrate:rollback` only while the tables are empty (failed deploy). Once real fleet data exists, the guarded `down()` refuses and fixes go forward (§18.0).
- **Production (Revision 4):** after a backup, on staging then production: `php artisan migrate --force`; `php artisan db:seed --class=MovementReferenceDataSeeder --force`; `php artisan movement:import-legacy-fleet` (dry run) and decide; then the usual cache refresh (`optimize:clear`, or `route:cache`/`view:cache`).

### Phase 4 — Movement requests and approval (+ retire B)
- **Objective:** demand capture and the manager decision.
- **Release sets (Revision 5):** **4A** ships first; **4B** only after 4A is verified live.
- **4A in scope:**
  - `movement_requests`, `movement_request_legs` (category 2) per §7.6–7.7 as revised;
  - models `MovementRequest` (`STATUS_*`, `TRANSITIONS` = §8.4 exactly, `FULFILMENT_*`) and `MovementRequestLeg`; drafts only may be soft-deleted;
  - `MovementRequestWorkflow`: every §8.4 transition and guard, comments on return/reject, reason on cancel past draft, edits only in `draft`/`returned`, audit `request.<event>` + notification in one transaction, domain exception for illegal transitions; `refreshFulfilment()` limited to `not_applicable`/`unallocated`/`cancelled`;
  - `MovementRequestPolicy` (own requests for requesters, `view_all`/`review` for managers, active users, no branch isolation);
  - Form Requests (local time via `MovementTime`, future deadline, pax ≥ 1, saved active location or custom text + Maps link, round-trip rules);
  - `client_token` idempotency and the `movement-requests` limiter (D20 request part);
  - `MovementAvailabilityService::summary()` and the indicative JSON panel; `config('movement.requests.indicative_window_hours')`;
  - `MovementNotifier` and request notifications (§15.5 rows 1–3);
  - screens 6 (new/edit), 7 (review queue + timeline from `audit_logs`), my requests, details, cancel; sidebar items "My requests" and "Review queue".
- **4B in scope:** guarded category 4 drop of the four B tables (children first; `allow_drop_with_rows` flag; `down()` = empty original structure); removal of B code, routes, views, lang and the officer-dashboard card; redirects from old B URLs to `movement.requests.index` for one release (route names kept as redirects); update of the Phase 1 retirement test's B route list.
- **Out of scope:** trips, stops, bookings, allocation and the full §8.5 derivation, suggested trips, joining, the Events link (Phase 9), email/SMS, removing C or the old masters, role retirement, demo data.
- **DB:** 2 new tables (4A); drop of 4 B tables (4B, guarded, separate migration).
- **Decisions:** D2 Approved, D19 Approved, D20 request part Approved.
- **Risks:** a requester sees others' requests. Policy tests prevent it.
- **Acceptance:**
  - only `relations_officer`, `supervisor` and per-user-granted users can create;
  - the transition table is enforced;
  - comments are required where specified;
  - the full timeline appears in `audit_logs`.
- **Tests:** full status × action matrix; comment/reason rules; edit guard; authorization (incl. per-user grant/denial, super_admin, other requester's request); round-trip rules, local→UTC, midnight-crossing deadline, `travel_date` near local midnight; idempotent submit; 429 after 10 writes; notification recipients (denied and inactive managers excluded); audit rows; availability summary (status, windows, `end == start` not an overlap, no per-vehicle data); 4B drop on SQLite and MySQL, redirects, C routes unchanged; full-chain `migrate:fresh`.
- **Migration category:** 2 for the new tables; 4 for the B drop. **Rollback:** new tables only while empty; the B drop restores empty structure only.
- **Production (Revision 5, 5a):** 4A: `migrate --force`; no asset build (the project's `npm run production` is currently broken; `movement-requests.js` is served unminified through the `AssetVersion` fallback, Revision 5a); cache refresh; smoke tests. 4B (later window): DBA row counts of the four B tables, verified backup, `MOVEMENT_ALLOW_LEGACY_DROP=true` only if rows exist, `migrate --force`, `config:cache`/`route:cache`, then remove the flag.

### Phase 5 — Trip planning, availability, conflict prevention, assignment (+ retire C and old masters)
- **Status: COMPLETE in code (2026-11-30), not yet deployed.** Commits: 5A-1 `8b927f4`, 5A-2 `380f5a4`, 5A completion `2e4690d`, 5B `f406d6b`. Only 5A-1 is fully verified; see "Verification state" below.
- **Objective:** the manager turns approved requests into scheduled trips with safe resource assignment.
- **Release sets (Revision 6):**
  - **5A** = everything below except the old-master items. Review stop: 5A-1 (migrations, models, services, policy, tests; no UI, no notifications), then 5A-2 (planner UI, trip routes, notifications, sidebar "Trips").
  - **5B** = the old-master drop and its code, the admin-overview change, deletion of the import command, the transport-officer dashboard, the `/dashboard/transport*` redirects and `$canAccessTransportSidebar`. 5B starts only after D1 is confirmed by the owner.
- **Scope:**
  - Drop C, then create `movement_trips` and `movement_trip_stops`.
  - `TripSchedulingService` (timing §9.4, assign §13.5, schedule, `allocateRequestLeg()` §11.6).
  - `MovementAvailabilityService` (full, §13.4, including paired-trip reservations §13.7).
  - **`SeatCapacityService` (§11.1–11.2)**: the essential per-section capacity check. It is used here by `allocateRequestLeg()`, assignment, and seat-capacity/vehicle changes (§13.6). No request leg can be allocated to a trip without passing it.
  - Request-leg aggregate protection across trips (§11.6) and `refreshFulfilment()` (§8.5).
  - `TripPolicy` (Revision 3).
  - Route planner (screen 8) with stops, manual times, Maps URL with waypoints, embed preview.
  - Create `movement_bookings` here too (with `client_token` and `active_join_key`), but use it only for **request bookings** (`source='request'`, created as `confirmed` by the manager through `allocateRequestLeg()`), so a scheduled trip records which request legs it serves. Public joining, publishing and the seat matrix follow in Phase 6.
  - Driver/trip notifications (5A-2).
  - Drop old `vehicles` and `drivers` (5B).
- **DB:** 3 new tables (`movement_trips`, `movement_trip_stops`, `movement_bookings`), C drop (5A), old masters drop (5B).
- **Pre-flight (Revision 4):** the legacy fleet import (`movement:import-legacy-fleet --execute`) has been run, or the owner has confirmed it is not needed, before the old-master drop is deployed. **Confirmed 2026-11-30: not needed**, because the old `vehicles` and `drivers` tables are empty on production (Revisions 8, 9); the command is deleted in 5B. The 5B production pre-flight re-checks the row counts before the drop.
- **Also (Revision 4):** the §13.6 capacity-floor and reassignment rules; the expired-licence assignment block (D8); completing the sidebar replacement (§16).
- **Also (Revision 5):** the full §8.5 fulfilment derivation; cancelling an approved request's bookings and the "no serving trip `in_progress`" cancel guard; trip windows and paired reservations in `MovementAvailabilityService`. (The "suggested published trips" list moved to Phase 6, Revision 6.)
- **Also (Revision 6):**
  - Trip transitions in Phase 5 are only `draft → scheduled`, `scheduled → draft` and `draft`/`scheduled → cancelled`.
  - Deallocate and re-allocate.
  - The §13.6 rules for resource changes after assignment (blocked or flagged).
  - The licence boundary rule (§13.2), applied to `summary()` as well.
  - The admin-overview `vehicles` count (5B).
- **Decisions:** D4 Approved (buffers), D22 Approved (Revision 6), D8 Approved, D19 Approved. D10 is not needed (keyless Phase 5). D1 confirmed: import not needed (Revision 8). Final status in §22.
- **Risks:** race conditions (locks + tests); time arithmetic (unit tests); name collision (ordering of migrations, verified in CI with `migrate:fresh` on a scratch DB).
- **Security:** `trips.plan` (planning, stops, times, assignment, pairing, allocation), `trips.publish` (schedule, unschedule), `trips.cancel` (cancel) (Revision 6).
- **Acceptance:**
  - Overlapping vehicle or driver assignment is impossible (sequential **and** concurrent test).
  - Unavailable resources are never offered.
  - Invalid times block scheduling.
  - Midnight-crossing trips work.
  - No section of any trip exceeds `seat_capacity` through request allocation (the §11.3 example as an automated test).
  - Two concurrent allocations of the same leg to different trips never exceed the leg's passenger count.
  - Fulfilment moves `unallocated → partially_allocated → allocated → partially_scheduled → scheduled` correctly and regresses when a serving trip returns to `draft` or is cancelled.
- **Tests:**
  - `SeatCapacityService` unit tests (algorithm, all pickup/drop-off pairs).
  - `allocateRequestLeg()` feature tests, including the cross-trip leg aggregate.
  - HTTP/Policy tests for the §14.3 planning, assignment, scheduling and cancellation rows (Revision 3).
  - Availability unit tests (boundary: end == start is not an overlap).
  - Concurrency test using two DB connections or `DB::transaction` simulation on MySQL in CI.
  - Revision 6:
    - deallocate and re-allocate, including the concurrent case;
    - each blocked resource change (the error names the trips) and each flagged one (conflict shown, scheduling blocked);
    - licence edge cases: expiring today, expiring the day before a window that ends exactly at local midnight, no expiry date, an active driver with an expired licence;
    - the C drop (guard, flag, `down()` structure);
    - the updated Phase 1 retirement test;
    - in 5B, the admin overview loading.
- **Migration category:** 2 for the new tables; 4 for the C and old-master drops. **Rollback:** new tables only while empty; drops restore empty structure only.

- **Verification state (2026-11-30):**
  - **5A-1 (`8b927f4`): fully verified.** All 25 Movement suites passed, and the full suite matched `tests/baseline-failures.txt` with 0 new failures. Both ran in disposable MySQL 8.0 / PHP 8.3 containers on 2026-11-30.
  - **5A-2 (`380f5a4`), 5A completion (`2e4690d`) and 5B (`f406d6b`): light checks only.** These were syntax, Blade lint, reference searches, lang/route consistency, and the focused new or updated tests in one run each.
    - The full suite, the baseline comparison and the existing Movement suites were **not** run on these commits.
    - No manual browser check was done.
  - **Before deploying 5A**, run the full CLAUDE.md verification on the 5A release commit (`2e4690d`): every Movement suite plus the full suite against the baseline, 0 new failures. Repeat it on `f406d6b` (or later) **before deploying 5B**.
  - Also do a manual browser check of the planner: drag and button reordering, the anchor toggle, the move-to-trip stop filter, the confirmations, RTL and mobile layout, and the keyless map preview.
- **Moved out of Phase 5:**

  | Item | Now owned by | Recorded in |
  |---|---|---|
  | "Suggested published trips" list on the request form (§8.2) | Phase 6 | Revision 6 item 8; Phase 6 scope |
  | Vehicle-type change notice to bookers (§15.3 "vehicle/driver change") | Phase 6 | Revision 7 item 4; Phase 6 scope |
  | Publish / unpublish and the `published` transitions (§15.3) | Phase 6 | Revision 6 item 3 |
  | Manager's reduction of a leg's `passenger_count` with a reason (§11.6) | Phase 6 | Revision 6 item 8; Revision 9 item 3 |
  | Overview (screen 1, including the manager panels) and the manager details of screens 4/5 | Phase 7 | Phase 7 scope; `movement.home` points at the fleet overview until then (Revision 8) |
  | Combining requests or legs before scheduling (§12.2; screen 7 "combine legs"; §9.1 "or several") | Phase 8 | Phase 8 scope |
  | Places search and computed running times (§9.1–9.2 option 3) | Phase 8, Maps part (optional, D10) | Phase 8 scope |
  | Execution (`in_progress`, `completed`), a vehicle change once in progress (§13.6) and the `completed` fulfilment | Phase 9 (derivation listed in Phase 6 scope) | Phase 6 and Phase 9 scopes |
  | Licence-expiry notice command (§15.5, optional) | Phase 9 | Phase 9 scope |
  | Admin overview `trips` count (§17.1) | Phase 9 | §17.1 |
  | Removal of the 4B request redirects and the 5B `/dashboard/transport*` redirects; retiring `transport_officer` and its role-guide entries | Phase 10 | Phase 10 scope; D23, D3 |

- **Production — 5A** (first release; deploy commit `2e4690d`, which contains no 5B migration). Order:
  1. Take a full DB backup and verify it by restoring on staging (§18.1).
  2. C-drop pre-flight: the DBA counts the rows of `movement_days` and the legacy `movement_trips` (the one with `movement_day_id`). Set `MOVEMENT_ALLOW_LEGACY_DROP=true` only if rows exist.
  3. Optionally, the DBA runs the read-only check for old C URLs (Revision 6 item 14): `SELECT COUNT(*) FROM in_app_notifications WHERE action_url LIKE '%/dashboard/transport/movements%'`. A non-zero result reopens item 14 before deploying.
  4. `php artisan migrate --force`. This runs `2026_11_18_000100` (C drop), then `000200`–`000400` (trips, stops, bookings). No seeder is needed: the `movement.trips.*` permissions exist since Phase 2.
  5. Remove the flag if it was set. `php artisan optimize:clear`, then `config:cache`, `route:cache` and `view:cache` as usual.
  6. No asset build: `movement-trips.js` is served through the `AssetVersion` fallback, like the other Movement JS.
  7. Smoke test: the planner as a manager; "Plan trip" from an approved request; the sidebar item "Trips".
- **Production — 5B** (only after 5A is live; deploy commit `f406d6b` or later). Order:
  1. Take a full DB backup and verify it by restoring on staging.
  2. **Old-masters pre-flight (must pass before the drop; Revision 9).** The DBA runs these read-only checks:
     - **Row counts:** `SELECT COUNT(*) FROM vehicles;` and `SELECT COUNT(*) FROM drivers;`. Soft-deleted rows count too. D1 expects both to be 0.
     - **If either count is above 0:** every legacy row must have a matching Movement fleet record through `legacy_source_id`. Soft-deleted Movement rows count as matches. List the unmatched rows:
       - `SELECT v.id, v.vehicle_no, v.plate_no FROM vehicles v LEFT JOIN movement_vehicles mv ON mv.legacy_source_id = v.id WHERE mv.id IS NULL;`
       - `SELECT d.id, d.name, d.phone FROM drivers d LEFT JOIN movement_drivers md ON md.legacy_source_id = d.id WHERE md.id IS NULL;`
     - **Any unmatched row stops the deploy.** Report the rows to the owner, because D1 assumed the tables were empty. Proceed only after the owner decides.
     - Confirm that no other table references `vehicles` or `drivers`. The migration also refuses otherwise and names the keys.
     - Set `MOVEMENT_ALLOW_LEGACY_DROP=true` only if rows exist and all of them matched.
  3. `php artisan migrate --force` (`2026_11_30_000100`).
  4. Remove the flag if it was set. `php artisan optimize:clear`, then `config:cache`, `route:cache` and `view:cache`.
  5. Smoke test:
     - `/dashboard/transport` and `/dashboard/transport/vehicles` redirect to `/dashboard/movement`, which redirects to the fleet overview;
     - `/dashboard/transport/requests` still redirects to the request list;
     - the super-admin reports overview shows the Movement vehicle count;
     - the sidebar has no legacy transport items.

### Phase 6 — Publishing, public joining and seat matrix
- **Status: COMPLETE in code (2026-12-03), not yet deployed.** Commits: Revision 10 `442eff5`, 6A `333d0b3`, 6B `690ca5f` (includes Revision 11). Light checks only, plus the approved concurrency runs; see "Verification state" below.
- **Objective:** shared trips open to every authenticated user, built **on** the Phase 5 capacity foundation. Phase 6 does not introduce capacity safety for the first time.
- **Scope:**
  - `BookingService` (join, manager confirm/reject, cancel), reusing Phase 5's `SeatCapacityService` and trip locking;
  - `BookingPolicy` (Revision 3);
  - both confirmation modes with the single capacity policy (§11.1, D5);
  - duplicate/idempotency/rate-limit safeguards (§11.7);
  - publish/unpublish; join flow (screen 11); booking management (12);
  - the "suggested published trips" list on the request form (§8.2, moved from Phase 5 by Revision 6);
  - the vehicle-type change notice to bookers (§15.3 "vehicle/driver change" row; moved from Phase 5 by Revision 7 item 4);
  - the manager's reduction of a leg's `passenger_count` with a reason (§11.6; assigned by Revision 9 item 3);
  - trip details with the user-facing seat-availability matrix (10);
  - booking notifications, plus `movement.trip.vehicle_changed`, `movement.trip.unpublished` and `movement.request.leg_reduced` (Revision 10);
  - the published-trip edit rules (§15.3), the booking close time (automatic or manual), the `allows_join` control and the `joining_enabled` flag (Revision 10);
  - a minimal published-trips list until Phase 7's schedule (Revision 10 item 7).
  - *(The `completed` fulfilment derivation moved to Phase 9, and manager-created bookings were deferred to Phase 9; Revision 10.)*
- **Sub-phases (Revision 10):** 6A backend (no UI, no notifications) → review stop → 6B UI and notifications.
- **DB:** one column, `movement_trips.booking_closes_manually` (category 5, Revision 10); the bookings table exists from Phase 5. **Decisions:** D5, D9, D20 booking part, D4 booking close: all Approved (Revision 10).
- **Risks:** overselling. Trip-row lock + tests.
- **Security:** public pages expose no driver, booker, fleet-number or plate data.
- **Acceptance:**
  - 50 parallel join attempts never exceed capacity on any section;
  - pending bookings never reduce availability;
  - confirming a pending booking re-checks capacity;
  - a double submit creates one booking;
  - a second active join by the same user on the same trip is refused;
  - pickup/drop-off order and stop flags are enforced.
- **Tests:** unit (algorithm, all pairs), feature (join, cancel, manager cancel), concurrency; HTTP/Policy tests for the §14.3 schedule, join and booking rows (Revision 3).
- **Rollback:** set `MOVEMENT_JOINING_ENABLED=false` to stop new publishes and joins without a deploy, or revert the code. The one new column rolls back only while no trip has a manual close time (category 5).
- **Verification state (2026-12-03):** light checks only. All runs used disposable MySQL 8.0 / PHP 8.3 containers, each with a new database; logs in `/home/hp/movement-test-logs/phase6a-2026-12-01` and `phase6b-2026-12-03`.
  - **6A (`333d0b3`):** syntax and consistency checks, `MovementBookingServiceTest`, and the approved concurrency suite `MovementBookingConcurrencyTest` (50 parallel joins, duplicate `client_token`, one active join, confirm race, leg reduction vs allocation).
  - **Before 6B**, the six Phase 5 trip suites were run on `333d0b3` (approved exception):
    - `MovementTripSchedulingServiceTest`, `MovementTripPolicyTest`, `MovementTripResourceGuardTest`, `MovementTripNotificationTest`, `MovementPhase5CompletionTest`, `MovementTripConcurrencyTest`.
    - 8 errors, all with one cause from 5A-2: `MovementNotifier::managers()` threw when the `movement.requests.review` permission row did not exist, so the fulfilment-drop notice broke trip operations in suites that seed no permissions. Fixed in 6B: no permission row means no manager to notify.
    - After the fix, all six pass. One assertion was updated for Revision 10: the transition map in `test_only_phase_5_transitions_are_allowed`.
  - **6B (`690ca5f`):**
    - checks: `php -l`, Blade compile and lint, `node --check`, lang keys in ar and en, route names;
    - new tests: `MovementBookingHttpTest`, `MovementBookingNotificationTest`, and the forced-order leg race in `MovementBookingConcurrencyTest`;
    - re-runs: the six suites above, `MovementTripHttpTest`, `MovementRequestHttpTest` and `MovementBookingServiceTest`.
  - **Tests updated by 6B, with the reason:**
    - `MovementTripNotificationTest`: request owners' trip notices now link to the public trip page (Revision 10 item 10).
    - `MovementTripHttpTest`: the planner has 4 more write routes (publish, unpublish, booking-close, joining).
    - `MovementBookingServiceTest`: a join after booking closes now reports "booking has closed" rather than "not open" (screen 11 refusals).
  - **Not run:** the full suite, the baseline comparison, the other Movement suites, the migration suites, and the five random-order 6A concurrency tests after 6B's changes (6B adds notification writes inside the join transaction). No browser check was done.
  - **Before deploying Phase 6:** run the full CLAUDE.md verification on the 6B commit (every Movement suite, including the full concurrency suite, and the full suite against the baseline, 0 new failures). Also do a manual browser check:
    - the planner's publish and joining controls;
    - the public trip page and seat matrix, including RTL and phone width;
    - the join form's live seats;
    - My bookings and booking management;
    - the suggested-trips panel;
    - the leg reduction form.
- **Moved out of Phase 6:**

  | Item | Now owned by | Recorded in |
  |---|---|---|
  | Manager-created bookings (`source='manager'`: on-behalf and walk-in) | Phase 9 | Revision 10 item 8 |
  | The `completed` fulfilment derivation | Phase 9 | Revision 10 item 14 |
  | Full public schedule (screen 9, filters, calendar views) replacing the minimal published-trips list | Phase 7 | Revision 10 item 7 |
  | Trip links for drivers (screen 14) | Phase 9 | Revision 7 item 1; Revision 10 item 10 |
  | Passenger manifest (D9 beyond counts) | Open; Phase 9 may revisit | D9 |
- **Production — Phase 6** (deploy commit `690ca5f` or later, after Phase 5 is live). Order:
  1. Take a full DB backup and verify it by restoring on staging (§18.1).
  2. Decide the env keys before deploying. Both are optional and have defaults:
     - `MOVEMENT_BOOKING_MODE`: `auto_confirm` (default, D5) or `manager_approval`;
     - `MOVEMENT_JOINING_ENABLED`: default `true`. Set it to `false` to deploy with publishing and joining switched off, then turn it on later.
     - The close time (60 minutes) and the passenger limit per join (10) are fixed in `config/movement.php`.
  3. `php artisan migrate --force` runs `2026_12_01_000100_add_booking_closes_manually_to_movement_trips_table` (category 5, additive). No seeder is needed: `movement.trips.publish` and `movement.bookings.manage` exist since Phase 2.
  4. `php artisan optimize:clear`, then `config:cache`, `route:cache` and `view:cache`. Re-run `config:cache` after any later change to either env key.
  5. No asset build: `movement-bookings.js` and the changed `movement-requests.js` are served through `AssetVersion`, like the other Movement JS (Revision 5a item 3).
  6. Smoke test:
     - as a manager: publish a scheduled trip, then set and reset the booking close time;
     - as an ordinary user: open "Published trips", join, see the booking in "My bookings", and cancel it;
     - as a manager: open booking management;
     - on the request form: suggested trips appear for saved locations;
     - on an approved request, as a manager: reduce a leg.
  7. **Rollback:** set `MOVEMENT_JOINING_ENABLED=false` and run `config:cache`, which stops new publishes and joins without a deploy. Otherwise revert the code. The column's `down()` refuses while any trip has a manual close time.

### Phase 7 — Public schedule and availability dashboard
- **Status: COMPLETE in code (2026-12-06), not yet deployed.** Commits: Revision 12 `154543d`, Phase 7 `8c2da8c`. Light checks only; see "Verification state" below.
- **Objective:** organisation-wide visibility.
- **Scope:** screens 1, 4, 5, 9 (list/day/week/month, filters), JSON availability endpoint.
- **DB:** none (indexes from Phase 5).
- **Risks:** heavy queries. Bound by date range, eager-load stops and computed loads (one bookings query per page, grouped by trip).
- **Acceptance:** filters work in local time; mobile list view; no sensitive data leaks (HTML snapshot test asserts the absence of driver names and plates).
- **Tests:** feature tests per filter; privacy test.
- **Rollback:** code only.
- **Built (Revision 12):**
  - the Overview (screen 1) with its manager panels, at `movement.overview`, now `movement.home`'s target;
  - vehicle and driver availability (screens 4–5) at `movement.availability.vehicles` and `.drivers`;
  - the schedule (screen 9) at `movement.schedule`: list, day, week and month views, the filters, and planner status filter;
  - `movement.availability.summary` accepts a local `from`/`until` window.
  - Redirects: `/dashboard/movement/fleet-overview` → the Overview; `/dashboard/movement/published-trips` → the schedule (route names kept).
  - New read methods in `MovementAvailabilityService`: `capacityDistribution()`, `assignedDriverCount()`, `vehicleDetails()`, `driverDetails()`; `summary()` rows gained `type_id`.
  - Weeks start on Sunday (the Jordanian working week), Approved by the owner (Revision 13 item 1). Windows are capped at 31 days; the list range at 62 days and 500 trips.
- **Verification state (2026-12-06):** light checks only, in disposable MySQL 8.0 / PHP 8.3 containers; logs in `/home/hp/movement-test-logs/phase7-2026-12-03` (step 0) and `phase7-2026-12-06`.
  - **Before Phase 7 (step 0, approved exception):** the whole `MovementBookingConcurrencyTest` (the five random-order races and the forced-order leg race) on `e1c380b`: 6 tests pass.
  - **Phase 7:** `php -l`, Blade compile and lint, `node --check`, lang keys in ar and en, route names; the new `MovementScheduleHttpTest`.
  - **Existing tests updated for Revision 12 but not run:**
    - `MovementFleetHttpTest`: the fleet overview became the Overview (route and view data);
    - `MovementLegacyFleetMasterRedirectTest`: `movement.home` now opens the Overview;
    - `MovementBookingHttpTest`: the Phase 6 list became the schedule.
  - **After Phase 7 (2026-12-06, approved exception):** those three tests run on one disposable MySQL (logs `/home/hp/movement-test-logs/phase8-2026-12-06`). `MovementFleetHttpTest` and `MovementLegacyFleetMasterRedirectTest` passed. In `MovementBookingHttpTest`, one test failed: it expected the published 2030 fixture trip on the schedule's default window (today → +7 days, Revision 12 item 10). Test-side fix in `8e56d13`: the schedule requests use the fixture day, and the D7 check asserts the trip is on the page. Re-run: 38 tests pass.
  - **Not run:** the full suite, the baseline comparison and every other existing suite. No browser check.
  - **Before deploying Phase 7:** run the full CLAUDE.md verification on the Phase 7 commit (every Movement suite and the full suite against the baseline, 0 new failures). Also do a manual browser check of every view in RTL and at phone width: the day bars, week columns, month grid and "+N more", the filters, the driver timeline, and the Overview panels.
- **Moved out of Phase 7:** nothing.
- **Production — Phase 7** (deploy commit `8c2da8c` or later, after Phase 6 is live). Order:
  1. No migration, seeder or new config or env key.
  2. Deploy the code, then `php artisan optimize:clear`, then `config:cache`, `route:cache` and `view:cache`.
  3. No asset build: `movement-schedule.js` is served through `AssetVersion` (Revision 5a item 3).
  4. Smoke test:
     - `/dashboard/movement` opens the Overview;
     - `/dashboard/movement/fleet-overview` and `/dashboard/movement/published-trips` redirect;
     - as an ordinary user: the schedule's four views and the availability screens show no vehicle, plate or driver;
     - as a manager: the Overview panels and the per-vehicle and per-driver details appear.
  5. **Rollback:** code only. Revert the Phase 7 commit; no data changes.

### Phase 8 — Planner tools: consolidation, merging and Maps Platform (Revision 13: old Phases 8 + 9)
- **Status: COMPLETE in code (2026-12-07), not yet deployed. 8C (Maps) DEFERRED under D10.** Commits: Revision 14 `69e7bca`, 8A `af75f9b`, 8A follow-up with Revision 15 `e0fcd0a`, 8B `c5c388a`. Light checks plus the approved concurrency runs; see the verification lines below.
- **Built in 8A (Revision 14):**
  - `movement_trip_merges` (category 3, `down()` refuses with rows) and `TripMerge`;
  - `TripMergeService`: `candidatesFor()` (trips and request legs, ±60 min, 2 km), `preview()` (the full merge under locks, rolled back; returns stops, times, loads, conflicts, blockers, new sections needing minutes, the paired-source warning and a version), `merge()` (refused if the version changed), `revert()`, `finalTarget()`;
  - transitions `scheduled`/`published → merged` and `merged → draft`; `unschedule()` now requires `scheduled`;
  - config `movement.merge.time_tolerance_minutes` and `distance_km`;
  - the `lockTripContext` lock-order fix (`MovementLockSetChanged`, retried by `MovementTransaction`);
  - the public page of a merged trip redirects to its final target when the viewer may see it, else 404.
  - Implementation choices: only stops used by the sources' active bookings are mapped; an unmatched stop is inserted right after the last matched one; on revert an unused inserted stop is removed.
  - **Owner answers on 8A (2026-12-07, Revision 15):** (1) a revert restores the target's original section times and departure exactly (`target_timing_before`); (2) the target keeps its timing anchor, which is now stored on the trip.
- **8A follow-up (2026-12-07, approved exception, one disposable MySQL; logs `/home/hp/movement-test-logs/phase8-steps01-2026-12-07`):** `MovementTripSchedulingServiceTest` (28) and `MovementLegacyFleetTripRetirementTest` (33, including data rows), both changed in 8A, pass; `MovementTripMergeServiceTest` (14, including the exact revert and the arrive-by anchor) passes; `MovementTripMergeConcurrencyTest` (4: the two random races and two forced-order tests — a join waiting behind a merge lands on the target while one on the source is refused; a merge that exactly fills the target succeeds and the joins behind it are refused) passes. 64 tests, 830 assertions.
- **Verification state (8A):** disposable MySQL 8.0 / PHP 8.3; logs in `/home/hp/movement-test-logs/phase8a-2026-12-06`. Light checks (`php -l`, lang keys ar/en, route names); `MovementTripMergeServiceTest`; the merge race (`MovementTripMergeConcurrencyTest`); `MovementTripConcurrencyTest` and `MovementBookingConcurrencyTest` (re-run for the `lockTripContext` change). Not run: the full suite, the baseline comparison, every other suite (including `MovementTripSchedulingServiceTest`, whose transition-map assertion was updated, and `MovementLegacyFleetTripRetirementTest`, whose comments were updated).
- **Objective:** manager-controlled merges, and (optional) computed routes and place search.
- **Scope, merging part (required; old Phase 8):**
  - `movement_trip_merges` (§7.11), `TripMergeService` (candidates, preview, merge, revert; §12.1, §12.3, §12.4), screen 13, merge and revert notifications (§15.5);
  - *(planning-time consolidation, §12.2, is not built: the existing create-and-allocate flow covers it; Revision 14 item 7);*
  - the `merged` transitions of §15.3 (`scheduled`/`published → merged`, `merged → draft` on revert);
  - Revision 14: the merge config keys, the `lockTripContext` lock-order fix, the paired-source warning, the public-page redirect of a merged source.
- **Scope, Maps part (optional; old Phase 9; D10) — DEFERRED (Revision 14 item 2: D10 "no key" for now):** `RouteEstimator` (Routes API, server key), Places Autocomplete (browser key), `config/services.php` entries, the `movement.maps.platform_enabled` flag, caching on stops, error fallback to manual entry (§9.2 option 3). **If D10 is answered "no key", the Maps part is recorded as deferred and Phase 8 closes without it.** The merging part never depends on it: inserted stops use manual running times, as in Phase 5.
- **Sub-phases (Revision 13):** 8A merge backend (migration, service, transitions, tests, concurrency test) → review stop → 8B merge UI (screen 13) and notifications → review stop → 8C Maps part, only if D10 is Approved (deferred; Revision 14). Phase 8 = 8A + 8B.
- **DB:** 1 new table (`movement_trip_merges`); the Maps part needs none (the columns exist). **Dependencies:** 5, 6. **Decisions:** D4 merge part (Approved, Revision 14) for 8A–8B; D10 for 8C ("no key" for now: deferred).
- **Risks:** deadlocks (ordered locking); partial merges (single transaction); Maps cost overrun (budget cap, calls only on manager actions); key leakage (server key never rendered; referrer/IP restrictions).
- **Acceptance, merging:**
  - merge and revert round-trip restores the original bookings and stops;
  - the reverted source trip is `draft` without resources;
  - all locks are taken in the §5.2 order;
  - capacity, leg aggregates, deadlines, vehicle/driver availability and paired reservations are re-validated inside the transaction;
  - the audit trail is complete;
  - affected users are notified.
- **Acceptance, Maps:** with the flag off, nothing calls Google; with it on, a durations-filled route is persisted with `route_source='routes_api'`.
- **Tests:** merge with stop insertion, merge rejected for capacity, revert after a new booking was added to the target, a merge-vs-booking concurrency test; Maps: HTTP fake, no real calls in CI.
- **Migration category:** 3. `down()` refuses once any merge row exists (§7.11). **Rollback:** merging, only before the first merge; afterwards fix forward. Merges already performed stay recorded and reversible through the application (§12.4), not through migrations. Maps: disable the flag.
- **Built in 8B:**
  - screen 13 at `movement.trips.merge` (`TripPolicy::merge`, `movement.trips.merge`): ranked candidates, the preview (stops, times, section loads, minutes for new sections), blockers (users booked on two of the trips, named), conflicts, the paired-source warning with a required acknowledgement, a required reason, confirm (`movement.trips.merge.store`);
  - revert with a reason at `movement.trips.merges.revert`, offered while §12.4 allows it; merge history on the planner (merges into the trip, and the merge that retired it);
  - notifications inside the transaction: `movement.trip.merged` (moved bookers and request owners: new trip, departure and vehicle type, never the plate; the target's own bookers only when its times changed; target and source drivers without a link; managers) and `movement.trip.merge_reverted` (moved-back bookers, linked to the source's page; drivers; managers). The actor is never notified; a preview or a refused merge sends nothing;
  - ar/en lang (743 keys each), `movement-merge.js` through `AssetVersion`.
- **Verification state (8B, 2026-12-07):** light checks only, disposable MySQL 8.0 / PHP 8.3, logs in `/home/hp/movement-test-logs/phase8b-2026-12-07`: `php -l` (12 files), Blade compile and lint (4 views), `node --check`, lang keys (147 used, 0 missing), route names; `MovementTripMergeHttpTest` (policy, screen, preview blockers and warnings, merge and revert validation, history, CSRF) and `MovementTripMergeNotificationTest` (recipients, triggers, links, actor exclusion, no plate): 10 tests pass.
  - **Not run:** the full suite, the baseline comparison, every other suite (including `MovementTripMergeServiceTest` after 8B added the notifier calls, `MovementTripHttpTest`, whose write-route list does not include the merge routes, and `MovementTripPolicyTest`). No browser check.
  - **Before deploying Phase 8:** run the full CLAUDE.md verification on the Phase 8 commit (every Movement suite and the full suite against the baseline, 0 new failures); a manual browser check of screen 13 and the planner's merge history in RTL and at phone width.
- **Moved out of Phase 8 (owner):**

  | Item | Owner | Source |
  |---|---|---|
  | Maps part: Places Autocomplete, Routes API, `RouteEstimator`, the flag (8C) | Deferred, not dropped; returns only after D10 is approved | Revision 14 item 2 |
  | Planning-time consolidation (§12.2) | Not built: covered by the Phase 5 create-and-allocate flow | Revision 14 item 7 |
  | Revert guard "no stop of the target has been executed" (§12.4) | Phase 9 (execution) | Revision 13 item 5 |
  | Trip links for drivers in merge notices (screen 14) | Phase 9 | Revision 7 item 1; Revision 13 item 5 |
  | A merge test with manager-created bookings (`source='manager'`) | Phase 9 | Revision 13 item 5 |
  | Following the stored anchor on other stop edits | Not planned (only merge and revert follow it) | Revision 15 item 3 |
- **Production — Phase 8** (deploy commit `c5c388a` or later, after Phase 7 is live). Order:
  1. Take and verify a disaster-recovery backup (§18.1).
  2. Deploy the code, then `php artisan migrate --force`: `2026_12_06_000100_create_movement_trip_merges_table` (category 3) and `2026_12_07_000100_add_timetable_anchor_to_movement_trips_table` (category 5). No seeder: `movement.trips.merge` exists since Phase 2 (movement_manager, super_admin). Trips timed before the deploy have no anchor and count as depart-at.
  3. Config keys `movement.merge.time_tolerance_minutes` (60) and `movement.merge.distance_km` (2) are in `config/movement.php`; no env key.
  4. `php artisan optimize:clear`, then `config:cache`, `route:cache` and `view:cache`.
  5. No asset build: `movement-merge.js` is served through `AssetVersion` (Revision 5a item 3).
  6. Smoke test as a manager: a scheduled trip's planner shows "Merge trips"; screen 13 lists candidates and previews; on staging, merge and revert two test trips and check the notices. As an ordinary user, screen 13 is forbidden.
  7. **Rollback:** code first. The anchor migration's `down()` refuses once any trip has been timed after the deploy, and the merges migration's once any merge exists: after that, fix forward. Merges already made stay reversible through the application (§12.4).

### Phase 9 — Operations and reporting (Revision 13: old Phases 10 + 11)
- **Status: COMPLETE in code (2026-12-08), not yet deployed.** Commits: Revision 16 `8eb17f7`, 9A `c1954ef`, Revision 17 `b58b108`, 9B `203d142`, 9C `fe4b495`, and the closing plan commit `29babd4` (Revision 18). 9A: light checks plus the approved execution concurrency runs; 9B and 9C: light checks; then one full-suite run against the baseline (see "Verification state" below). D24 (report branch/context filter) was dropped for now and Revision 18 approved (Revision 19).
- **Objective:** driver self-service, actual times, management insight and narrow integrations.
- **Scope, operations (old Phase 10):** screen 14, acknowledgement, departure/arrival per stop (D13), manager execution controls, `in_progress`/`completed` transitions, optional `no_show`, the `completed` fulfilment derivation (moved from Phase 6), manager-created bookings (`source='manager'`, deferred from Phase 6 by Revision 10 item 8), and the §12.4 "no stop of the target has been executed" revert guard (Revision 13 item 5).
- **Scope, reporting (old Phase 11):** §17.2 reports + CSV, reports-hub card and sidebar repoint, `AdminReportsService` sources (including the admin overview `trips` count, §17.1), redirects for old report URLs, remaining notifications. *(Events link deferred, D17; licence-expiry command dropped; three §17.2 rows deferred: Revision 16 item 10.)*
- **Sub-phases (Revision 13, refined by Revision 16):**
  - **9A execution backend:** the driver self-service setting (`movement_driver_self_service`, off by default, audited, changed with `movement.trips.execute`); `TripExecutionService` (acknowledge; record departure/arrival in UTC; `in_progress`/`completed`; no-shows after the pickup stop's departure; manager corrections with a reason, audited), every driver action checking the setting; the fulfilment refresh on completion; manager-created bookings (on-behalf and walk-in) in `BookingService` under the trip lock with the seat check; the revert guard; `TripPolicy::execute`/`acknowledge`, `BookingPolicy::createForOthers`; the schedule visibility rule (Revision 16 item 5). No UI, no notifications.
  - → review stop → **9B:** driver workspace (screen 14; only while self-service is on), the manager execution panel (record and correct times, no-shows, on-behalf and walk-in bookings, booker names per stop), the switch for the setting, the Overview conflict for trips running past their planned arrival (Revision 16 item 6), driver links in notices, and the execution notifications (in-app only, D15).
  - → review stop → **9C:** the five reports (Revision 16 item 10) with CSV, the reports-hub and sidebar repoint, the admin `trips` count, remaining notifications. Reports come last because utilisation and no-show figures read the execution data.
- **DB:** none (columns exist; the setting uses the existing `settings` table). **Decisions:** D3, D9, D13, D21 (operations); D15 (reporting): all Approved (Revision 16). D17 deferred.
- **Security:** drivers see only their own trips (Policy).
- **Risks:** changed numbers in admin reports (documented).
- **Acceptance:**
  - a driver cannot read another driver's trip; execution timestamps are recorded in UTC;
  - report totals reconcile with raw counts on a seeded test DB.
- **Tests:** policy + feature tests; report calculations (utilisation, seat-minutes).
- **Rollback:** code only.

- **Built in 9A** (`c1954ef`, Revisions 16–17): the driver self-service setting (`MovementSettings`, `settings` row `movement_driver_self_service`, off when absent, audited); `TripExecutionService` (acknowledge; departures and arrivals in UTC; start and completion; no-shows; manager corrections with a reason); the `completed` fulfilment; no-shows counted as served (Revision 17 item 3); manager-created bookings (on behalf and walk-in, also on a running trip from a stop not yet departed, Revision 17 item 4); the revert guard; `movement.settings.manage` (Revision 17 item 1); the schedule visibility rule.
- **Built in 9B** (`203d142`):
  - the planner's execution panel (`movement.trips.execution.*`): record times (empty = now) and corrections with a reason (`movement.trips.execute`); no-shows and their correction; booker names and passenger counts per stop, source, and the manager-only contact note; on-behalf and walk-in bookings with an active-user booker search, and cancelling a manager booking with a reason (`movement.bookings.manage`); confirmation before starting and completing a trip;
  - screen 14 (`movement.driver.*`): only while self-service is on and the user is linked to an active driver (`TripPolicy::workspaceDriver`/`drives`, called directly so `Gate::before` never opens it while off): own upcoming and running trips, acknowledge, record now, no-shows, Google Maps links, booker names and counts (D9), no contact note; 403 and no sidebar item when off;
  - settings screen (`movement.settings.*`, `movement.settings.manage`): the switch, audited, with its recent changes;
  - trip list status filter with in progress and completed; booking management "manager" source filter; Overview conflict for running trips past their planned arrival (Revision 16 item 6);
  - notifications (§15.3, in-app, D15): `movement.trip.started` (managers) and `movement.trip.completed` (managers and request owners); never the actor. Driver notices, merge notices included, link to screen 14 while self-service is on, else no link;
  - ar/en lang, `movement-execution.js` through `AssetVersion`.
- **Built in 9C** (`fe4b495`): `MovementReportService` and `MovementReportController` (`movement.reports.*`, `movement.reports.view`, D12), the five reports of Revision 16 item 10 with the definitions of Revision 18 item 2; filters (local date range ≤ 366 days, default the last 30 days; vehicle type; vehicle and driver for those allowed to see them); local-day bucketing; paged tables with totals; streamed CSV (UTF-8 with BOM); the reports-hub card, the Movement "Reports" sidebar item, `/dashboard/reports/transport` → `/dashboard/movement/reports`; the admin overview `trips` count. Stale tests updated for 9C: the transport redirect target and the admin overview keys.
- **Verification state (2026-12-08):** disposable MySQL 8.0 / PHP 8.3, logs in `/home/hp/movement-test-logs/phase9-2026-12-08` (step 0, 9B, 9C) and `/home/hp/movement-test-logs/phase9a-2026-12-08` (9A):
  - 9B: `php -l` (22 files), Blade compile and lint, `node --check`, lang keys and route names; `MovementTripExecutionHttpTest` (12 tests: panel, writes, validation, workspace on and off, settings permission and audit, notification recipients and links, filters, Overview conflict, CSRF);
  - 9C: `php -l` (15 files), Blade lint, lang keys and route names; `MovementReportsTest` (11 tests: each report against raw rows, filters and validation, CSV, permission, D7, contact note, hub card, redirect, admin trips count) and the two updated legacy tests;
  - full suite, once, on `fe4b495` (798 s, 747 tests): 142 failing against 135 in `tests/baseline-failures.txt`; **7 new failures, all stale tests or test harness**, fixed in the closing commit: `MovementPermissionTest` (2, `movement.settings.manage`, Revision 17 item 1), `MovementTripHttpTest::test_trip_writes_are_csrf_protected` (the six 9B execution writes), and 4 `MovementTripExecutionConcurrencyTest` tests (the worker process, without an `.env`, used the file cache and read a permission cache left by an earlier test's database; the worker now resets the permission cache on boot). Re-run of the affected suites (`MovementBookingConcurrencyTest`, `MovementTripMergeConcurrencyTest`, `MovementTripExecutionConcurrencyTest`, `MovementTripHttpTest`, `MovementPermissionTest`): 27 tests pass. Newly passing: none. The full suite was not re-run after the fix.
  - **Not verified:** no browser check (RTL, phone width, the confirm dialogs, the panel and screen 14 on a phone).
- **Production — Phase 9** (deploy commit `fe4b495` or later, after Phase 8 is live). Order:
  1. Take and verify a disaster-recovery backup (§18.1).
  2. Deploy the code. **No migration** (Phase 9 adds no table or column; the setting uses the existing `settings` table).
  3. `php artisan db:seed --class=MovementPermissionSeeder --force`: adds `movement.settings.manage` and grants it to `movement_manager` and `super_admin` (idempotent, additive).
  4. `php artisan optimize:clear` (this also clears the permission cache; `php artisan permission:cache-reset` does it alone), then `config:cache`, `route:cache` and `view:cache`. No admin report cache refresh is needed: the overview with the new `trips` count is computed live (only the relations section is cached), and the view tolerates a payload without `trips`.
  5. Driver self-service stays **off**: no `movement_driver_self_service` row means off. Do not create the row on deploy; a manager turns it on from Movement settings when drivers are ready (linked user accounts with `movement_driver`).
  6. No asset build: `movement-execution.js` is served through `AssetVersion` (Revision 5a item 3).
  7. Smoke test as a manager: the planner's execution panel on a scheduled trip (do not start a real trip); Movement settings shows "off"; each report opens and exports CSV; `/dashboard/reports/transport` opens the Movement reports. As an executive manager: reports open with "type #n" and "Driver #n". As a driver with self-service off: "My trips" is absent and `/dashboard/movement/driver` is forbidden.
  8. **Rollback:** code only. The permission row may stay. A `settings` row created by the switch is harmless to older code.

### Phase 10 — Final cleanup: role retirement, documentation (Revision 13: old Phase 12, unchanged)
- **Status: COMPLETE in code (2026-12-08), not yet deployed.** Commits: Revision 19 `318f87d`, Phase 10 `f6be08f`. Scope as in Revision 19 item 6, which supersedes the D3 timing below: every legacy redirect and temporary route name removed (old URLs return 404); the three legacy roles retired directly by `MovementRetireLegacyRolesSeeder` (idempotent; refuses while any user holds one); every code reference to them and `MovementLegacyRoleHolders` removed; `app/Modules/Movement/README.md` and `docs/movement-deployment-runbook.md` written; `docs/database-design.md` §7 updated; the audit and proposal docs marked historical. Verified by light checks, focused tests (404s, retirement twice, Movement roles intact) and one full-suite run against the baseline, all in disposable containers.
- **Why separate and last:** it is destructive and depends on time after deploy (role holders at zero, D3; legacy redirect timing, D23).
- **Scope:**
  - retire `transport_officer`, `movement_editor`, `movement_viewer` once holders = 0 (D3);
  - update `config/site_role_guide.php` and `SiteRoleGuideController.php:70-75,84,97`, `directory/users.blade.php:24-25`, `UsersSeeder` demo users;
  - remove the temporary redirects: the 4B redirects of the old B URLs and their temporary route names (`role.transport.requests.index`, `role.transport.requests.process`, `role.transport.requests.feedback`), plus any later legacy redirects. Timing follows D23 (Revision 5a);
  - write the module `README.md`;
  - update `docs/database-design.md` §7;
  - mark the audit and proposal docs as historical.
- **Acceptance:** no references to retired roles in code; docs updated; full test suite green.

### Required vs optional

| Required | Optional / future |
|---|---|
| Phases 0–7; Phase 8 merging part; Phase 9 (execution, five reports; driver workspace behind the self-service setting, Revision 16); Phase 10 | Everything in the Deferred backlog (after §22): Phase 8 Maps part (D10), breakdown reassignment, Events link (D17), three §17.2 reports, passenger manifest, email/SMS, KPI module, request feedback ratings, odometer/fuel/insurance tracking, recurring trips. FullCalendar (D16) is declined, not deferred |

---

### Phase 11 — Derived performance indicators and the deferred reports (Revision 22)
- **Status: verified on the owner's test database (2026-12-14).** The full suite ran on `orbit_testing` (809 tests). Docker is not installed on the development machine, so this is not the disposable container that CLAUDE.md "Test runs" requires; the deviation is recorded here, as the owner instructed. Two of the three Phase 11 tests passed at once. The third (`test_indicators_are_null_on_an_empty_range_and_the_page_needs_the_permission`) expected K5 to be null on an empty range. That expectation contradicted §17.1: an indicator is null only when its denominator is zero, and K5's denominator (the active vehicles' available hours) is not zero. The test now asserts that K5 equals the vehicle report's utilisation total, which is 0; the code did not change. After the fix, `MovementReportsTest` passed 15/15 on `orbit_testing`. No Movement test is among the full suite's new failures. History: built in code 2026-12-13 and left unverified at the owner's request (finish the release first, test in parallel with staging).
- **Built:** `MovementKpiService` (K1–K10; K3–K6 and K10 read from the report totals, K7 shares `MovementReportService::decisionHours()` with the requests report); the `requests`, `unavailability` and `merges` reports in `MovementReportService`; the indicators page `movement.reports.show` with `report=kpi` (one row per indicator, same filters, view and CSV); `movement.kpi.on_time_tolerance_minutes`; ar/en lang.
- **Objective:** measure the service from the data it already records (owner decision Q2: no new manual input), and give the Evaluation dashboard one read point.
- **In scope:**
  - `Services/MovementKpiService.php` with `summary(array $filters)`: indicators K1–K10 exactly as defined in Revision 22 item 1, with the 9C filters (local date range ≤ 366 days, vehicle type). Shared calculations with `MovementReportService` live in one place;
  - config key `movement.kpi.on_time_tolerance_minutes` (default 10), the only new key;
  - an indicators page in the Movement reports with CSV (`movement.reports.view`);
  - the three deferred §17.2 reports (requests by status, with the average submit → decision time; maintenance/unavailability; merged trips), each with CSV and the 9C filters (Revision 22 item 3). Requests have no vehicle or driver, so the requests report ignores the vehicle and driver filters, as the 9C cancellations report does;
  - ar/en lang for the new pages; the reports-index links.
- **Out of scope:** any table or column; any new permission; a branch or context filter (D24 (b)); the Evaluation dashboard tab (built on the release branch, outside this plan); any manual rating or feedback input; email/SMS.
- **DB:** none. **Decisions:** D7, D12, D21, D24: all Approved.
- **Security:** `movement.reports.view` on every page and export; aggregates only on the indicators page (D7); vehicles and drivers in the three reports follow the 9C D7 rules.
- **Acceptance:**
  - each indicator and each new report reconciles with raw rows on a seeded test DB;
  - an empty range gives "—" (null), never a division by zero;
  - the pages and exports refuse users without `movement.reports.view`.
- **Tests:** `MovementKpiTest` and additions to `MovementReportsTest`, in disposable containers; then one full-suite run against the baseline.
- **Production:** code only; no migration and no seeder. `php artisan optimize:clear`, then `config:cache`, `route:cache` and `view:cache`.
- **Rollback:** code only.

## 20. Risks and mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Overselling seats under concurrency | Passengers left behind | Trip-row `lockForUpdate` for all booking, stop, allocation and capacity writes from Phase 5 onward; concurrency tests (§11.5) |
| Double-booking a vehicle or driver | Operational failure | Vehicle/driver row locks + overlap re-check in the same transaction (§13.5); publish-time re-validation |
| Timezone errors (UTC app, Jordan users) | Wrong times, wrong-day filters | `MovementTime` single conversion point; full datetimes; midnight tests |
| Hard-deleted users or branches (app-wide) | History loss | Module FKs `restrictOnDelete` on ownership (D19); app-wide soft deletes are a separate decision (D11) |
| Dropping tables that hold data | Data loss | Inventory, verified disaster-recovery backup (not an archive), row guard flag, empty-structure `down()` (§18.0–18.1) |
| Routine `migrate:rollback` deleting operational records | Data loss | Category 2/3 `down()` guards refuse when rows exist; forward-only corrections (§18.0) |
| Over-allocating a request leg across several trips | Too many seats held for one request | Leg-row lock + aggregate re-check in the allocation transaction (§11.6) |
| Duplicate or repeated bookings | Inflated loads, user confusion | `client_token`, `active_join_key`, trip lock, rate limiter (§11.7) |
| Deadlocks between merge, allocation and booking | Failed operations | Global lock order (§5.2) + one automatic retry |
| `movement_trips` name collision | Failed deploy | C drop migration ordered before the create; `migrate:fresh` in CI |
| Retiring roles that real users hold | Lost access | Holder report; reassign first; delete roles only at zero holders |
| Google Maps cost or key leak | Budget, security | No-key Phase 5; optional Phase 8 Maps part with budget cap, restricted keys, server-only key |
| Public pages leaking personal data | Privacy | Separate public view models/partials; privacy snapshot tests |
| Events coupling creep | Maintenance cost | No Movement → Events imports; one read method for Events; no automatic workflows (D17) |
| Merge complexity | Bugs | Single-transaction service, ordered locks, stored `booking_map`, revert tests |
| Scope creep (fuel, maintenance logs) | Delay | Explicitly optional (§19) |

---

## 21. Acceptance criteria (module level)

1. Legacy A is gone: no code, routes, views, lang, seeds or tables. B and C are replaced and removed after guarded, backed-up drops.
2. All module code lives under `app/Modules/Movement`, plus its routes file, views, lang, assets, config, migrations and seeders.
3. There is no branch isolation anywhere in the module. Branch and context are stored as metadata only.
4. Only permission-based checks are used; no `role:` middleware. The §14.3 matrix passes automated tests, including super_admin.
5. A relations officer or branch manager (`supervisor`) can submit a one-way or round-trip request. The manager can approve, reject (comment) or return (comment). Every transition is audited and notified.
6. The manager can plan a trip with ordered stops, computed times from an arrival deadline, and an assigned free vehicle and driver. Overlaps and unavailable resources are rejected, including under concurrent attempts.
7. Published trips appear in the shared schedule for every authenticated user, with the per-section seat matrix and no sensitive data.
8. Any authenticated user can join a published trip between valid stops in route order. No section ever exceeds capacity (verified by the §11.3 test and a concurrency test). Only `confirmed` and `no_show` bookings consume seats.
8a. No request leg is ever allocated beyond its passenger count, even when several trips serve it concurrently. `fulfilment_status` distinguishes allocated from scheduled (§8.5).
9. The manager can merge compatible trips with a preview and a reason, and revert. Bookings, stops, resources, audit and notifications stay consistent.
10. Times are entered and displayed in Asia/Amman, stored as UTC, and trips crossing midnight work.
11. The reports in §17.2 are available with CSV export, and admin reports keep their keys.
12. No historical migration was modified, and `DatabaseSeeder` creates no fake movement data.
13. Ordinary users never see fleet numbers, plates, per-vehicle status or driver personal data (D7 default).
14. Every new migration is categorised (§18.0); operational-table `down()` methods refuse when rows exist.

---

## 22. Remaining business decisions

Decisions marked **Approved** may be implemented. All others are **open (DECISION REQUIRED)**; their recommendations are proposals, **not** approvals. None of the open ones blocks Phases 1–8. The owner confirmed D1 on 2026-11-30 (Revision 8), so Phase 5, including 5B, is complete in code. Phase 6 is complete in code (2026-12-03), and Phase 7 (2026-12-06). Revision 13 (2026-12-06) merged the old Phases 8–12 into Phases 8–10; the notes and the "Blocks" column below use the new numbers (old 9 → 8, 10 and 11 → 9, 12 → 10).

**Final status of every decision (2026-12-08, Phase 10 complete):** Approved and implemented: D1, D2, D3, D4, D5, D6, D7, D8, D9 (Phases 6 and 9), D12, D13, D14, D15, D16, D19, D20, D21, D22, D23. "No key" for now: D10 (Maps part deferred). Dropped for now: D24 (deferred backlog). Open, outside the built scope: D11 (application-wide, not Movement), D17 (Events link, deferred), D18 (Events owners). No open decision blocks deployment.

**Phase 9 decisions, final status (2026-12-08, Revisions 16–18):** D9 (Phase 9 part), D13 (runtime setting, off by default), D15 (in-app only) and D21 (keep counted) Approved and implemented; Revision 17 (the `movement.settings.manage` switch, no-shows counted as served, walk-ins on a running trip from a stop not yet departed) is implemented. D17 open: the Events link stays deferred. D24 (the §17.2 branch/context report filter) dropped for now (Revision 19 item 1); Revision 18 approved (Revision 19 items 2–4). Phase 9 is complete in code (2026-12-08). **Phase 10 (Revision 19):** D23 Approved (remove every legacy redirect now); D3's retirement is done directly, in one release.

**Phase 8 decisions, final status (2026-12-07):** D4 merge part Approved (Revision 14) and implemented: ±60 min and 2 km in `config('movement.merge')`. D10 "no key" for now: the Maps part (8C) is deferred, not dropped. Revisions 14 and 15 (exact revert times; the stored timing anchor) are implemented. Phase 8 is complete in code (2026-12-07).

**Phase 7 decisions, final status (2026-12-06):** D16 Approved (Revision 12) and implemented: server-rendered day, week and month grids, no calendar library. D7 applies to every public Phase 7 view. Revision 12's answers and clarifications are implemented; weeks start on Sunday, Approved by the owner (Revision 13 item 1).

**Phase 6 decisions, final status (2026-12-03):**
- **D4 booking close:** Approved (Revision 10) and implemented: automatic at publish and retime (departure − 60 min), manual value kept and resettable (`booking_closes_manually`).
- **D5:** Approved and implemented: `auto_confirm` by default, `manager_approval` switchable through `MOVEMENT_BOOKING_MODE`.
- **D9:** Approved for Phase 6 and implemented: counts only. A manifest stays open (Phase 9 may revisit).
- **D20 booking part:** Approved and implemented: 10 passengers per join, one active join per user per trip, `movement-bookings` limiter on join and own cancel.
- Revision 11 (booker receipt; who may open a non-published trip page): Approved and implemented.

**Phase 5 decisions, final status (2026-11-30):**
- **D1:** Approved (2026-11-10). Confirmed 2026-11-30: the import is not needed because the old `vehicles` and `drivers` tables are empty on production; the command is deleted (Revisions 8 and 9). The 5B pre-flight re-checks this before the drop.
- **D4:** buffers Approved and implemented. The booking close time was approved for Phase 6 (Revision 10) and the merge tolerance and distance for Phase 8 (Revision 14).
- **D8:** Approved; the expired-licence block is implemented.
- **D10:** not needed in Phase 5 (keyless); open for the Phase 8 Maps part only.
- **D19:** Approved; applied to the Phase 5 tables.
- **D22:** Approved and implemented.

| ID | Decision | Recommendation (not approved) | Status | Blocks |
|---|---|---|---|---|
| D1 | Do real vehicle/driver rows exist that must be imported? | **Decision:** build and test the one-time import command (§18.4); never run it against a real database during development. Inventory result: unknown, so production runs `--dry-run` first and the owner decides (Revision 4) | **Approved**: project owner, 2026-11-10. **Confirmed** 2026-11-30: import not needed, the old `vehicles` and `drivers` tables are empty on production (Revisions 8, 9) | Phase 3 (import only); 5B (done) |
| D2 | Second approval stage (e.g. Programs Manager)? | **Decision: no.** The Movement Manager is the only approver (R15); no `pending_secondary_approval` and no config flag | **Approved**: project owner, 2026-11-11 | Phase 4 |
| D3 | Retire `transport_officer`, `movement_editor`, `movement_viewer`? Create `movement_driver`? | **Decision:** create `movement_driver` (grants `movement.driver.workspace` only for now). Retire the three legacy roles in Phase 10 per the §14.2 retirement procedure; they are neither deleted nor de-seeded before that | **Approved**: project owner, 2026-11-10. **Done** in Phase 10, directly in one release (Revision 19 item 6) | Phase 2 (roles), Phase 10 (retirement) |
| D4 | Default buffers (pre/post trip, excess running %, dwell), merge time tolerance and distance threshold, booking close time | **Buffers decided:** pre-trip 15 min, post-trip 15 min, excess running 15 %, dwell 5 min (`config('movement.buffers')`). **Booking close decided:** 60 min before departure, automatic unless set manually (Revision 10). **Merge decided:** ±60 min and 2 km, config defaults (Revision 14) | **Approved**: buffers (2026-11-18), booking close (2026-12-01), merge part (2026-12-06, Revision 14) | Phase 5 (buffers), Phase 6 (close), Phase 8 (merge) |
| D5 | Joining a published trip: instant confirmation or manager approval? | **Decision:** `auto_confirm` by default; `manager_approval` built and switchable by config; managers notified once per join. Either way pending bookings never hold seats (§11.1) | **Approved**: project owner, 2026-12-01 (Revision 10) | Phase 6 |
| D6 | Vehicle size classes; vehicle home location | **Decision:** `size_class` ∈ `small`/`medium`/`large`; optional `home_location_id` on vehicles (FK `movement_locations`, nullOnDelete) | **Approved**: project owner, 2026-11-10 | Phase 3 |
| D7 | May ordinary users see **individual** fleet identifiers (fleet number, plate) or per-vehicle status? | **Decision: no.** Ordinary users never see `fleet_number`, `plate_number`, per-vehicle status or any driver personal data; they see types, capacities and aggregate counts only (§13.2) | **Approved**: project owner, 2026-11-10 | Phase 3/7 |
| D8 | Track licence number, category and expiry, and block expired licences? | **Decision:** track `licence_number` (nullable unique), `licence_category`, `licence_expires_on`. Phase 3 stores, displays and flags "expired / expiring within 30 days" in manager views; blocking assignment of expired licences is enforced in Phase 5 (§13.2) | **Approved**: project owner, 2026-11-10 | Phase 3 (tracking), Phase 5 (block) |
| D9 | Passenger names / manifest per booking? | **Decision for Phase 6:** counts only, no names. **Phase 9:** the driver workspace shows each booking's booker name and passenger count per stop, only while driver self-service is on; the manager's execution panel shows booker names per stop; no individual passenger names anywhere; counts only everywhere else | **Approved for Phase 6**: project owner, 2026-12-01 (Revision 10). **Approved for Phase 9**: project owner, 2026-12-08 (Revision 16 item 3). A passenger manifest stays in the Deferred backlog | Phase 6, Phase 9 |
| D10 | Approve Google Maps Platform billing and key ownership? | Start keyless (Phase 5); decide Phase 8's Maps part after 1–2 months. Clarified (Revision 6): Phase 5 uses no key, so D10 concerns the Phase 8 Maps part only. If the answer is "no key", the Maps part is deferred and Phase 8 ships without it (Revision 13) | **"No key" for now** (2026-12-06, Revision 14): 8C deferred, not dropped; manual entry stays. Reopened only by a new approval | Phase 8, Maps part only (8C) |
| D11 | **Application-wide** soft deletes for `users` and `branches` (Audit T-01/T-02)? | Recommended as a separate, cross-cutting application change outside the Movement module | Open | **No Movement phase** (independent of D19) |
| D12 | Can branch managers see requests originating from their branch (read-only)? Should the movement manager also be a requester? Who gets `movement.reports.view` (reports_viewer, executive_manager)? | **Decision:** `supervisor` sees own requests only at launch. `movement_manager` does **not** get `movement.requests.create`. `movement.reports.view` goes to `movement_manager`, `super_admin` and `executive_manager` (role key VERIFIED); `reports_viewer` gets none | **Approved**: project owner, 2026-11-10 | Phase 2 |
| D13 | May drivers record departure/arrival (and no-shows) themselves? | **Decision:** a runtime setting, driver self-service, **off by default**, switched by users with `movement.settings.manage` (audited; Revision 17) and stored in `settings` (`movement_driver_self_service`). On: linked drivers act on their own trips only. Off: managers record everything, driver routes refuse. Managers correct anything with a reason in both modes | **Approved**: project owner, 2026-12-08 (Revision 16 item 1) | Phase 9 |
| D14 | Module route file `routes/movement.php` vs a block in `web.php` | **Decision:** a separate `routes/movement.php`, required from `routes/web.php` inside the existing auth group. Created in Phase 3 with the first module route (Revision 3) | **Approved**: project owner, 2026-11-10 | Phase 3 |
| D15 | Email/SMS notifications? | **Decision:** in-app only | **Approved**: project owner, 2026-12-08 (Revision 16 item 11) | Phase 9 |
| D16 | Interactive calendar library (drag & drop)? | **Decision:** no library; server-rendered day, week and month grids | **Approved**: project owner, 2026-12-06 (Revision 12) | Phase 7 |
| D17 | Should an Events transport need create a Movement request automatically? | **No**: prefilled "Request transport" link only | Open. The link is **deferred out of Phase 9** (Revision 16 item 8; Deferred backlog) | Deferred backlog |
| D18 | Keep monthly-activity edit rights for movement roles? | Events owners to review; out of Movement scope | Open. `transport_officer` left the monthly-activity role lists with its retirement (Revision 19 item 6); the `movement_manager` rights are unchanged | — |
| D19 | **Movement module** FK/deletion policy: `restrictOnDelete` for ownership FKs (requester, booker) vs `nullOnDelete` | **Decision:** ownership FKs `restrictOnDelete`; actor columns (`created_by`, `status_changed_by`, …) `nullOnDelete`; catalogue tables (vehicle types, vehicles, drivers, locations) soft-delete (§7.12) | **Approved**: project owner, 2026-11-10 | Phase 3 |
| D20 | Booking and request limits: max passengers per join booking, one active join booking per user per trip, rate limit | **Request part decided:** `client_token` idempotency and limiter `movement-requests` (10 writes/min per user) on request create/update/submit/resubmit/cancel. **Booking part decided:** 10 passengers per join; one active join per user per trip; `movement-bookings` limiter, 10 writes/min per user, on join and cancel | **Approved**: request part 2026-11-11; booking part 2026-12-01 (Revision 10) | Phase 4 (requests), Phase 6 (bookings) |
| D21 | No-show seats: keep counted for the whole span, or release them for later sections? | **Decision:** keep counted for the whole span | **Approved**: project owner, 2026-12-08 (Revision 16 item 2) | Phase 9 |
| D22 | Paired trips: should the driver wait with the vehicle by default (`driver_waits_between`)? | **Decision:** yes. `driver_waits_between` defaults to the pair's `vehicle_waits_between`; the manager can change it per pair (§13.7) | **Approved**: project owner, 2026-11-18 | Phase 5 |
| D23 | Legacy redirects (old B URLs → `movement.requests.index`, plus any later legacy redirects): keep them until old `in_app_notifications` rows that link to legacy URLs are purged, or remove them on a fixed date? | **Decision:** remove them all in Phase 10; no production notice links to a legacy URL (the deployment pre-flight checks it) | **Approved**: project owner, 2026-12-08 (Revision 19 item 5). **Done** in Phase 10 | Phase 10 |
| D24 | What does the §17.2 "branch/context metadata" report filter mean, given that trips have no branch (R5)? | (a) trip reports: trips with at least one counting booking of that branch/context; cancellations: the request and booking rows of that branch/context; or (b) remove the filter | **Approved (b): no branch/context filter**: project owner, 2026-12-13 (Revision 22 item 2; earlier dropped for now, Revision 19 item 1) | — |

---

## 23. Deferred backlog (Revision 16 item 12)

Every item deferred so far that has no phase (the three deferred reports confirmed by Revision 17 item 2). **None of them is part of Phase 10** or of any phase until the owner assigns it; each returns only through a new revision.

| Item | Plan reference | Why deferred | Waits on |
|---|---|---|---|
| Google Maps Platform part (8C): Routes API running times, Places Autocomplete, `RouteEstimator`, the `movement.maps.platform_enabled` flag | §9.1–9.3, Phase 8 | No billing key approved; manual running times work | D10 (currently "no key") |
| Breakdown reassignment: changing the vehicle (or driver) of an `in_progress` trip with a reason | §13.6 "Vehicle reassigned" row | In-progress trips stay non-editable; needs its own locking, audit and notice design | A new owner decision (no D-number yet) |
| Events "Request transport" link and `MovementRequest::forContext()` | §17.1 | Touches Events code; not needed for Movement operations | D17 |
| Passenger manifest (`movement_booking_passengers`, individual passenger names) | §7.10, D9 | Counts and booker names cover Phase 9 | D9 (manifest part) |
| Email or SMS notifications | §15.5 | No existing channel; in-app only | D15 (Approved in-app only; reopening needs a new decision) |
| Releasing no-show seats for later sections | §11.1, §13.6 | Keep counted for now | D21 (revisit with execution data) |
| Main dashboard "upcoming trips I booked" card | §17.1 | Optional | An owner request (no D-number) |
| Request feedback ratings; odometer, fuel and insurance tracking; recurring trips | §19 "Required vs optional" | Optional scope; risk of scope creep (§20) | An owner request (no D-number) |
| Application-wide soft deletes for `users` and `branches` | D11 | Cross-cutting, outside the Movement module | D11 |
| Monthly-activity edit rights for movement roles | §17.1, D18 | Events-owned | D18 (Events owners) |
