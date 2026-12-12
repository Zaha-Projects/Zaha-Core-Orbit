{{-- Booking pages (Phase 6B): shared styles, the datetime pickers and movement-bookings.js, served through AssetVersion (no asset build). --}}
@include('pages.movement.partials.assets')
@push('scripts')
    <script src="{{ \App\Support\AssetVersion::url('assets/js/pages/movement-bookings.js') }}"></script>
@endpush
