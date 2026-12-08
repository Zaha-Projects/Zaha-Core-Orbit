{{--
    Movement navigation group (plan §16, Revision 4). Shows only the items that exist in the current
    phase, each gated by its permission/policy. "Trips" needs movement.trips.plan (§16, 5A-2). Phase 6: "My bookings" for
    every active user, "Booking management" for
    movement.bookings.manage. Phase 7 (Revision 12): "Overview" replaces the fleet overview, and "Schedule"
    opens the schedule (screen 9); the availability screens are reached from the Overview. Since 5B this
    group is the only transport navigation: the legacy vehicles/drivers items and their sidebar flag are gone (§16).
    Phase 9B: "My trips" (screen 14) only while driver self-service is on and the user drives (TripPolicy::workspaceDriver);
    "Movement settings" for movement.settings.manage (Revision 17 item 1). Phase 9C: "Reports" for movement.reports.view.
--}}
@php
    $movementUser = auth()->user();
    $movementItems = array_values(array_filter([
        $movementUser?->can('viewOverview', \App\Modules\Movement\Models\Vehicle::class) ? ['route' => 'movement.overview', 'match' => ['movement.overview', 'movement.availability.*'], 'icon' => 'fa-gauge', 'label' => __('movement.nav.overview')] : null,
        $movementUser?->can('viewAny', \App\Modules\Movement\Models\Booking::class) ? ['route' => 'movement.schedule', 'match' => ['movement.schedule', 'movement.published.*'], 'icon' => 'fa-calendar-days', 'label' => __('movement.nav.schedule')] : null,
        $movementUser?->can('viewAny', \App\Modules\Movement\Models\Booking::class) ? ['route' => 'movement.bookings.index', 'match' => 'movement.bookings.index', 'icon' => 'fa-ticket', 'label' => __('movement.nav.my_bookings')] : null,
        $movementUser?->can('viewAny', \App\Modules\Movement\Models\MovementRequest::class) ? ['route' => 'movement.requests.index', 'match' => ['movement.requests.index', 'movement.requests.create', 'movement.requests.edit'], 'icon' => 'fa-paper-plane', 'label' => __('movement.nav.my_requests')] : null,
        $movementUser?->can('review', \App\Modules\Movement\Models\MovementRequest::class) ? ['route' => 'movement.requests.review.index', 'match' => 'movement.requests.review.*', 'icon' => 'fa-clipboard-check', 'label' => __('movement.nav.review_queue')] : null,
        $movementUser?->can('manage', \App\Modules\Movement\Models\Booking::class) ? ['route' => 'movement.bookings.manage', 'match' => 'movement.bookings.manage', 'icon' => 'fa-list-check', 'label' => __('movement.nav.booking_management')] : null,
        $movementUser?->can('create', \App\Modules\Movement\Models\Trip::class) ? ['route' => 'movement.trips.index', 'match' => 'movement.trips.*', 'icon' => 'fa-map-location-dot', 'label' => __('movement.nav.trips')] : null,
        $movementUser?->can('viewAny', \App\Modules\Movement\Models\Vehicle::class) ? ['route' => 'movement.vehicles.index', 'match' => 'movement.vehicles.*', 'icon' => 'fa-truck', 'label' => __('movement.nav.fleet')] : null,
        $movementUser?->can('viewAny', \App\Modules\Movement\Models\VehicleType::class) ? ['route' => 'movement.vehicle-types.index', 'match' => 'movement.vehicle-types.*', 'icon' => 'fa-shapes', 'label' => __('movement.nav.vehicle_types')] : null,
        $movementUser?->can('viewAny', \App\Modules\Movement\Models\Driver::class) ? ['route' => 'movement.drivers.index', 'match' => 'movement.drivers.*', 'icon' => 'fa-id-card', 'label' => __('movement.nav.drivers')] : null,
        $movementUser?->can('viewAny', \App\Modules\Movement\Models\Location::class) ? ['route' => 'movement.locations.index', 'match' => 'movement.locations.*', 'icon' => 'fa-location-dot', 'label' => __('movement.nav.locations')] : null,
        $movementUser && app(\App\Modules\Movement\Policies\TripPolicy::class)->workspaceDriver($movementUser) ? ['route' => 'movement.driver.index', 'match' => 'movement.driver.*', 'icon' => 'fa-id-badge', 'label' => __('movement.nav.driver_workspace')] : null,
        $movementUser?->can('viewReports', \App\Modules\Movement\Models\Trip::class) ? ['route' => 'movement.reports.index', 'match' => 'movement.reports.*', 'icon' => 'fa-chart-column', 'label' => __('movement.nav.reports')] : null,
        $movementUser?->can('manageDriverSelfService', \App\Modules\Movement\Models\Trip::class) ? ['route' => 'movement.settings.edit', 'match' => 'movement.settings.*', 'icon' => 'fa-sliders', 'label' => __('movement.nav.settings')] : null,
    ]));
    $movementMenuOpen = request()->routeIs('movement.*');
    $movementMenuId = $movementMenuId ?? 'movementMenu';
@endphp
@if ($movementItems)
    <li class="side-item {{ $movementMenuOpen ? 'selected' : '' }}">
        <a href="#{{ $movementMenuId }}" data-bs-toggle="collapse" aria-expanded="{{ $movementMenuOpen ? 'true' : 'false' }}" aria-controls="{{ $movementMenuId }}"><i class="fas fa-route"></i><span>{{ __('movement.nav.group') }}</span></a>
    </li>
    <li id="{{ $movementMenuId }}" class="collapse {{ $movementMenuOpen ? 'show' : '' }}">
        <ul class="list-unstyled pe-3 mb-2">
            @foreach ($movementItems as $item)
                <li class="side-item {{ request()->routeIs($item['match']) ? 'selected' : '' }}"><a href="{{ route($item['route']) }}"><i class="fas {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span></a></li>
            @endforeach
        </ul>
    </li>
@endif
