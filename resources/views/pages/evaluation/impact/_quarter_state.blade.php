{{-- Notice for a quarter that has not ended: impact is quarterly, so its results are provisional until then. --}}
@if ($quarter['state'] === 'current')
    <div class="alert alert-info d-flex gap-2 align-items-start mb-4" role="status">
        <i class="fas fa-hourglass-half mt-1" aria-hidden="true"></i>
        <div>هذا الربع لم يكتمل بعد (ينتهي في {{ $quarter['to']->format('d/m/Y') }}). النتائج مؤقتة، ولا تُجمع مع درجات الشهر قبل نهاية الربع.</div>
    </div>
@elseif ($quarter['state'] === 'upcoming')
    <div class="alert alert-secondary d-flex gap-2 align-items-start mb-4" role="status">
        <i class="fas fa-calendar-plus mt-1" aria-hidden="true"></i>
        <div>هذا ربع قادم (يبدأ في {{ $quarter['from']->format('d/m/Y') }}). يمكن إدخال المستهدفات مسبقًا، ويُدخل المتحقق بعد التنفيذ.</div>
    </div>
@endif
