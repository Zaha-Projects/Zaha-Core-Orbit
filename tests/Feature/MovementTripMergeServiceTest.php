<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\TripMergeService;
use Database\Seeders\rightDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MovementTripFixtures;
use Tests\TestCase;

/**
 * Phase 8A (plan §7.11, §12.1, §12.3, §12.4, §15.3; Revisions 13–14): TripMergeService candidates, preview, merge
 * and revert; the merged transitions; the paired-source warning; the refusals (same user on two trips, seats,
 * busy resources, deadlines, a changed trip); the public-page redirect of a merged trip.
 * Database test — run only against a disposable database.
 *
 * Timing used throughout: sections of 30 free-flow minutes run 35 minutes (excess 15 %), dwell 5 minutes. A trip
 * A → B → C departing 08:00 reaches B at 08:35, leaves 08:40 and reaches C at 09:15.
 */
class MovementTripMergeServiceTest extends TestCase
{
    use RefreshDatabase;
    use MovementTripFixtures;

    private Location $a;
    private Location $b;
    private Location $c;
    private Location $d;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(rightDatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->a = $this->place('A', 31.9539, 35.9106);
        $this->b = $this->place('B', 32.0728, 36.0880);
        $this->c = $this->place('C', 32.5556, 35.8500);
        $this->d = $this->place('D', 32.0200, 35.9900);
    }

    private function merges(): TripMergeService
    {
        return app(TripMergeService::class);
    }

    private function place(string $name, float $lat, float $lng): Location
    {
        return Location::create(['name_ar' => $name, 'name_en' => $name, 'latitude' => $lat, 'longitude' => $lng, 'is_active' => true]);
    }

    /** A timed, assigned trip over the stops (Locations or custom stop data), scheduled or published. */
    private function trip(array $stops, string $departLocal, int $seats = 10, string $status = Trip::STATUS_PUBLISHED, ?Vehicle $vehicle = null, ?Driver $driver = null): Trip
    {
        $trip = $this->trips()->createDraft($this->actor());
        foreach ($stops as $stop) {
            $this->trips()->addStop($trip, $this->actor(), $stop instanceof Location ? ['location_id' => $stop->id] : $stop);
        }
        $trip = $this->timed($trip->fresh(), $departLocal, array_fill(0, count($stops) - 1, 30));
        $trip = $this->trips()->assign($trip, $this->actor(), ($vehicle ?? $this->vehicle($seats))->id, ($driver ?? $this->driver())->id);
        $trip = $this->trips()->schedule($trip, $this->actor());
        if ($status === Trip::STATUS_PUBLISHED) {
            $trip = $this->trips()->publish($trip, $this->actor());
        }

        return $trip->fresh();
    }

    private function user(?string $name = null): User
    {
        return User::factory()->create(['status' => 'active'] + ($name ? ['name' => $name] : []));
    }

    private function join(Trip $trip, int $from, int $to, int $pax = 1, ?User $user = null): Booking
    {
        return app(BookingService::class)->join($trip, $user ?? $this->user(), [
            'pickup_stop_id' => $this->stopAt($trip, $from)->id, 'dropoff_stop_id' => $this->stopAt($trip, $to)->id, 'passenger_count' => $pax,
        ]);
    }

    private function refused(callable $action, ?string $expected = null): IllegalMovementTransition
    {
        try {
            $action();
        } catch (IllegalMovementTransition $e) {
            if ($expected !== null) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }

            return $e;
        }

        $this->fail('The action should have been refused.');
    }

    private function mergeNow(Trip $target, array $sources, array $minutes = []): Trip
    {
        $preview = $this->merges()->preview($target, array_map(fn (Trip $t) => $t->id, $sources), $this->actor(), $minutes);
        $this->assertTrue($preview['ok'], json_encode($preview, JSON_UNESCAPED_UNICODE));

        return $this->merges()->merge($target, array_map(fn (Trip $t) => $t->id, $sources), $this->actor(), 'Low demand', $preview['version'], $minutes);
    }

    private function stopNames(Trip $trip): array
    {
        return $trip->stops()->pluck('name')->all();
    }

    // ---- candidates (§12.1; D4 merge part: ±60 min, 2 km) ----------------------------------------------------------

    public function test_candidates_follow_the_time_tolerance_the_date_the_status_and_the_distance_threshold(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $same = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:45');
        $withD = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 07:30');
        $near = $this->trip([['name' => 'Near A', 'maps_url' => 'https://www.google.com/maps?q=31.9620,35.9106'], $this->c], '2030-01-15 08:10'); // ~0.9 km from A
        $far = $this->trip([['name' => 'Far from A', 'maps_url' => 'https://www.google.com/maps?q=31.9990,35.9106'], $this->c], '2030-01-15 08:20'); // ~5 km
        $late = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 09:05');
        $scheduled = $this->trip([$this->a, $this->c], '2030-01-15 08:30', 10, Trip::STATUS_SCHEDULED);
        $draft = $this->timed($this->tripWithStops(['A', 'C'], 10), '2030-01-15 08:15', [30]);
        foreach ([$same, $withD, $near, $far, $late, $scheduled] as $trip) {
            $this->join($trip->status === Trip::STATUS_PUBLISHED ? $trip : $this->trips()->publish($trip, $this->actor())->fresh(), 1, $trip->stops()->count());
        }
        $this->trips()->unpublish($scheduled->fresh(), $this->actor());
        $this->join($withD, 2, 3); // a booking from D: only stops that active bookings use are mapped onto the target

        $rows = collect($this->merges()->candidatesFor($target)['trips'])->keyBy(fn (array $r) => $r['trip']->id);

        $this->assertEqualsCanonicalizing([$same->id, $withD->id, $near->id, $far->id, $scheduled->id], $rows->keys()->all(), '09:05 is 65 minutes away; drafts are not mergeable');
        $this->assertSame([2, 0], [$rows[$same->id]['shared_stops'], $rows[$same->id]['inserted_stops']]);
        $this->assertSame([2, 1], [$rows[$withD->id]['shared_stops'], $rows[$withD->id]['inserted_stops']]);
        $this->assertSame([2, 0], [$rows[$near->id]['shared_stops'], $rows[$near->id]['inserted_stops']], 'a coordinate-only stop within 2 km matches A');
        $this->assertSame([1, 1], [$rows[$far->id]['shared_stops'], $rows[$far->id]['inserted_stops']], '5 km is beyond the threshold');
        $this->assertSame(9, $rows[$same->id]['seat_headroom']);
        $this->assertTrue($rows[$same->id]['deadlines_met']);
        $this->assertNull($rows[$withD->id]['deadlines_met'], 'unknown until the new sections are timed in the preview');
        $this->assertSame([$near->id, $scheduled->id, $same->id], array_map(fn ($r) => $r['trip']->id, array_slice($this->merges()->candidatesFor($target)['trips'], 0, 3)), 'no insertion and most shared stops first, then the nearest time (10, 30, 45 minutes)');
        $this->assertNotContains($draft->id, $rows->keys()->all());

        config(['movement.merge.time_tolerance_minutes' => 70]);
        $this->assertContains($late->id, collect($this->merges()->candidatesFor($target)['trips'])->map(fn ($r) => $r['trip']->id)->all());
    }

    public function test_leg_candidates_match_saved_places_in_order_and_arrive_within_the_tolerance_before_the_deadline(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00'); // reaches C at 09:15
        $fits = $this->approvedLeg(3, '2030-01-15 09:30');
        $tooEarly = $this->approvedLeg(2, '2030-01-15 11:00');
        $wrongWay = $this->approvedLeg(2, '2030-01-15 09:30');
        $full = $this->approvedLeg(2, '2030-01-15 09:30');
        foreach ([$fits, $tooEarly, $full] as $leg) {
            $leg->update(['origin_location_id' => $this->a->id, 'destination_location_id' => $this->c->id]);
        }
        $wrongWay->update(['origin_location_id' => $this->c->id, 'destination_location_id' => $this->a->id]);
        $this->trips()->allocateRequestLeg($full, $target, $this->stopAt($target, 1), $this->stopAt($target, 3), 2, $this->actor());

        $legs = collect($this->merges()->candidatesFor($target)['legs']);

        $this->assertSame([$fits->id], $legs->map(fn (array $r) => $r['leg']->id)->all());
        $this->assertSame([3, 8, 15], [$legs[0]['remaining'], $legs[0]['free_seats'], $legs[0]['minutes_before_deadline']]);
    }

    // ---- preview and merge (§12.3) ------------------------------------------------------------------------------

    public function test_preview_reports_the_merged_trip_and_writes_nothing(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30');
        $this->join($target, 1, 3, 2);
        $this->join($source, 1, 2, 3);
        $audits = \App\Models\AuditLog::query()->count();

        $preview = $this->merges()->preview($target, [$source->id], $this->actor());

        $this->assertTrue($preview['ok']);
        $this->assertSame([1 => 5, 2 => 2], $preview['loads'], 'section → load');
        $this->assertSame([], $preview['sections']);
        $this->assertSame(0, $preview['extra_minutes']);
        $this->assertSame(['A', 'B', 'C'], array_column($preview['stops'], 'name'));
        $this->assertSame(Trip::STATUS_PUBLISHED, $source->fresh()->status);
        $this->assertSame(1, Booking::query()->where('movement_trip_id', $source->id)->count());
        $this->assertSame(0, TripMerge::query()->count());
        $this->assertSame($audits, \App\Models\AuditLog::query()->count());
    }

    public function test_merge_with_stop_insertion_then_revert_restores_the_bookings_and_stops(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 08:20');
        $own = $this->join($target, 1, 3, 2);
        $toD = $this->join($source, 1, 2, 2);
        $fromD = $this->join($source, 2, 3, 1);
        $sourceStops = $source->stops()->pluck('id', 'sequence');

        // D is new on the target, so the sections A → D and D → B need running minutes (Revision 14 item 10).
        $preview = $this->merges()->preview($target, [$source->id], $this->actor());
        $this->assertFalse($preview['ok']);
        $this->assertSame([['A', 'D'], ['D', 'B']], array_map(fn ($s) => [$s['from'], $s['to']], $preview['sections']));
        $keys = array_column($preview['sections'], 'key');
        $this->refused(fn () => $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version']), __('movement.merge.errors.minutes_required', ['sections' => 'A → D, D → B']));
        $this->refused(fn () => $this->merges()->merge($target, [$source->id], $this->actor(), ' ', $preview['version'], array_fill_keys($keys, 20)), __('movement.merge.errors.reason_required'));

        $merged = $this->mergeNow($target, [$source], [$keys[0] => 20, $keys[1] => 25]);

        $this->assertSame(['A', 'D', 'B', 'C'], $this->stopNames($merged));
        $this->assertSame('2030-01-15 08:00', $this->localTime($merged->planned_departure_at), 'the target keeps its departure');
        $this->assertSame('2030-01-15 09:37', $this->localTime($merged->planned_arrival_at), 'A→D 23 + dwell 5 + D→B 29 + dwell 5 + B→C 35 minutes');
        $source = $source->fresh();
        $this->assertSame([Trip::STATUS_MERGED, $target->id], [$source->status, (int) $source->merged_into_trip_id]);
        $d = $this->stopAt($merged, 2);
        $this->assertSame([$target->id, $this->stopAt($merged, 1)->id, $d->id], [(int) $toD->fresh()->movement_trip_id, (int) $toD->fresh()->pickup_stop_id, (int) $toD->fresh()->dropoff_stop_id]);
        $this->assertSame([$d->id, $this->stopAt($merged, 4)->id], [(int) $fromD->fresh()->pickup_stop_id, (int) $fromD->fresh()->dropoff_stop_id]);
        $row = TripMerge::query()->sole();
        $this->assertSame([$d->id], $row->added_target_stop_ids);
        $this->assertEqualsCanonicalizing([(string) $toD->id, (string) $fromD->id], array_map('strval', array_keys($row->booking_map)));
        foreach (['trip.merged', 'trip.merged_into', 'booking.moved_by_merge'] as $action) {
            $this->assertTrue(\App\Models\AuditLog::query()->where('module', 'movement')->where('action', $action)->exists(), $action);
        }
        $this->refused(fn () => $this->trips()->unschedule($source, $this->actor()), '');
        $this->refused(fn () => $this->join($source, 1, 3)); // a merged trip is not joinable

        // A booking made on the target after the merge stays there on revert.
        $later = $this->join($merged, 1, 3, 1);
        $reverted = $this->merges()->revert($row, $this->actor(), 'Second bus found');

        $this->assertSame([Trip::STATUS_DRAFT, null, null, null], [$reverted->status, $reverted->vehicle_id, $reverted->driver_id, $reverted->merged_into_trip_id]);
        $this->assertSame([$source->id, $sourceStops[1], $sourceStops[2]], [(int) $toD->fresh()->movement_trip_id, (int) $toD->fresh()->pickup_stop_id, (int) $toD->fresh()->dropoff_stop_id]);
        $this->assertSame([$source->id, $sourceStops[2], $sourceStops[3]], [(int) $fromD->fresh()->movement_trip_id, (int) $fromD->fresh()->pickup_stop_id, (int) $fromD->fresh()->dropoff_stop_id]);
        $this->assertSame(Booking::STATUS_CONFIRMED, $fromD->fresh()->status, 'moved bookings keep their status');
        $this->assertSame([$target->id, $target->id], [(int) $own->fresh()->movement_trip_id, (int) $later->fresh()->movement_trip_id]);
        $this->assertSame(['A', 'B', 'C'], $this->stopNames($target->fresh()), 'the unused inserted stop D is removed');
        $this->assertSame(['A', 'D', 'C'], $this->stopNames($reverted), 'the source keeps its stops');
        $this->assertNotNull($row->fresh()->reverted_at);
        $this->refused(fn () => $this->merges()->revert($row->fresh(), $this->actor(), 'Again'), __('movement.merge.errors.already_reverted'));
        // The source re-enters service only through the normal draft → scheduled checks (§12.4).
        $this->refused(fn () => $this->trips()->schedule($reverted, $this->actor()));
    }

    /** Every stop's planned times and section values, for exact comparisons (Revision 15). */
    private function timing(Trip $trip): array
    {
        $trip = $trip->fresh();

        return [
            'trip' => [$this->localTime($trip->planned_departure_at), $this->localTime($trip->planned_arrival_at), $this->localTime($trip->blocked_from), $this->localTime($trip->blocked_until)],
            'stops' => $trip->stops()->get()->map(fn ($s) => [$s->name, $s->running_seconds_from_previous, $s->distance_m_from_previous, $this->localTime($s->planned_arrival_at), $this->localTime($s->planned_departure_at)])->all(),
        ];
    }

    public function test_merge_then_revert_gives_back_the_targets_original_section_times_exactly(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $this->trips()->updateStop($target, $this->stopAt($target, 2), $this->actor(), ['distance_m' => 21000]);
        $source = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 08:20');
        $this->join($source, 1, 2, 2);
        $before = $this->timing($target);

        $preview = $this->merges()->preview($target, [$source->id], $this->actor());
        $merged = $this->mergeNow($target, [$source], array_fill_keys(array_column($preview['sections'], 'key'), 20));
        $this->assertNotSame($before, $this->timing($merged));

        $this->merges()->revert(TripMerge::query()->sole(), $this->actor(), 'Back to two trips');

        $this->assertSame($before, $this->timing($target), 'running seconds, distances and every planned time are restored');
    }

    public function test_an_arrive_by_target_keeps_its_arrival_and_departs_earlier_then_reverts_exactly(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $c = $this->stopAt($target, 3);
        $target = $this->trips()->setTimetable($target, $this->actor(), [], [], ['type' => Trip::ANCHOR_ARRIVE_BY, 'at' => $this->local('2030-01-15 09:15'), 'stop_id' => $c->id]);
        $this->assertSame([Trip::ANCHOR_ARRIVE_BY, $c->id], [$target->timetable_anchor, (int) $target->timetable_anchor_stop_id]);
        $source = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 08:20');
        $this->join($source, 1, 2, 2);
        $before = $this->timing($target);

        $preview = $this->merges()->preview($target, [$source->id], $this->actor(), ['s'.$this->stopAt($source, 2)->id => 20, 't'.$this->stopAt($target, 2)->id => 25]);
        $this->assertSame(['2030-01-15 07:38', '2030-01-15 09:15'], [$preview['stops'][0]['departure'], $preview['stops'][count($preview['stops']) - 1]['arrival']], 'the preview shows the new times');
        $merged = $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version'], ['s'.$this->stopAt($source, 2)->id => 20, 't'.$this->stopAt($target, 2)->id => 25]);

        // A→D 23 + 5 + D→B 29 + 5 + B→C 35 = 97 minutes before 09:15.
        $this->assertSame(['2030-01-15 07:38', '2030-01-15 09:15'], [$this->localTime($merged->planned_departure_at), $this->localTime($merged->planned_arrival_at)]);

        $this->merges()->revert(TripMerge::query()->sole(), $this->actor(), 'Back to two trips');
        $this->assertSame($before, $this->timing($target));
    }

    public function test_revert_keeps_an_inserted_stop_that_a_later_booking_uses(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 08:20');
        $this->join($source, 1, 2, 2);
        $preview = $this->merges()->preview($target, [$source->id], $this->actor());
        $merged = $this->mergeNow($target, [$source], array_fill_keys(array_column($preview['sections'], 'key'), 20));
        $usesD = $this->join($merged, 2, 4, 1); // D → C, booked after the merge

        $this->merges()->revert(TripMerge::query()->sole(), $this->actor(), 'Back to two trips');

        $this->assertSame(['A', 'D', 'B', 'C'], $this->stopNames($target->fresh()));
        $this->assertSame($target->id, (int) $usesD->fresh()->movement_trip_id);
    }

    // ---- refusals -----------------------------------------------------------------------------------------------

    public function test_a_user_with_an_active_join_on_two_of_the_trips_blocks_the_merge_by_name(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30');
        $both = $this->user('Rania Twice');
        $this->join($target, 1, 3, 1, $both);
        $this->join($source, 1, 2, 1, $both);
        $expected = __('movement.merge.errors.same_user', ['users' => 'Rania Twice']);

        $preview = $this->merges()->preview($target, [$source->id], $this->actor());
        $this->assertSame([$expected], $preview['blockers']);
        $this->refused(fn () => $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version']), $expected);
        $this->assertSame(Trip::STATUS_PUBLISHED, $source->fresh()->status);
    }

    public function test_seat_overflow_on_any_section_refuses_the_merge(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00', 4);
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30');
        $this->join($target, 1, 3, 3);
        $this->join($source, 2, 3, 2); // B → C: 5 on the second section only
        $message = __('movement.trips.conflicts.load_exceeds_capacity', ['load' => 5, 'seats' => 4]);

        $preview = $this->merges()->preview($target, [$source->id], $this->actor());
        $this->assertFalse($preview['ok']);
        $this->assertContains($message, $preview['conflicts']);
        $this->refused(fn () => $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version']), $message);
        $this->assertSame([Trip::STATUS_PUBLISHED, 1], [$source->fresh()->status, Booking::query()->where('movement_trip_id', $source->id)->count()]);
        $this->assertSame(0, TripMerge::query()->count());
    }

    public function test_a_longer_target_window_that_overlaps_the_vehicles_next_trip_is_refused(): void
    {
        $vehicle = $this->vehicle(10);
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00', 10, Trip::STATUS_PUBLISHED, $vehicle); // blocked until 09:30
        $this->trip([$this->c, $this->a], '2030-01-15 10:00', 10, Trip::STATUS_SCHEDULED, $vehicle); // blocked from 09:45; the merged target runs to 09:55
        $source = $this->trip([$this->a, $this->d, $this->c], '2030-01-15 08:20');
        $this->join($source, 1, 2, 1);

        $preview = $this->merges()->preview($target, [$source->id], $this->actor(), []);
        $minutes = array_fill_keys(array_column($preview['sections'], 'key'), 30);
        $preview = $this->merges()->preview($target, [$source->id], $this->actor(), $minutes);

        $this->assertFalse($preview['ok']);
        $this->assertStringContainsString($vehicle->fleet_number, implode(' ', $preview['conflicts']));
        $this->refused(fn () => $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version'], $minutes), $vehicle->fleet_number);
    }

    public function test_a_moved_request_booking_whose_deadline_the_target_misses_is_refused(): void
    {
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30'); // reaches C at 09:45
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 09:00'); // reaches C at 10:15
        $leg = $this->approvedLeg(2, '2030-01-15 09:50');
        $this->trips()->allocateRequestLeg($leg, $source, $this->stopAt($source, 1), $this->stopAt($source, 3), 2, $this->actor());
        $message = __('movement.trips.conflicts.deadline_missed', ['arrival' => '2030-01-15 10:15', 'deadline' => '2030-01-15 09:50']);

        $preview = $this->merges()->preview($target, [$source->id], $this->actor());
        $this->assertContains($message, $preview['conflicts']);
        $this->refused(fn () => $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version']), $message);
        $this->assertSame(MovementRequest::FULFILMENT_SCHEDULED, $leg->request->fresh()->fulfilment_status);
    }

    public function test_a_trip_that_changed_after_the_preview_must_be_previewed_again(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30');
        $preview = $this->merges()->preview($target, [$source->id], $this->actor());
        $this->join($source, 1, 3, 1);

        $this->refused(fn () => $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version']), __('movement.merge.errors.changed'));
        $this->refused(fn () => $this->merges()->preview($target, [$target->id], $this->actor()), __('movement.merge.errors.no_sources'));
        $draft = $this->timed($this->tripWithStops(['A', 'C'], 10), '2030-01-15 08:15', [30]);
        $this->refused(fn () => $this->merges()->preview($target, [$draft->id], $this->actor()), __('movement.merge.errors.source_status', ['trip' => $draft->reference_no]));
        $this->refused(fn () => $this->merges()->preview($draft, [$source->id], $this->actor()), __('movement.merge.errors.target_status'));
    }

    // ---- paired source (Revision 14 item 4) ----------------------------------------------------------------------

    public function test_a_paired_source_is_unpaired_and_the_preview_warns_about_the_dropped_reservation(): void
    {
        $vehicle = $this->vehicle(10);
        $driver = $this->driver();
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00');
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30', 10, Trip::STATUS_PUBLISHED, $vehicle, $driver);
        $return = $this->trip([$this->c, $this->a], '2030-01-15 12:00', 10, Trip::STATUS_SCHEDULED, $vehicle, $driver);
        $this->trips()->pair($source, $return, $this->actor(), true);
        $this->join($source->fresh(), 1, 3, 2);

        $preview = $this->merges()->preview($target, [$source->id], $this->actor());

        $this->assertTrue($preview['ok']);
        $this->assertSame([[
            'trip' => $source->reference_no, 'pair' => $return->reference_no, 'vehicle_waits' => true, 'driver_waits' => true,
            'reserved_from' => '2030-01-15 08:15', 'reserved_until' => '2030-01-15 12:50',
        ]], $preview['pair_warnings']);
        $this->assertSame($return->id, (int) $source->fresh()->paired_trip_id, 'the preview changes nothing');

        $this->merges()->merge($target, [$source->id], $this->actor(), 'Low demand', $preview['version']);

        foreach ([$source->fresh(), $return->fresh()] as $leg) {
            $this->assertSame([null, false, false], [$leg->paired_trip_id, $leg->vehicle_waits_between, $leg->driver_waits_between]);
        }
        $this->assertSame(Trip::STATUS_SCHEDULED, $return->fresh()->status);
        $this->assertTrue(\App\Models\AuditLog::query()->where('action', 'trip.unpaired')->where('entity_id', $return->id)->exists());
    }

    // ---- public page of a merged trip (Revision 14 item 5) ---------------------------------------------------------

    public function test_a_merged_trips_public_page_redirects_to_its_target_only_for_those_who_may_see_it(): void
    {
        $target = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:00', 10, Trip::STATUS_SCHEDULED);
        $source = $this->trip([$this->a, $this->b, $this->c], '2030-01-15 08:30');
        $booker = $this->user();
        $this->join($source, 1, 3, 1, $booker);
        $this->mergeNow($target, [$source]);

        $this->actingAs($booker)->get(route('movement.published.show', $source))->assertRedirect(route('movement.published.show', $target));
        $this->actingAs($this->user())->get(route('movement.published.show', $source))->assertNotFound(); // the target is not published

        $this->trips()->publish($target->fresh(), $this->actor());
        $this->actingAs($this->user())->get(route('movement.published.show', $source))->assertRedirect(route('movement.published.show', $target));
    }
}
