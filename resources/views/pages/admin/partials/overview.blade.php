{{-- Super-admin overview (release plan §4): what waits for action, execution and evaluation per module, Movement
     indicators, data alerts. Figures: App\Services\Dashboard\AdminOverviewService. --}}
@php($movementFormat = fn ($value, $type) => \App\Modules\Movement\Services\MovementReportService::format($value, $type))
<section class="mb-4" data-admin-overview>
    @foreach($overview['alerts'] as $alert)
        <div class="alert alert-warning py-2" role="alert"><i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i>{{ $alert }}</div>
    @endforeach

    <h2 class="h5 mb-3">{{ __('app.admin_overview.pending_title') }}</h2>
    <div class="row g-3 mb-4">
        @foreach($overview['pending'] as $item)
            <div class="col-6 col-lg">
                <a class="card h-100 text-decoration-none text-reset" href="{{ $item['route'] }}" data-admin-pending="{{ $item['key'] }}">
                    <div class="card-body">
                        <div class="text-muted small">{{ __('app.admin_overview.pending.'.$item['key']) }}</div>
                        <div class="fs-3 fw-bold {{ $item['value'] > 0 ? 'text-warning' : '' }}">{{ $item['value'] }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="row g-4 mb-2">
        <div class="col-xl-7">
            <div class="card h-100">
                <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                    <span>{{ __('app.admin_overview.modules_title') }}</span>
                    <a class="small" href="{{ route('evaluations.dashboard') }}">{{ __('app.admin_overview.evaluation_dashboard') }}</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr>
                            <th scope="col">{{ __('app.admin_overview.columns.module') }}</th>
                            @foreach(['executed', 'awaiting', 'evaluated_30d', 'closed'] as $column)<th scope="col" class="text-end">{{ __('app.admin_overview.columns.'.$column) }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach($overview['modules'] as $module)
                                <tr data-admin-module="{{ $module['type'] }}">
                                    <td>{{ __('evaluation.subjects.types.'.$module['type']) }}</td>
                                    @foreach(['executed', 'awaiting', 'evaluated_30d', 'closed'] as $column)<td class="text-end">{{ $module[$column] }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @if($overview['movement'] !== null)
            <div class="col-xl-5">
                <div class="card h-100">
                    <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                        <span>{{ __('app.admin_overview.movement_title') }}</span>
                        <a class="small" href="{{ route('evaluations.dashboard.movement') }}">{{ __('app.admin_overview.details') }}</a>
                    </div>
                    <div class="card-body">
                        <div class="row g-2">
                            @foreach($overview['movement'] as $indicator)
                                <div class="col-6" data-admin-movement="{{ $indicator['key'] }}">
                                    <div class="text-muted small">{{ __('movement.reports.kpi.'.$indicator['key'].'.name') }}</div>
                                    <div class="fs-5 fw-bold" dir="ltr">{{ $movementFormat($indicator['value'], $indicator['type']) }}</div>
                                </div>
                            @endforeach
                        </div>
                        <p class="small text-muted mb-0 mt-2">{{ __('app.admin_overview.movement_note') }}</p>
                    </div>
                </div>
            </div>
        @endif
    </div>
</section>
