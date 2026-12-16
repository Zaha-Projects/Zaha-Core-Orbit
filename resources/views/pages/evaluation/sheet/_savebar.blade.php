{{-- Sticky save bar of a sheet form. $note: help text; $cancel: URL. --}}
<div class="im-savebar p-3 mt-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="small text-muted"><i class="fas fa-circle-info me-1" aria-hidden="true"></i>{{ $note }}</div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="{{ $cancel }}">إلغاء</a>
        <button type="submit" class="btn btn-primary px-4" data-sheet-submit><i class="fas fa-floppy-disk me-1" aria-hidden="true"></i> حفظ</button>
    </div>
</div>
