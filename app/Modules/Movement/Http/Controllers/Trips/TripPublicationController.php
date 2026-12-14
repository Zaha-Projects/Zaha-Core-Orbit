<?php

namespace App\Modules\Movement\Http\Controllers\Trips;

use App\Http\Controllers\Controller;
use App\Modules\Movement\Exceptions\IllegalMovementTransition;
use App\Modules\Movement\Http\Requests\Trips\CancelTripRequest;
use App\Modules\Movement\Http\Requests\Trips\PublishTripRequest;
use App\Modules\Movement\Http\Requests\Trips\ScheduleTripRequest;
use App\Modules\Movement\Http\Requests\Trips\UnpublishTripRequest;
use App\Modules\Movement\Http\Requests\Trips\UnscheduleTripRequest;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\TripSchedulingService;

/**
 * Trip lifecycle actions (plan §15.3): draft → scheduled and scheduled → draft (trips.publish, Revision 6);
 * scheduled → published and back (trips.publish, Phase 6, Revision 10); draft/scheduled/published → cancelled
 * (trips.cancel).
 */
class TripPublicationController extends Controller
{
    public function __construct(private TripSchedulingService $trips)
    {
    }

    public function schedule(ScheduleTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->schedule($trip, $request->user()), 'movement.trips.flash.scheduled');
    }

    public function unschedule(UnscheduleTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->unschedule($trip, $request->user()), 'movement.trips.flash.unscheduled');
    }

    public function publish(PublishTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->publish($trip, $request->user()), 'movement.trips.flash.published');
    }

    public function unpublish(UnpublishTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->unpublish($trip, $request->user()), 'movement.trips.flash.unpublished');
    }

    public function cancel(CancelTripRequest $request, Trip $trip)
    {
        return $this->run($trip, fn () => $this->trips->cancel($trip, $request->user(), $request->validated()['reason']), 'movement.trips.flash.cancelled');
    }

    private function run(Trip $trip, callable $transition, string $successKey)
    {
        try {
            $transition();
        } catch (IllegalMovementTransition $e) {
            return redirect()->route('movement.trips.show', $trip)->withErrors(['trip' => $e->getMessage()])->withInput();
        }

        return redirect()->route('movement.trips.show', $trip)->with('success', __($successKey));
    }
}
