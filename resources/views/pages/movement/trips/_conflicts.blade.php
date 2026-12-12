{{-- Conflicts panel (§13.5, §13.6, Revision 6): everything that blocks draft → scheduled, including "not yet checked". --}}
<div class="card event-card mb-4" id="trip-conflicts">
    <div class="card-body">
        <h2 class="event-section-title"><i class="fas fa-triangle-exclamation"></i> {{ __('movement.trips.conflicts_title') }}</h2>
        @if($conflicts === [])
            <div class="alert alert-success mb-0" role="status" data-conflicts-none>{{ __('movement.trips.conflicts_none') }}</div>
        @else
            <ul class="list-unstyled mb-0" data-conflicts>
                @foreach($conflicts as $conflict)
                    @php($pending = $conflict['code'] === 'availability_not_checked')
                    <li class="alert {{ $pending ? 'alert-warning' : 'alert-danger' }} py-2 mb-2" data-conflict-code="{{ $conflict['code'] }}">
                        <i class="fas {{ $pending ? 'fa-hourglass-half' : 'fa-circle-xmark' }}"></i>
                        @if($pending)<strong>{{ __('movement.trips.not_yet_checked') }}:</strong>@endif
                        {{ $conflict['message'] }}
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
