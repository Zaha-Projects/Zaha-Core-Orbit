<?php

namespace App\Modules\Movement\Http\Controllers\Trips;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Http\Requests\Trips\MergeTripRequest;
use App\Modules\Movement\Http\Requests\Trips\RevertTripMergeRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripMerge;
use App\Modules\Movement\Services\TripMergeService;
use Illuminate\Http\Request;

/**
 * Merge screen 13 (plan §12, §16; Phase 8B, Revisions 14–15), all under movement.trips.merge (TripPolicy::merge):
 * - show: the target's ranked candidates (§12.1) and, once trips are chosen, the preview (stops, times, section loads,
 *   new sections needing minutes, blockers, conflicts and the paired-source warning). The preview runs the whole merge
 *   under locks and rolls it back, so it writes nothing.
 * - store: confirm with a reason; refused when a trip changed since the preview, or when anything blocks.
 * - revert: one merge into this trip, with a reason, while §12.4 allows it.
 * TripMergeService re-checks everything; this controller only parses input and reports.
 */
class TripMergeController extends Controller
{
    public function __construct(private TripMergeService $merges)
    {
    }

    public function show(Request $request, Trip $trip)
    {
        $this->authorize('merge', $trip);
        $input = $request->validate([
            'sources' => ['nullable', 'array', 'max:10'],
            'sources.*' => ['integer', 'distinct'],
            'minutes' => ['nullable', 'array'],
            'minutes.*' => ['nullable', 'integer', 'min:1', 'max:600'],
        ]);
        $sources = array_map('intval', $input['sources'] ?? []);
        $minutes = array_map('intval', array_filter($input['minutes'] ?? [], fn ($v) => $v !== null && $v !== ''));

        $preview = null;
        $previewError = null;
        if ($sources !== [] && in_array($trip->status, Trip::MERGEABLE_STATUSES, true)) {
            try {
                $preview = $this->merges->preview($trip, $sources, $request->user(), $minutes);
            } catch (IllegalMovementTransition $e) {
                $previewError = $e->getMessage();
            }
        }

        $trip->load(['stops', 'vehicle.vehicleType']);

        return view('pages.movement.trips.merge', [
            'trip' => $trip,
            'mergeable' => in_array($trip->status, Trip::MERGEABLE_STATUSES, true),
            'candidates' => $this->merges->candidatesFor($trip),
            'selected' => $sources,
            'minutes' => $minutes,
            'preview' => $preview,
            'previewError' => $previewError,
            'sourceTrips' => Trip::query()->whereKey($sources)->orderBy('id')->get(),
        ]);
    }

    public function store(MergeTripRequest $request, Trip $trip)
    {
        $back = fn () => redirect()->route('movement.trips.merge', ['trip' => $trip, 'sources' => $request->sources(), 'minutes' => $request->minutes()]);
        try {
            $preview = $this->merges->preview($trip, $request->sources(), $request->user(), $request->minutes());
            if ($preview['pair_warnings'] !== [] && ! $request->boolean('acknowledge_pairing')) {
                return $back()->withErrors(['acknowledge_pairing' => __('movement.merge.acknowledge_required')]);
            }
            $this->merges->merge($trip, $request->sources(), $request->user(), $request->validated()['reason'], $request->validated()['version'], $request->minutes());
        } catch (IllegalMovementTransition $e) {
            return $back()->withErrors(['merge' => $e->getMessage()])->withInput();
        }

        return redirect()->route('movement.trips.show', $trip)->with('success', __('movement.merge.flash.merged'));
    }

    public function revert(RevertTripMergeRequest $request, Trip $trip, TripMerge $merge)
    {
        abort_unless((int) $merge->target_trip_id === (int) $trip->id, 404);
        try {
            $this->merges->revert($merge, $request->user(), $request->validated()['reason']);
        } catch (IllegalMovementTransition $e) {
            return redirect()->route('movement.trips.show', $trip)->withErrors(['merge' => $e->getMessage()])->withInput();
        }

        return redirect()->route('movement.trips.show', $trip)->with('success', __('movement.merge.flash.reverted'));
    }
}
