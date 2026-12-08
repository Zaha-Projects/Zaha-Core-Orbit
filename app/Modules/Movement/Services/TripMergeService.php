<?php

namespace App\Modules\Movement\Services;

use App\Models\User;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Exceptions\MovementLockSetChanged;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Support\MovementAudit;
use App\Modules\Movement\Support\MovementTime;
use App\Modules\Movement\Support\MovementTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Trip consolidation and merging (plan §12.1, §12.3, §12.4; Phase 8A, Revisions 13–14). Manager-triggered only (R12).
 *
 * - candidatesFor(): read-only ranked list of trips and approved request legs that could join a target (§12.1),
 *   within movement.merge.time_tolerance_minutes and movement.merge.distance_km (D4 merge part, Revision 14 item 1).
 * - preview(): runs the whole merge under the same locks and re-checks, then rolls it back; returns the resulting
 *   stops, times, section loads, conflicts, blockers, the paired-source warning (Revision 14 item 4) and a version.
 * - merge(): the same, committed, refused unless the version still matches the preview ("trip changed, re-preview")
 *   and nothing blocks. The preview result is never trusted: every check runs again under the locks.
 * - revert(): one merge row back (§12.4): the source returns to draft without resources, its still-active moved
 *   bookings go back to their original stops, and stops this merge added to the target are removed if unused.
 *
 * Locks follow §5.2: request legs, then trips (target, sources and their pairs), then vehicles, then drivers, each by
 * ascending id. Bookings and stops rely on their trip's lock (Revision 14 item 9). If the rows to lock changed between
 * the pre-read and the locks, the transaction is retried (MovementLockSetChanged, Revision 14 item 8).
 *
 * Inserted stops: a source stop with no matching target stop (same saved location, or coordinates within the distance
 * threshold, with the pickup/drop-off flag it needs) is inserted after the last matched stop, keeping the source's
 * order. The manager gives the running minutes of every new section (Revision 14 item 10), keyed 't<target stop id>'
 * or 's<source stop id>' (the stop that ends the section). The target keeps its timing anchor (Revision 15): a depart-at
 * trip keeps its departure, an arrive-by trip its arrival at the anchor stop, a "latest" trip gets the latest departure
 * that meets every deadline. The merge row records the target's section times and departure, so a revert restores
 * them exactly.
 * Notifications (Phase 8B, §15.5): movement.trip.merged and movement.trip.merge_reverted via MovementNotifier, sent
 * inside the transaction, so a refused merge or revert sends nothing; a preview never sends.
 */
class TripMergeService
{
    public function __construct(
        private TripSchedulingService $scheduling,
        private MovementAvailabilityService $availability,
        private SeatCapacityService $seats,
        private MovementRequestWorkflow $workflow,
        private MovementNotifier $notifier,
    ) {
    }

    // ------------------------------------------------------------------ candidates (§12.1)

    /**
     * @return array{trips: list<array>, legs: list<array>} ranked: fewest insertions, most shared stops, nearest time
     */
    public function candidatesFor(Trip $target): array
    {
        $target = Trip::query()->with('stops')->findOrFail($target->id);
        if (! in_array($target->status, Trip::MERGEABLE_STATUSES, true) || ! $target->planned_departure_at) {
            return ['trips' => [], 'legs' => []];
        }

        $tolerance = (int) config('movement.merge.time_tolerance_minutes');
        $departure = CarbonImmutable::instance($target->planned_departure_at);
        $day = MovementTime::toLocal($departure)->format('Y-m-d');

        $trips = Trip::query()
            ->whereIn('status', Trip::MERGEABLE_STATUSES)
            ->whereKeyNot($target->id)
            ->whereBetween('planned_departure_at', [$departure->subMinutes($tolerance), $departure->addMinutes($tolerance)])
            ->with('stops')
            ->orderBy('planned_departure_at')
            ->get()
            ->filter(fn (Trip $t) => MovementTime::toLocal($t->planned_departure_at)->format('Y-m-d') === $day);

        $rows = [];
        foreach ($trips as $source) {
            $bookings = $this->activeBookings([$source->id]);
            [$entries, $map] = $this->layout($target->stops, [[$source, $this->usedStops($source, $bookings)]]);
            $inserted = collect($entries)->where('kind', 'insert')->count();
            $order = array_flip(array_column($entries, 'key'));
            $spans = $this->spans($this->activeBookings([$target->id])->filter(fn (Booking $b) => in_array($b->status, Booking::COUNTING_STATUSES, true)), $order, fn (Booking $b, string $end) => 't'.$b->{$end.'_stop_id'})
                ->merge($this->spans($bookings->filter(fn (Booking $b) => in_array($b->status, Booking::COUNTING_STATUSES, true)), $order, fn (Booking $b, string $end) => $map[$b->{$end.'_stop_id'}]));
            $loads = $this->seats->loads(count($entries), $spans);

            $rows[] = [
                'trip' => $source,
                'minutes_apart' => intdiv(abs($source->planned_departure_at->getTimestamp() - $departure->getTimestamp()), 60),
                'shared_stops' => count(array_unique(array_filter($map, fn (string $key) => str_starts_with($key, 't')))),
                'inserted_stops' => $inserted,
                'moved_bookings' => $bookings->count(),
                'seat_headroom' => $target->seat_capacity === null ? null : (int) $target->seat_capacity - ($loads === [] ? 0 : max($loads)),
                'same_user' => $this->sameUserConflicts([$target->id, $source->id])->values()->all(),
                // Deadlines are known only without insertions (new sections have no running time until the preview).
                'deadlines_met' => $inserted > 0 ? null : $this->deadlinesMet($target, $bookings, $map),
            ];
        }
        usort($rows, fn ($a, $b) => [$a['inserted_stops'], -$a['shared_stops'], $a['minutes_apart']] <=> [$b['inserted_stops'], -$b['shared_stops'], $b['minutes_apart']]);

        return ['trips' => $rows, 'legs' => $this->legCandidates($target, $day, $tolerance)];
    }

    // ------------------------------------------------------------------ preview and merge (§12.3)

    /**
     * Dry run of merge(): every lock and check, then a rollback. Never throws for blockers or conflicts; it reports them.
     *
     * @param list<int> $sourceIds
     * @param array<string, int|null> $sectionMinutes 't<stop id>' / 's<source stop id>' → running minutes of the new section ending there
     */
    public function preview(Trip $target, array $sourceIds, User $actor, array $sectionMinutes = []): array
    {
        return MovementTransaction::run(function () use ($target, $sourceIds, $actor, $sectionMinutes) {
            $result = null;
            $rollback = new RuntimeException('movement merge preview: roll back the dry run');
            try {
                DB::transaction(function () use ($target, $sourceIds, $actor, $sectionMinutes, &$result, $rollback) {
                    $result = $this->apply($target, $sourceIds, $actor, $sectionMinutes, null, null, true);

                    throw $rollback;
                });
            } catch (RuntimeException $e) {
                if ($e !== $rollback) {
                    throw $e;
                }
                // the dry run's writes are rolled back; its locks are released when the outer transaction ends
            }

            return $result;
        });
    }

    /**
     * Merge the sources into the target. $version is the preview's; a different current version means a trip changed.
     *
     * @param list<int> $sourceIds
     * @return Trip the target, fresh
     */
    public function merge(Trip $target, array $sourceIds, User $actor, ?string $reason, string $version, array $sectionMinutes = []): Trip
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new IllegalMovementTransition(__('movement.merge.errors.reason_required'));
        }

        return MovementTransaction::run(function () use ($target, $sourceIds, $actor, $reason, $version, $sectionMinutes) {
            $this->apply($target, $sourceIds, $actor, $sectionMinutes, $reason, $version, false);

            return $target->fresh();
        });
    }

    /** The whole merge under locks. Dry run: collect blockers and conflicts instead of throwing, and write no merge row. */
    private function apply(Trip $target, array $sourceIds, User $actor, array $sectionMinutes, ?string $reason, ?string $version, bool $dryRun): array
    {
        $sourceIds = array_values(array_unique(array_map('intval', $sourceIds)));
        sort($sourceIds);
        if ($sourceIds === [] || in_array((int) $target->id, $sourceIds, true)) {
            throw new IllegalMovementTransition(__('movement.merge.errors.no_sources'));
        }
        $tripIds = array_merge([(int) $target->id], $sourceIds);

        [$legs, $trips] = $this->lockMergeSet($tripIds);
        $target = $trips->get((int) $target->id);
        $sources = collect($sourceIds)->map(fn (int $id) => $trips->get($id));
        if (! in_array($target->status, Trip::MERGEABLE_STATUSES, true)) {
            throw new IllegalMovementTransition(__('movement.merge.errors.target_status'));
        }
        foreach ($sources as $source) {
            if (! in_array($source->status, Trip::MERGEABLE_STATUSES, true)) {
                throw new IllegalMovementTransition(__('movement.merge.errors.source_status', ['trip' => $source->reference_no]));
            }
        }

        $current = $this->version($tripIds);
        if (! $dryRun && ! hash_equals($current, $version)) {
            throw new IllegalMovementTransition(__('movement.merge.errors.changed'));
        }

        $blockers = [];
        $sameUser = $this->sameUserConflicts($tripIds);
        if ($sameUser->isNotEmpty()) {
            $blockers[] = __('movement.merge.errors.same_user', ['users' => $sameUser->implode(', ')]);
            if ($dryRun) {
                return $this->result($current, $blockers, [], [], $this->pairWarnings($sources, $trips), null, null);
            }
            throw new IllegalMovementTransition($blockers[0]);
        }

        // Layout: map every stop the sources' active bookings use onto the target, inserting the missing ones.
        $bookingsBySource = $sources->mapWithKeys(fn (Trip $s) => [$s->id => $this->activeBookings([$s->id])]);
        $targetStops = $target->stops()->get();
        $originalPrevious = [];
        foreach ($targetStops->values() as $i => $stop) {
            $originalPrevious['t'.$stop->id] = $i === 0 ? null : 't'.$targetStops[$i - 1]->id;
        }
        [$entries, $map] = $this->layout($targetStops, $sources->map(fn (Trip $s) => [$s, $this->usedStops($s, $bookingsBySource[$s->id])])->all());

        $sections = [];
        foreach ($entries as $i => $entry) {
            $previous = $i === 0 ? null : $entries[$i - 1]['key'];
            $new = $entry['kind'] === 'insert' ? $i > 0 : $previous !== $originalPrevious[$entry['key']];
            if ($new) {
                $sections[] = ['key' => $entry['key'], 'from' => $entries[$i - 1]['stop']->name, 'to' => $entry['stop']->name, 'minutes' => isset($sectionMinutes[$entry['key']]) ? (int) $sectionMinutes[$entry['key']] : null];
            }
        }
        $missing = array_values(array_filter($sections, fn (array $s) => $s['minutes'] === null || $s['minutes'] < 1));
        if ($missing !== []) {
            $blockers[] = __('movement.merge.errors.minutes_required', ['sections' => implode(', ', array_map(fn ($s) => $s['from'].' → '.$s['to'], $missing))]);
            if (! $dryRun) {
                throw new IllegalMovementTransition(end($blockers));
            }
        }

        $warnings = $this->pairWarnings($sources, $trips);
        $durationBefore = $target->estimated_duration_s;
        $targetOwn = $this->activeBookings([$target->id]);
        $timesBefore = $this->timesOf($target);
        $anchorArrival = $target->timetable_anchor === Trip::ANCHOR_ARRIVE_BY && $target->timetable_anchor_stop_id
            ? $targetStops->firstWhere('id', (int) $target->timetable_anchor_stop_id)?->planned_arrival_at : null;
        $timingBefore = ['departure_before' => $target->planned_departure_at?->format('Y-m-d H:i:s'), 'sections' => []];
        foreach ($sections as $section) {
            if (str_starts_with($section['key'], 't')) {
                $stop = $targetStops->firstWhere('id', (int) substr($section['key'], 1));
                $previous = $originalPrevious[$section['key']];
                $timingBefore['sections'][$stop->id] = [
                    'previous_stop_id' => $previous === null ? null : (int) substr($previous, 1),
                    'running_seconds_from_previous' => $stop->running_seconds_from_previous,
                    'distance_m_from_previous' => $stop->distance_m_from_previous,
                ];
            }
        }

        // Writes: insert stops, set the new sections, retime (the departure stays), move bookings, retire sources.
        $stopIdOf = $targetStops->mapWithKeys(fn (TripStop $s) => ['t'.$s->id => $s->id])->all();
        $added = [];
        foreach ($entries as $i => $entry) {
            if ($entry['kind'] === 'insert') {
                $origin = $entry['stop'];
                $stop = $this->scheduling->insertStop($target, [
                    'location_id' => $origin->location_id, 'name' => $origin->name, 'address' => $origin->address,
                    'latitude' => $origin->latitude, 'longitude' => $origin->longitude, 'maps_url' => $origin->maps_url,
                    'allows_pickup' => $origin->allows_pickup, 'allows_drop_off' => $origin->allows_drop_off,
                ], $i + 1);
                $stopIdOf[$entry['key']] = $stop->id;
                $added[$entry['source_id']][] = $stop->id;
            }
        }
        foreach ($sections as $section) {
            TripStop::query()->whereKey($stopIdOf[$section['key']])->update([
                'running_seconds_from_previous' => $section['minutes'] !== null && $section['minutes'] > 0 ? $section['minutes'] * 60 : null,
                'distance_m_from_previous' => null,
            ]);
        }
        $cleared = [];
        foreach ($sources as $source) {
            if ($source->paired_trip_id && ! isset($cleared[$source->id])) {
                $pair = $trips->get((int) $source->paired_trip_id);
                $this->scheduling->clearPairing($source, $pair, $actor); // Revision 14 item 4: as cancelling does
                $cleared[$source->id] = $cleared[$pair->id] = true;
            }
        }
        $target->refresh();

        $bookingMaps = [];
        foreach ($sources as $source) {
            $bookingMaps[$source->id] = [];
            foreach ($bookingsBySource[$source->id] as $booking) {
                $entry = [
                    'from_trip_id' => $source->id,
                    'from_pickup_stop_id' => $booking->pickup_stop_id,
                    'from_dropoff_stop_id' => $booking->dropoff_stop_id,
                    'to_pickup_stop_id' => $stopIdOf[$map[$booking->pickup_stop_id]],
                    'to_dropoff_stop_id' => $stopIdOf[$map[$booking->dropoff_stop_id]],
                ];
                $booking->update(['movement_trip_id' => $target->id, 'pickup_stop_id' => $entry['to_pickup_stop_id'], 'dropoff_stop_id' => $entry['to_dropoff_stop_id']]);
                $bookingMaps[$source->id][$booking->id] = $entry;
                if (! $dryRun) {
                    MovementAudit::record('booking.moved_by_merge', $booking, ['movement_trip_id' => $source->id, 'pickup_stop_id' => $entry['from_pickup_stop_id'], 'dropoff_stop_id' => $entry['from_dropoff_stop_id']],
                        ['movement_trip_id' => $target->id, 'pickup_stop_id' => $entry['to_pickup_stop_id'], 'dropoff_stop_id' => $entry['to_dropoff_stop_id']], $actor->id);
                }
            }
            $from = $source->status;
            $source->update(['status' => Trip::STATUS_MERGED, 'merged_into_trip_id' => $target->id]);
            if (! $dryRun) {
                MovementAudit::record('trip.merged_into', $source, ['status' => $from], ['status' => Trip::STATUS_MERGED, 'merged_into_trip_id' => $target->id, 'comment' => $reason], $actor->id);
            }
        }
        // Retime after the bookings moved: a "latest" anchor depends on their deadlines (Revision 15).
        $this->scheduling->retimeKeepingAnchor($target, $anchorArrival);
        $target->refresh();
        $timingBefore['departure_after'] = $target->planned_departure_at?->format('Y-m-d H:i:s');

        // Re-checks on the merged state (§12.3 rules 2–7): capacity, deadlines, resources over the new window, the
        // target's own pairing, stop order; then the leg aggregates (§11.6).
        $conflicts = array_values(array_unique(array_column($this->availability->conflictsFor($target->fresh()), 'message')));
        foreach ($legs as $leg) {
            if (! $this->legFits($leg)) {
                $conflicts[] = __('movement.merge.errors.leg_over_allocated', ['request' => MovementRequest::query()->whereKey($leg->movement_request_id)->value('reference_no')]);
            }
        }
        if (! $dryRun && $conflicts !== []) {
            throw new IllegalMovementTransition(implode(' ', $conflicts));
        }

        if (! $dryRun) {
            foreach ($sources as $source) {
                TripMerge::create([
                    'target_trip_id' => $target->id,
                    'source_trip_id' => $source->id,
                    'booking_map' => (object) $bookingMaps[$source->id],
                    'added_target_stop_ids' => $added[$source->id] ?? [],
                    'target_timing_before' => $timingBefore,
                    'reason' => $reason,
                    'merged_by' => $actor->id,
                    'merged_at' => now(),
                ]);
            }
            MovementAudit::record('trip.merged', $target, null, [
                'source_trip_ids' => $sourceIds,
                'added_stop_ids' => array_merge([], ...array_values($added)),
                'moved_booking_ids' => array_merge([], ...array_map('array_keys', array_values($bookingMaps))),
                'comment' => $reason,
            ], $actor->id);
            $this->workflow->refreshFulfilmentForLegs($legs->keys());
            $retimed = $this->timesOf($target) !== $timesBefore;
            foreach ($sources as $source) {
                $moved = Booking::query()->whereKey(array_keys($bookingMaps[$source->id]))->get();
                $this->notifier->tripMerged($target->fresh(), $source->fresh(), $moved, $targetOwn, $retimed, $source->driver_id, $actor, $reason);
            }
        }

        $target = $target->fresh();

        return $this->result($current, $blockers, $conflicts, $sections, $warnings, $target, $durationBefore);
    }

    // ------------------------------------------------------------------ revert (§12.4)

    /** @return Trip the source, back in draft without resources */
    public function revert(TripMerge $merge, User $actor, ?string $reason): Trip
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new IllegalMovementTransition(__('movement.merge.errors.reason_required'));
        }

        return MovementTransaction::run(function () use ($merge, $actor, $reason) {
            [$legs, $trips] = $this->lockMergeSet([$merge->target_trip_id, $merge->source_trip_id]);
            $merge = TripMerge::query()->findOrFail($merge->id); // guarded by the target and source trip locks
            $target = $trips->get((int) $merge->target_trip_id);
            $source = $trips->get((int) $merge->source_trip_id);
            if ($merge->isReverted() || $source->status !== Trip::STATUS_MERGED || (int) $source->merged_into_trip_id !== (int) $target->id) {
                throw new IllegalMovementTransition(__('movement.merge.errors.already_reverted'));
            }
            // §12.4: while the target is scheduled or published, and no stop of the target has been executed (Phase 9A;
            // defensive, since a trip with a recorded time is already in progress or completed).
            if (! in_array($target->status, Trip::MERGEABLE_STATUSES, true)) {
                throw new IllegalMovementTransition(__('movement.merge.errors.revert_target_status'));
            }
            $executed = $target->actual_departure_at !== null || TripStop::query()->where('movement_trip_id', $target->id)
                ->where(fn ($q) => $q->whereNotNull('actual_arrival_at')->orWhereNotNull('actual_departure_at'))->exists();
            if ($executed) {
                throw new IllegalMovementTransition(__('movement.merge.errors.revert_target_executed'));
            }

            $movedBack = [];
            foreach ($merge->booking_map as $bookingId => $entry) {
                $booking = Booking::query()->find((int) $bookingId);
                if (! $booking || (int) $booking->movement_trip_id !== (int) $target->id || ! in_array($booking->status, Booking::ACTIVE_STATUSES, true)) {
                    continue; // cancelled, rejected or moved since: it stays where it is
                }
                $before = $booking->only(['movement_trip_id', 'pickup_stop_id', 'dropoff_stop_id']);
                $booking->update(['movement_trip_id' => $source->id, 'pickup_stop_id' => $entry['from_pickup_stop_id'], 'dropoff_stop_id' => $entry['from_dropoff_stop_id']]);
                MovementAudit::record('booking.moved_by_merge_revert', $booking, $before, $booking->only(['movement_trip_id', 'pickup_stop_id', 'dropoff_stop_id']), $actor->id);
                $movedBack[] = $booking->id;
            }

            $removed = [];
            foreach ($merge->added_target_stop_ids as $stopId) {
                $stop = TripStop::query()->where('movement_trip_id', $target->id)->find((int) $stopId);
                if ($stop && ! Booking::query()->where('pickup_stop_id', $stop->id)->orWhere('dropoff_stop_id', $stop->id)->exists()) {
                    $this->scheduling->detachStop($target, $stop);
                    $removed[] = (int) $stopId;
                }
            }
            // Revision 15: put back the original section times where the original neighbour is back, then the times.
            $restored = [];
            foreach ($merge->target_timing_before['sections'] ?? [] as $stopId => $section) {
                $stop = TripStop::query()->where('movement_trip_id', $target->id)->find((int) $stopId);
                $previousId = $stop ? TripStop::query()->where('movement_trip_id', $target->id)->where('sequence', $stop->sequence - 1)->value('id') : null;
                if ($stop && (int) $previousId === (int) $section['previous_stop_id']) {
                    $stop->update(['running_seconds_from_previous' => $section['running_seconds_from_previous'], 'distance_m_from_previous' => $section['distance_m_from_previous']]);
                    $restored[] = (int) $stopId;
                }
            }
            if ($removed !== [] || $restored !== []) {
                $target->refresh();
                $othersMerged = TripMerge::query()->where('target_trip_id', $target->id)->whereNull('reverted_at')->whereKeyNot($merge->id)->exists();
                $before = $merge->target_timing_before['departure_before'] ?? null;
                $after = $merge->target_timing_before['departure_after'] ?? null;
                if (! $othersMerged && $before && $after && $target->planned_departure_at?->format('Y-m-d H:i:s') === $after) {
                    $this->scheduling->retimeFrom($target, CarbonImmutable::parse($before, 'UTC'));
                } else {
                    $anchorStop = $target->timetable_anchor_stop_id ? TripStop::query()->find($target->timetable_anchor_stop_id) : null;
                    $this->scheduling->retimeKeepingAnchor($target, $anchorStop?->planned_arrival_at);
                }
            }

            $sourceDriverId = $source->driver_id;
            $source->update([
                'status' => Trip::STATUS_DRAFT, 'merged_into_trip_id' => null, 'vehicle_id' => null, 'driver_id' => null, 'driver_acknowledged_at' => null,
                'booking_closes_at' => null, 'booking_closes_manually' => false,
            ]);

            $conflicts = in_array($target->fresh()->status, Trip::VALIDATED_STATUSES, true) ? array_column($this->availability->conflictsFor($target->fresh()), 'message') : [];
            if ($conflicts !== []) {
                throw new IllegalMovementTransition(implode(' ', array_unique($conflicts)));
            }
            if ($source->seat_capacity !== null && $this->maxLoad($source) > $source->seat_capacity) {
                throw new IllegalMovementTransition(__('movement.merge.errors.revert_source_overflow', ['trip' => $source->reference_no]));
            }

            $merge->update(['reverted_by' => $actor->id, 'reverted_at' => now(), 'revert_reason' => $reason]);
            MovementAudit::record('trip.merge_reverted', $target, null, ['merge_id' => $merge->id, 'source_trip_id' => $source->id, 'removed_stop_ids' => $removed, 'moved_back_booking_ids' => $movedBack, 'comment' => $reason], $actor->id);
            MovementAudit::record('trip.merge_reverted', $source, ['status' => Trip::STATUS_MERGED], ['status' => Trip::STATUS_DRAFT, 'merge_id' => $merge->id, 'comment' => $reason], $actor->id);
            $this->workflow->refreshFulfilmentForLegs($legs->keys());
            $this->notifier->tripMergeReverted($target->fresh(), $source->fresh(), Booking::query()->whereKey($movedBack)->get(), $sourceDriverId, $actor, $reason);

            return $source->fresh();
        });
    }

    /** The target a merged trip ended in, following a chain of merges; null if none is found. */
    public function finalTarget(Trip $trip): ?Trip
    {
        for ($hops = 0; $trip && $trip->status === Trip::STATUS_MERGED && $hops < 20; $hops++) {
            $trip = $trip->merged_into_trip_id ? Trip::query()->find($trip->merged_into_trip_id) : null;
        }

        return $trip && $trip->status !== Trip::STATUS_MERGED ? $trip : null;
    }

    // ------------------------------------------------------------------ locks (§5.2)

    /**
     * Pre-read, then lock in order: the request legs of the bookings on these trips, the trips and their pairs, their
     * vehicles, their drivers. A changed lock set is retried (Revision 14 item 8).
     *
     * @param list<int> $tripIds
     * @return array{0: Collection<int, MovementRequestLeg>, 1: Collection<int, Trip>}
     */
    private function lockMergeSet(array $tripIds): array
    {
        $legIds = fn () => Booking::query()->whereIn('movement_trip_id', $tripIds)->whereNotNull('request_leg_id')->pluck('request_leg_id')->unique()->all();
        $pairIds = fn () => Trip::query()->whereKey($tripIds)->whereNotNull('paired_trip_id')->pluck('paired_trip_id')->map(fn ($id) => (int) $id)->all();

        $legs = MovementTransaction::lockLegs($legIds());
        $trips = MovementTransaction::lockTrips(array_merge($tripIds, $pairIds()));
        foreach ($tripIds as $id) {
            if (! $trips->has($id)) {
                throw new IllegalMovementTransition(__('movement.trips.errors.not_found'));
            }
        }
        $lockedPairs = $trips->only($tripIds)->pluck('paired_trip_id')->filter()->map(fn ($id) => (int) $id);
        if ($lockedPairs->contains(fn (int $id) => ! $trips->has($id)) || array_diff($legIds(), $legs->keys()->all()) !== []) {
            throw new MovementLockSetChanged();
        }

        MovementTransaction::lockVehicles($trips->pluck('vehicle_id'));
        MovementTransaction::lockDrivers($trips->pluck('driver_id'));

        return [$legs, $trips];
    }

    // ------------------------------------------------------------------ layout and checks

    /** Active (pending or confirmed) bookings on the trips, by id. */
    private function activeBookings(array $tripIds): Collection
    {
        return Booking::query()->whereIn('movement_trip_id', $tripIds)->whereIn('status', Booking::ACTIVE_STATUSES)->orderBy('id')->get();
    }

    /** @return Collection<int, array{stop: TripStop, pickup: bool, dropoff: bool}> the source's stops its active bookings use, in order */
    private function usedStops(Trip $source, Collection $bookings): Collection
    {
        $pickups = $bookings->pluck('pickup_stop_id')->map(fn ($id) => (int) $id)->all();
        $dropoffs = $bookings->pluck('dropoff_stop_id')->map(fn ($id) => (int) $id)->all();

        return $source->stops()->get()
            ->filter(fn (TripStop $s) => in_array($s->id, $pickups, true) || in_array($s->id, $dropoffs, true))
            ->map(fn (TripStop $s) => ['stop' => $s, 'pickup' => in_array($s->id, $pickups, true), 'dropoff' => in_array($s->id, $dropoffs, true)])
            ->values();
    }

    /**
     * Map every used source stop onto the target in order: the first matching stop after the last mapped one (same
     * place, with the flag the bookings need), else a new stop inserted right after it. Sources are taken in order, so
     * a later source can reuse a stop an earlier one inserted.
     *
     * @param list<array{0: Trip, 1: Collection}> $sources
     * @return array{0: list<array{key: string, kind: string, stop: TripStop, source_id: ?int}>, 1: array<int, string>} entries; source stop id → entry key
     */
    private function layout(Collection $targetStops, array $sources): array
    {
        $entries = $targetStops->values()->map(fn (TripStop $s) => ['key' => 't'.$s->id, 'kind' => 'target', 'stop' => $s, 'source_id' => null])->all();
        $map = [];
        foreach ($sources as [$source, $used]) {
            $position = -1;
            foreach ($used as $item) {
                $found = null;
                for ($i = $position + 1; $i < count($entries); $i++) {
                    $candidate = $entries[$i]['stop'];
                    if ($this->samePlace($candidate, $item['stop'])
                        && (! $item['pickup'] || $candidate->allows_pickup)
                        && (! $item['dropoff'] || $candidate->allows_drop_off)) {
                        $found = $i;
                        break;
                    }
                }
                if ($found === null) {
                    $found = $position + 1;
                    array_splice($entries, $found, 0, [['key' => 's'.$item['stop']->id, 'kind' => 'insert', 'stop' => $item['stop'], 'source_id' => $source->id]]);
                }
                $map[$item['stop']->id] = $entries[$found]['key'];
                $position = $found;
            }
        }

        return [$entries, $map];
    }

    /** Same saved location; else, without one on either side, coordinates within movement.merge.distance_km (§12.1). */
    private function samePlace(object $a, object $b): bool
    {
        $aLocation = $a->location_id ?? null;
        $bLocation = $b->location_id ?? null;
        if ($aLocation && $bLocation) {
            return (int) $aLocation === (int) $bLocation;
        }
        if ($a->latitude === null || $a->longitude === null || $b->latitude === null || $b->longitude === null) {
            return false;
        }

        return $this->kilometres((float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude) <= (float) config('movement.merge.distance_km');
    }

    private function kilometres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * 6371.0 * asin(min(1.0, sqrt($h)));
    }

    /** @return Collection<int, array{pickup: int, dropoff: int, pax: int}> spans as 1-based positions in $order */
    private function spans(Collection $bookings, array $order, callable $keyOf): Collection
    {
        return $bookings->toBase()->map(fn (Booking $b) => [
            'pickup' => $order[$keyOf($b, 'pickup')] + 1,
            'dropoff' => $order[$keyOf($b, 'dropoff')] + 1,
            'pax' => $b->passenger_count,
        ])->values();
    }

    /** Request bookings of the source still meet their deadline at the mapped target stop (no insertions). */
    private function deadlinesMet(Trip $target, Collection $bookings, array $map): bool
    {
        $arrivals = $target->stops->mapWithKeys(fn (TripStop $s) => ['t'.$s->id => $s->planned_arrival_at]);
        foreach ($bookings->whereNotNull('request_leg_id') as $booking) {
            $deadline = MovementRequestLeg::query()->whereKey($booking->request_leg_id)->value('required_arrival_at');
            $arrival = $arrivals[$map[$booking->dropoff_stop_id]] ?? null;
            if ($deadline && $arrival && $arrival->gt(CarbonImmutable::parse($deadline, 'UTC'))) {
                return false;
            }
        }

        return true;
    }

    /** Users with an active join booking on more than one of the trips (Revision 14 item 3): their names. */
    private function sameUserConflicts(array $tripIds): Collection
    {
        $userIds = Booking::query()
            ->whereIn('movement_trip_id', $tripIds)
            ->where('source', Booking::SOURCE_JOIN)
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->groupBy('booked_by_user_id')
            ->havingRaw('COUNT(DISTINCT movement_trip_id) > 1')
            ->pluck('booked_by_user_id');

        return User::query()->whereKey($userIds)->orderBy('id')->pluck('name');
    }

    /** §11.6: confirmed request bookings of the leg on allocated trips stay within its passenger count. */
    private function legFits(MovementRequestLeg $leg): bool
    {
        $allocated = (int) Booking::query()->where('request_leg_id', $leg->id)->whereIn('status', Booking::COUNTING_STATUSES)
            ->whereHas('trip', fn ($q) => $q->whereIn('status', Trip::ALLOCATED_STATUSES))->sum('passenger_count');

        return $allocated <= $leg->passenger_count;
    }

    private function maxLoad(Trip $trip): int
    {
        $stops = $trip->stops()->get();
        $sequence = $stops->pluck('sequence', 'id');

        return $this->seats->maxLoad($stops->count(), Booking::query()->where('movement_trip_id', $trip->id)->counting()->get()
            ->map(fn (Booking $b) => ['pickup' => $sequence[$b->pickup_stop_id], 'dropoff' => $sequence[$b->dropoff_stop_id], 'pax' => $b->passenger_count]));
    }

    /**
     * The paired-source warning (Revision 14 item 4): each source's pair and the wait reservations the merge drops.
     *
     * @return list<array{trip: string, pair: string, vehicle_waits: bool, driver_waits: bool, reserved_from: ?string, reserved_until: ?string}>
     */
    private function pairWarnings(Collection $sources, Collection $trips): array
    {
        $warnings = [];
        foreach ($sources as $source) {
            $pair = $source->paired_trip_id ? $trips->get((int) $source->paired_trip_id) : null;
            if (! $pair) {
                continue;
            }
            $waits = $source->vehicle_waits_between || $source->driver_waits_between;
            $span = $waits && $source->hasWindow() && $pair->hasWindow()
                ? [CarbonImmutable::instance($source->blocked_from)->min($pair->blocked_from), CarbonImmutable::instance($source->blocked_until)->max($pair->blocked_until)]
                : null;
            $warnings[] = [
                'trip' => $source->reference_no,
                'pair' => $pair->reference_no,
                'vehicle_waits' => (bool) $source->vehicle_waits_between,
                'driver_waits' => (bool) $source->driver_waits_between,
                'reserved_from' => $span ? MovementTime::toLocal($span[0])->format('Y-m-d H:i') : null,
                'reserved_until' => $span ? MovementTime::toLocal($span[1])->format('Y-m-d H:i') : null,
            ];
        }

        return $warnings;
    }

    /** The target's stops and planned times, to tell whether a merge changed them (who gets trip_merged_target). */
    private function timesOf(Trip $trip): array
    {
        return TripStop::query()->where('movement_trip_id', $trip->id)->orderBy('sequence')->get()
            ->map(fn (TripStop $s) => [$s->id, $s->planned_arrival_at?->getTimestamp(), $s->planned_departure_at?->getTimestamp()])->all();
    }

    /** A fingerprint of everything the preview showed; merge() refuses when it differs (§12.3 rule 1). */
    private function version(array $tripIds): string
    {
        $trips = Trip::query()->whereKey($tripIds)->orderBy('id')->get();
        $stops = TripStop::query()->whereIn('movement_trip_id', $tripIds)->orderBy('movement_trip_id')->orderBy('sequence')->get();
        $bookings = Booking::query()->whereIn('movement_trip_id', $tripIds)->orderBy('id')->get();

        return hash('sha256', json_encode([
            $trips->map(fn (Trip $t) => [$t->id, $t->status, $t->updated_at?->getTimestamp(), $t->paired_trip_id, $t->vehicle_id, $t->driver_id, $t->seat_capacity, $t->planned_departure_at?->getTimestamp()])->all(),
            $stops->map(fn (TripStop $s) => [$s->id, $s->movement_trip_id, $s->sequence, $s->location_id, $s->running_seconds_from_previous, $s->allows_pickup, $s->allows_drop_off, $s->planned_arrival_at?->getTimestamp()])->all(),
            $bookings->map(fn (Booking $b) => [$b->id, $b->movement_trip_id, $b->status, $b->passenger_count, $b->pickup_stop_id, $b->dropoff_stop_id])->all(),
        ]));
    }

    private function result(string $version, array $blockers, array $conflicts, array $sections, array $warnings, ?Trip $target, ?int $durationBefore): array
    {
        $stops = $target ? $target->stops()->get() : collect();
        $sequence = $stops->pluck('sequence', 'id');
        $loads = $target ? $this->seats->loads($stops->count(), Booking::query()->where('movement_trip_id', $target->id)->counting()->get()
            ->map(fn (Booking $b) => ['pickup' => $sequence[$b->pickup_stop_id], 'dropoff' => $sequence[$b->dropoff_stop_id], 'pax' => $b->passenger_count])) : [];

        return [
            'version' => $version,
            'ok' => $blockers === [] && $conflicts === [],
            'blockers' => $blockers,
            'conflicts' => array_values($conflicts),
            'pair_warnings' => $warnings,
            'sections' => $sections,
            'stops' => $stops->map(fn (TripStop $s) => [
                'name' => $s->name,
                'arrival' => $s->planned_arrival_at ? MovementTime::toLocal($s->planned_arrival_at)->format('Y-m-d H:i') : null,
                'departure' => $s->planned_departure_at ? MovementTime::toLocal($s->planned_departure_at)->format('Y-m-d H:i') : null,
            ])->values()->all(),
            'loads' => $loads,
            'seat_capacity' => $target?->seat_capacity,
            'extra_minutes' => $target && $durationBefore !== null && $target->estimated_duration_s !== null ? intdiv($target->estimated_duration_s - $durationBefore, 60) : null,
        ];
    }

    /**
     * Approved request legs with passengers still unallocated whose origin and destination match a pickup and a later
     * drop-off stop of the target, arriving within the tolerance before the deadline (§12.1). They are added with the
     * existing allocation (Revision 14 item 7), not by a merge.
     */
    private function legCandidates(Trip $target, string $day, int $tolerance): array
    {
        [$dayStart, $dayEnd] = MovementTime::localDayBoundsUtc($day);
        $stops = $target->stops->values();
        $sequence = $stops->pluck('sequence', 'id');
        $loads = $this->seats->loads($stops->count(), Booking::query()->where('movement_trip_id', $target->id)->counting()->get()
            ->map(fn (Booking $b) => ['pickup' => $sequence[$b->pickup_stop_id], 'dropoff' => $sequence[$b->dropoff_stop_id], 'pax' => $b->passenger_count]));

        $legs = MovementRequestLeg::query()
            ->whereHas('request', fn ($q) => $q->where('status', MovementRequest::STATUS_APPROVED))
            ->where('required_arrival_at', '>=', $dayStart)->where('required_arrival_at', '<', $dayEnd)
            ->with(['request', 'originLocation', 'destinationLocation'])
            ->orderBy('required_arrival_at')
            ->get();

        $rows = [];
        foreach ($legs as $leg) {
            $remaining = $leg->passenger_count - (int) Booking::query()->where('request_leg_id', $leg->id)->whereIn('status', Booking::COUNTING_STATUSES)
                ->whereHas('trip', fn ($q) => $q->whereIn('status', Trip::ALLOCATED_STATUSES))->sum('passenger_count');
            if ($remaining < 1) {
                continue;
            }
            [$origin, $destination] = [$this->legPlace($leg, 'origin'), $this->legPlace($leg, 'destination')];
            foreach ($stops as $i => $pickup) {
                if (! $pickup->allows_pickup || ! $this->samePlace($pickup, $origin)) {
                    continue;
                }
                $dropoff = $stops->slice($i + 1)->first(fn (TripStop $s) => $s->allows_drop_off && $this->samePlace($s, $destination));
                if (! $dropoff || ! $dropoff->planned_arrival_at) {
                    continue;
                }
                $deadline = CarbonImmutable::instance($leg->required_arrival_at);
                $early = $deadline->getTimestamp() - $dropoff->planned_arrival_at->getTimestamp();
                if ($early < 0 || $early > $tolerance * 60) {
                    continue;
                }
                $rows[] = [
                    'leg' => $leg,
                    'pickup_stop_id' => $pickup->id,
                    'dropoff_stop_id' => $dropoff->id,
                    'remaining' => $remaining,
                    'free_seats' => $target->seat_capacity === null ? null : $this->seats->available((int) $target->seat_capacity, $loads, $pickup->sequence, $dropoff->sequence),
                    'minutes_before_deadline' => intdiv($early, 60),
                ];
                break;
            }
        }

        return $rows;
    }

    /** A request leg end as a place: its saved location, else the coordinates in its Maps link. */
    private function legPlace(MovementRequestLeg $leg, string $end): object
    {
        $location = $leg->{$end.'Location'};
        if ($location) {
            return (object) ['location_id' => $location->id, 'latitude' => $location->latitude, 'longitude' => $location->longitude];
        }
        [$lat, $lng] = Location::coordinatesFromMapsUrl($leg->{$end.'_maps_url'}) ?? [null, null];

        return (object) ['location_id' => null, 'latitude' => $lat, 'longitude' => $lng];
    }
}
