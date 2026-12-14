@extends(auth()->check() ? 'layouts.app' : 'layouts.public')

@section('title', $page['title'].' — '.__('guides.guides.'.$meta['key'].'.title'))
@section('content')
@include('pages.guides._styles')
<div class="container guide-shell py-4" id="guide-top" data-guide-page="{{ $meta['key'] }}">
    <div class="guide-topbar">
        <a href="{{ route('guides.show', $meta['key']) }}" class="btn btn-outline-secondary btn-sm" data-guide-back><i class="fas fa-arrow-right me-1"></i> {{ __('guides.back_to_contents') }}</a>
        <nav aria-label="breadcrumb"><ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('guides.index') }}">{{ __('guides.title') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('guides.show', $meta['key']) }}">{{ __('guides.guides.'.$meta['key'].'.title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('guides.chapter_of', ['number' => $page['number'], 'total' => $page['total']]) }}</li>
        </ol></nav>
    </div>

    <div class="row g-4">
        @if(count($page['sections']) > 1)
            <aside class="col-lg-3 order-lg-2 d-none d-lg-block">
                <div class="card guide-toc"><div class="card-body p-2">
                    <div class="fw-semibold small text-muted px-2 mb-1">{{ __('guides.on_this_page') }}</div>
                    @foreach($page['sections'] as $section)<a href="#{{ $section['id'] }}">{{ $section['title'] }}</a>@endforeach
                </div></div>
            </aside>
        @endif
        <div class="{{ count($page['sections']) > 1 ? 'col-lg-9' : 'col-12' }} order-lg-1">
            <article class="card"><div class="card-body p-3 p-md-4 guide-content">{!! $page['html'] !!}</div></article>

            <nav class="d-flex flex-wrap justify-content-between gap-2 mt-3" data-guide-pager>
                @if($page['previous'])
                    <a class="btn btn-outline-primary" href="{{ route('guides.chapter', [$meta['key'], $page['previous']['slug']]) }}"><i class="fas fa-arrow-right me-1"></i> {{ __('guides.previous') }}: {{ $page['previous']['title'] }}</a>
                @else<span></span>@endif
                <a class="btn btn-light border" href="#guide-top"><i class="fas fa-arrow-up me-1"></i> {{ __('guides.top') }}</a>
                @if($page['next'])
                    <a class="btn btn-primary" href="{{ route('guides.chapter', [$meta['key'], $page['next']['slug']]) }}">{{ __('guides.next') }}: {{ $page['next']['title'] }} <i class="fas fa-arrow-left ms-1"></i></a>
                @else<span></span>@endif
            </nav>
        </div>
    </div>
</div>
@if(str_contains($page['html'], 'class="mermaid"'))
@push('scripts')
<script type="module">
    import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';
    mermaid.initialize({ startOnLoad: true, securityLevel: 'strict' });
</script>
@endpush
@endif
@endsection
