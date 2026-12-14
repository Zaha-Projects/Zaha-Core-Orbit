@extends(auth()->check() ? 'layouts.app' : 'layouts.public')

@section('title', __('guides.guides.'.$meta['key'].'.title'))
@section('content')
@include('pages.guides._styles')
<div class="container guide-shell py-4" data-guide-contents="{{ $meta['key'] }}">
    <div class="guide-topbar">
        <a href="{{ route('guides.index') }}" class="btn btn-outline-secondary btn-sm" data-guide-back><i class="fas fa-arrow-right me-1"></i> {{ __('guides.back_to_guides') }}</a>
        <nav aria-label="breadcrumb"><ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('guides.index') }}">{{ __('guides.title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('guides.guides.'.$meta['key'].'.title') }}</li>
        </ol></nav>
    </div>
    <div class="mb-4">
        <h1 class="h3 mb-1"><i class="{{ $meta['icon'] }} me-1"></i> {{ __('guides.guides.'.$meta['key'].'.title') }}</h1>
        <p class="text-muted mb-0">{{ __('guides.guides.'.$meta['key'].'.description') }}</p>
    </div>
    <div class="list-group">
        @foreach($chapters as $chapter)
            <a href="{{ route('guides.chapter', [$meta['key'], $chapter['slug']]) }}" class="list-group-item list-group-item-action d-flex gap-3 align-items-start py-3" data-guide-chapter="{{ $chapter['slug'] }}">
                <span class="guide-chapter-number">{{ $loop->iteration }}</span>
                <span class="flex-grow-1">
                    <span class="d-block fw-semibold">{{ $chapter['title'] }}</span>
                    @if($chapter['summary'] !== '')<span class="d-block text-muted small mt-1">{{ $chapter['summary'] }}</span>@endif
                </span>
                <span class="text-primary small text-nowrap align-self-center">{{ __('guides.read') }} <i class="fas fa-arrow-left ms-1"></i></span>
            </a>
        @endforeach
    </div>
</div>
@endsection
