{{-- Evaluation dashboard: one tab per evaluated module (plan §3.5). --}}
@php $activeModule = $activeModule ?? 'monthly_activity'; @endphp
<nav class="mb-4" aria-label="{{ __('evaluation.reports.tabs_label') }}">
    <ul class="nav gap-2 flex-wrap" data-module-tabs>
        <li class="nav-item"><a class="btn btn-sm {{ $activeModule === 'monthly_activity' ? 'btn-primary' : 'btn-outline-primary' }}" @if($activeModule === 'monthly_activity') aria-current="page" @endif href="{{ route('evaluations.dashboard') }}"><i class="fas fa-layer-group me-1" aria-hidden="true"></i>{{ __('evaluation.reports.tabs.monthly_activity') }}</a></li>
        @foreach (['bazaar' => 'fa-store', 'ramadan_iftar' => 'fa-moon'] as $tabModule => $icon)
            <li class="nav-item"><a class="btn btn-sm {{ $activeModule === $tabModule ? 'btn-primary' : 'btn-outline-primary' }}" @if($activeModule === $tabModule) aria-current="page" @endif href="{{ route('evaluations.dashboard.subject', $tabModule) }}"><i class="fas {{ $icon }} me-1" aria-hidden="true"></i>{{ __('evaluation.reports.tabs.'.$tabModule) }}</a></li>
        @endforeach
        @can('movement.reports.view')
            <li class="nav-item"><a class="btn btn-sm {{ $activeModule === 'movement' ? 'btn-primary' : 'btn-outline-primary' }}" @if($activeModule === 'movement') aria-current="page" @endif href="{{ route('evaluations.dashboard.movement') }}"><i class="fas fa-bus me-1" aria-hidden="true"></i>{{ __('evaluation.reports.tabs.movement') }}</a></li>
        @endcan
    </ul>
</nav>
