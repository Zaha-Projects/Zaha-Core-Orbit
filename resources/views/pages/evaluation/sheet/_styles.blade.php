{{-- Sheet pages reuse the impact styles (.impact-page) and add the tab bar and rating rows. --}}
@include('pages.evaluation.impact._styles')
@push('styles')<style>
.sheet-page .sh-tabs{display:flex;flex-wrap:wrap;gap:.5rem;margin:0;padding:0;list-style:none}
.sheet-page .sh-tabs a{display:flex;align-items:center;gap:.5rem;min-height:44px;padding:.45rem .9rem;border-radius:14px;background:#fff;color:#334155;text-decoration:none;font-weight:600;box-shadow:0 4px 14px rgba(15,23,42,.05);border:1px solid transparent}
.sheet-page .sh-tabs a:hover{border-color:rgba(0,169,196,.35)}
/* !important: evaluation-visual-identity.css forces the link colour with !important (specificity 0,3,2), so this selector must be stronger. */
.sheet-page .sh-tabs li a[aria-current=page][href]{background:var(--imdark);color:#fff!important}
.sheet-page .sh-tabs a[aria-current=page] .im-pill{background:rgba(255,255,255,.18);color:#fff}
.sheet-page .sh-tabs .im-pill{min-width:auto;font-size:.72rem;padding:.12rem .5rem}
.sheet-page .sh-tabs a:focus-visible,.sheet-page .btn:focus-visible{outline:3px solid var(--im2);outline-offset:2px}
.sheet-page .sh-sub{border:1px solid rgba(0,169,196,.14);border-radius:16px;padding:1rem;background:#fff}
.sheet-page .sh-sub+.sh-sub{margin-top:.75rem}
.sheet-page .sh-tag{display:inline-block;font-weight:700;color:var(--imdark)}
.sheet-page .sh-owner{display:inline-block;font-size:.75rem;color:#475569;background:#f1f5f9;border-radius:6px;padding:.1rem .5rem;white-space:nowrap}
.sheet-page .sh-off td:not(:first-child){opacity:.45}
.sheet-page .sh-weights{display:flex;flex-wrap:wrap;gap:.5rem}
.sheet-page .sh-weights span{background:var(--imsoft);color:var(--imdark);border-radius:999px;padding:.2rem .7rem;font-size:.8rem;font-weight:600}
.sheet-page .sh-hint{font-size:.75rem;color:#475569}
.sheet-page .sh-hint button{padding:0 .25rem;font-size:.75rem;vertical-align:baseline}
.sheet-page .sh-axis{border:0;border-radius:16px;box-shadow:0 8px 24px rgba(15,23,42,.06);height:100%}
.sheet-page .sh-axis .sh-score{font-size:1.9rem;font-weight:800;font-variant-numeric:tabular-nums}
.sheet-page .sh-flags li{margin-bottom:.5rem}
.sheet-page fieldset[disabled] .form-select,.sheet-page fieldset[disabled] .form-control{background-color:#f8fafc}
.sheet-page .table .form-select{min-width:170px}
</style>@endpush
