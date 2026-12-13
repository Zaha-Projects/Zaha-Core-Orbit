@extends('layouts.app')

@section('title', __('reference_data.title'))
@section('content')
<div class="container py-4" data-reference-hub>
    <div class="mb-4">
        <h1 class="h3 mb-1">{{ __('reference_data.title') }}</h1>
        <p class="text-muted mb-0">{{ __('reference_data.subtitle') }}</p>
    </div>
    @foreach($sections as $section => $items)
        <section class="mb-4" data-reference-section="{{ $section }}">
            <h2 class="h5 mb-3">{{ __('reference_data.sections.'.$section) }}</h2>
            <div class="row g-3">
                @foreach($items as $key => $item)
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="card h-100" data-reference-item="{{ $key }}">
                            <div class="card-body d-flex flex-column">
                                <h3 class="h6"><i class="{{ $item['icon'] }} me-1"></i> {{ __('reference_data.items.'.$key.'.title') }}</h3>
                                <p class="text-muted small flex-grow-1">{{ __('reference_data.items.'.$key.'.description') }}</p>
                                <a class="btn btn-sm btn-outline-primary align-self-start" href="{{ route($item['route']) }}">{{ __('reference_data.open') }}</a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
@endsection
