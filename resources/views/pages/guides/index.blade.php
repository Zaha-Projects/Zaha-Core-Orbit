@extends(auth()->check() ? 'layouts.app' : 'layouts.public')

@section('title', __('guides.title'))
@section('content')
@include('pages.guides._styles')
<div class="container guide-shell py-4" data-guides>
    <div class="guide-topbar">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : (auth()->check() ? route('dashboard') : url('/')) }}" class="btn btn-outline-secondary btn-sm" data-guide-back><i class="fas fa-arrow-right me-1"></i> {{ __('guides.back') }}</a>
    </div>
    <div class="mb-4">
        <h1 class="h3 mb-1">{{ __('guides.title') }}</h1>
        <p class="text-muted mb-0">{{ __('guides.subtitle') }}</p>
    </div>
    <div class="row g-3">
        @foreach($guides as $key => $guide)
            <div class="col-12 col-md-6 col-xl-4">
                <a href="{{ route('guides.show', $key) }}" class="card guide-card h-100 text-decoration-none text-reset" data-guide="{{ $key }}">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="guide-chapter-number"><i class="{{ $guide['icon'] }}"></i></span>
                            <h2 class="h5 mb-0">{{ __('guides.guides.'.$key.'.title') }}</h2>
                        </div>
                        <p class="text-muted small flex-grow-1 mb-3">{{ __('guides.guides.'.$key.'.description') }}</p>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="badge text-bg-light border">{{ __('guides.chapters_count', ['count' => $guide['count']]) }}</span>
                            <span class="btn btn-sm btn-primary">{{ __('guides.open') }}</span>
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
</div>
@endsection
