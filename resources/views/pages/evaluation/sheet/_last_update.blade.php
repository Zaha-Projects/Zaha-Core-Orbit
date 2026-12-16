@if ($model?->updated_at)
    <div class="small text-muted mt-3"><i class="fas fa-clock-rotate-left me-1" aria-hidden="true"></i>آخر تعديل {{ $model->updated_at->format('d/m/Y H:i') }}@if ($model->updatedBy) — {{ $model->updatedBy->name }}@endif</div>
@endif
