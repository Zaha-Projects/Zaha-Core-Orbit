@php
    $isArabic = app()->getLocale() === 'ar';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isArabic ? 'rtl' : 'ltr' }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', __('app.common.app_name')))</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ $isArabic ? 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css' : 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/theme/css/Theme.min.css') }}">
    <style>
        html, body { background: #f4f6fb; min-height: 100%; }
        body { font-family: 'Cairo', system-ui, sans-serif; }
        .public-header { background: #fff; border-bottom: 1px solid #e5e7eb; }
        .public-header .brand-logo { height: 36px; }
    </style>
    @stack('styles')
</head>
<body class="{{ $isArabic ? 'dir-rtl' : 'dir-ltr' }}">
<header class="public-header">
    <div class="container d-flex align-items-center justify-content-between py-2 gap-2">
        <a href="{{ route('guides.index') }}" class="d-flex align-items-center gap-2 text-decoration-none text-reset">
            <img class="brand-logo" src="{{ \App\Support\AssetVersion::url('assets/theme/logos/logo2.svg') }}" alt="{{ __('app.common.app_name') }}">
            <span class="fw-semibold">{{ config('app.name', __('app.common.app_name')) }}</span>
        </a>
        <a href="{{ route('login') }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-right-to-bracket me-1"></i> {{ __('guides.login') }}</a>
    </div>
</header>
<main>
    @yield('content')
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>
