@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $theme = session('ui.theme', 'light');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8" />
    <meta http-equiv="x-ua-compatible" content="IE=edge" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ config('app.name', __('app.common.app_name')) }}</title>

    <link rel="shortcut icon" type="image/x-icon" href="{{ \App\Support\AssetVersion::url('assets/images/favicon.ico') }}" />
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/css/bootstrap.min.css') }}" />
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/vendors/css/vendors.min.css') }}" />
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/css/theme.min.css') }}" />
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url('assets/css/zaha-duralux-overrides.min.css') }}" />
</head>
<body class="{{ $theme === 'dark' ? 'app-skin-dark' : 'app-skin-light' }}">
    <main class="auth-minimal-wrapper">
        <div class="auth-minimal-inner">
            <div class="minimal-card-wrapper">
                <div class="card mb-4 mt-5 mx-4 mx-sm-0 position-relative">
                    <div class="wd-50 bg-white p-2 rounded-circle shadow-lg position-absolute translate-middle top-0 start-50">
                        <img src="{{ \App\Support\AssetVersion::url('assets/images/logo-abbr.png') }}" alt="{{ __('app.common.app_name') }}" class="img-fluid">
                    </div>
                    <div class="card-body p-sm-5 text-center">
                        <h1 class="h4 mt-3 mb-2">{{ __('app.common.app_name') }}</h1>
                        {{-- Business rule refused the action (abort(422, message)): show the message, not the generic English page. --}}
                        <p class="text-muted mb-4" role="alert">{{ (isset($exception) && filled($exception->getMessage())) ? $exception->getMessage() : __('app.common.action_not_allowed_now') }}</p>
                        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="btn btn-primary px-4">{{ __('app.common.back') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="{{ \App\Support\AssetVersion::url('assets/vendors/js/vendors.min.js') }}"></script>
    <script src="{{ \App\Support\AssetVersion::url('assets/js/common-init.min.js') }}"></script>
</body>
</html>
