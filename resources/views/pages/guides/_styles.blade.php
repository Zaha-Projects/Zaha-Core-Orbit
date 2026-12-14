@push('styles')
<style>
    .guide-shell { max-width: 1180px; }
    .guide-topbar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: 1.25rem; }
    .guide-topbar .breadcrumb { margin: 0; font-size: .9rem; }
    .guide-card { transition: box-shadow .15s ease, transform .15s ease; }
    .guide-card:hover { box-shadow: 0 .5rem 1.25rem rgba(0, 0, 0, .08); transform: translateY(-2px); }
    .guide-chapter-number { width: 2.25rem; height: 2.25rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; background: var(--bs-primary-bg-subtle, #e7f0ff); color: var(--bs-primary, #0d6efd); }
    .guide-content { font-size: 1.02rem; line-height: 1.9; }
    .guide-content h1 { font-size: 1.6rem; margin-bottom: 1rem; }
    .guide-content h2 { font-size: 1.3rem; margin-top: 2.25rem; padding-top: .75rem; border-top: 1px solid var(--bs-border-color, #dee2e6); scroll-margin-top: 90px; }
    .guide-content h3 { font-size: 1.1rem; margin-top: 1.5rem; scroll-margin-top: 90px; }
    .guide-content a[id] { scroll-margin-top: 90px; }
    .guide-content p, .guide-content li { max-width: 78ch; }
    .guide-content .guide-figure { display: block; margin: 1rem 0 .25rem; }
    .guide-content .guide-figure img { border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem; box-shadow: 0 .25rem .75rem rgba(0, 0, 0, .06); max-height: 560px; }
    .guide-content img + em, .guide-content .guide-figure + em { display: block; color: var(--bs-secondary-color, #6c757d); font-size: .85rem; }
    .guide-content blockquote { border-inline-start: 4px solid var(--bs-warning, #ffc107); background: var(--bs-warning-bg-subtle, #fff8e1); padding: .75rem 1rem; border-radius: .375rem; }
    .guide-content blockquote p:last-child { margin-bottom: 0; }
    .guide-content code { background: var(--bs-tertiary-bg, #f1f3f5); padding: .1rem .35rem; border-radius: .25rem; font-size: .88em; }
    .guide-content pre code { display: block; padding: .75rem; direction: ltr; text-align: left; overflow-x: auto; }
    .guide-content .mermaid { direction: ltr; text-align: center; background: var(--bs-body-bg, #fff); border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem; padding: 1rem; margin: 1rem 0; overflow-x: auto; }
    .guide-content [data-guide-external] { color: inherit; text-decoration: none; cursor: default; }
    .guide-toc { position: sticky; top: 90px; max-height: calc(100vh - 110px); overflow-y: auto; }
    .guide-toc a { display: block; padding: .3rem .5rem; border-radius: .25rem; text-decoration: none; color: inherit; font-size: .9rem; }
    .guide-toc a:hover { background: var(--bs-tertiary-bg, #f1f3f5); }
</style>
@endpush
