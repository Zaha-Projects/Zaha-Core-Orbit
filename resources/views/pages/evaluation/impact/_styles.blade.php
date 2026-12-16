{{-- Shared styles of the impact pages; colours come from the evaluation visual identity. --}}
@push('styles')<style>
.impact-page{--im:var(--zaha-evaluation-primary,#00a9c4);--im2:var(--zaha-evaluation-secondary,#2fc9e2);--imsoft:var(--zaha-evaluation-soft,#e9fbfe);--imdark:var(--zaha-evaluation-dark,#007f94);--good:#16a34a;--warn:#d97706;--bad:#dc2626}
.impact-page .im-hero{background:linear-gradient(135deg,var(--im),var(--im2));color:#fff;border:0;border-radius:22px;box-shadow:0 16px 38px rgba(0,169,196,.2);overflow:hidden;position:relative}
.impact-page .im-hero:after{content:"";position:absolute;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.12);inset-inline-end:-50px;top:-80px}
.impact-page .im-hero .im-hero-body{position:relative;z-index:1}
.impact-page .im-hero a:not(.btn){color:#fff!important;text-decoration:underline}
.impact-page .im-panel{border:0;border-radius:18px;box-shadow:0 8px 26px rgba(15,23,42,.06)}
.impact-page .im-stat{border:0;border-radius:16px;box-shadow:0 8px 24px rgba(15,23,42,.06);height:100%}
.impact-page .im-icon{width:44px;height:44px;flex:0 0 44px;display:grid;place-items:center;border-radius:13px;color:var(--imdark);background:var(--imsoft)}
.impact-page .im-code{display:inline-block;font-size:.72rem;font-weight:700;letter-spacing:.03em;color:var(--imdark);background:var(--imsoft);border-radius:6px;padding:.1rem .45rem;direction:ltr}
.impact-page .im-pill{display:inline-flex;align-items:center;justify-content:center;min-width:64px;padding:.28rem .65rem;border-radius:999px;font-weight:700;font-size:.82rem;font-variant-numeric:tabular-nums}
.impact-page .im-good{color:var(--good);background:rgba(22,163,74,.1)}
.impact-page .im-warn{color:var(--warn);background:rgba(217,119,6,.12)}
.impact-page .im-bad{color:var(--bad);background:rgba(220,38,38,.1)}
.impact-page .im-none{color:#64748b;background:#f1f5f9}
.impact-page .im-bar{height:8px;border-radius:99px;background:#e2e8f0;overflow:hidden}
.impact-page .im-bar>span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,var(--im),var(--im2));transition:width .25s ease}
.impact-page .im-table th{font-size:.78rem;color:#64748b;font-weight:700;white-space:nowrap;background:#f8fafc}
.impact-page .im-table td{vertical-align:middle}
.impact-page .im-values{font-size:.74rem;color:#64748b;white-space:nowrap;font-variant-numeric:tabular-nums;margin-top:.25rem}
.impact-page .im-empty{padding:3rem 1rem;text-align:center;color:#64748b}
.impact-page .im-measure{border:1px solid rgba(0,169,196,.14);border-radius:16px;transition:border-color .2s,box-shadow .2s}
.impact-page .im-measure:focus-within{border-color:var(--im);box-shadow:0 0 0 .2rem rgba(0,169,196,.12)}
.impact-page .im-savebar{position:sticky;bottom:0;z-index:5;background:#fff;border-top:1px solid #e2e8f0;border-radius:16px;box-shadow:0 -8px 24px rgba(15,23,42,.06)}
.impact-page input[type=number]{font-variant-numeric:tabular-nums}
@media (prefers-reduced-motion:reduce){.impact-page .im-bar>span,.impact-page .im-measure{transition:none}}
</style>@endpush
