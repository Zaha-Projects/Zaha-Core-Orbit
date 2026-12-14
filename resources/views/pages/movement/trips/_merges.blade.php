{{--
    Merge history on the planner (Phase 8B, §12.3–12.4): merges into this trip, with a revert form while §12.4 allows it
    (not reverted, the source still merged into this trip, this trip scheduled or published), and the trip this one was
    merged into. The "Merge trips" link opens screen 13. Revert and merge need trips.merge.
--}}
@php
    $canMerge = auth()->user()->can('merge', $trip);
    $mergeableNow = in_array($trip->status, \App\Modules\Movement\Models\Trip::MERGEABLE_STATUSES, true);
@endphp
@if($canMerge || $mergesIn->isNotEmpty() || $mergedInto)
<div class="card event-card mb-4" id="trip-merges" data-trip-merges>
    <div class="card-body d-flex flex-column gap-3">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <h2 class="event-section-title mb-0"><i class="fas fa-object-group"></i> {{ __('movement.merge.history') }}</h2>
            @if($canMerge && $mergeableNow)
                <a class="btn btn-sm btn-outline-primary" href="{{ route('movement.trips.merge', $trip) }}" data-merge-link><i class="fas fa-object-group"></i> {{ __('movement.merge.open') }}</a>
            @endif
        </div>
        @if($mergedInto)
            <div class="alert alert-info mb-0" role="status" data-merged-into>
                {{ __('movement.merge.merged_into', ['trip' => $mergedInto->target?->reference_no, 'date' => $local($mergedInto->merged_at)]) }}
                @if($mergedInto->target && auth()->user()->can('view', $mergedInto->target))
                    <a href="{{ route('movement.trips.show', $mergedInto->target) }}">{{ __('movement.merge.open_target') }}</a>
                @endif
            </div>
        @endif
        @if($mergesIn->isEmpty())
            <div class="small text-muted">{{ __('movement.merge.no_history') }}</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>{{ __('movement.merge.source') }}</th><th>{{ __('movement.merge.merged_at') }}</th><th>{{ __('movement.merge.reason') }}</th><th>{{ __('movement.merge.state') }}</th></tr></thead>
                    <tbody>
                    @foreach($mergesIn as $merge)
                        @php($revertable = $canMerge && ! $merge->isReverted() && $mergeableNow && $merge->source?->status === 'merged' && (int) $merge->source?->merged_into_trip_id === (int) $trip->id)
                        <tr data-merge-row="{{ $merge->id }}">
                            <td>{{ $merge->source?->reference_no }}</td>
                            <td>{{ $local($merge->merged_at) }} · {{ $merge->merger?->name ?? '—' }}</td>
                            <td>{{ $merge->reason }}</td>
                            <td>
                                @if($merge->isReverted())
                                    {{ __('movement.merge.reverted_on', ['date' => $local($merge->reverted_at), 'reason' => $merge->revert_reason]) }}
                                @elseif($revertable)
                                    <form method="POST" action="{{ route('movement.trips.merges.revert', [$trip, $merge]) }}" class="d-flex gap-2" data-confirm="{{ __('movement.merge.confirm_revert') }}" data-merge-revert>
                                        @csrf
                                        <input class="form-control form-control-sm" name="reason" maxlength="2000" required placeholder="{{ __('movement.merge.revert_reason') }}" aria-label="{{ __('movement.merge.revert_reason') }}">
                                        <button class="btn btn-sm btn-outline-danger text-nowrap">{{ __('movement.merge.revert') }}</button>
                                    </form>
                                @else
                                    {{ __('movement.merge.active') }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endif
