@php($w = $sheet->config('weights.event'))
<div class="card im-panel">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
            <h2 class="h5 fw-bold mb-1">تقييم الفعاليات المنفذة</h2>
            <p class="small text-muted mb-0">درجة الفعالية = احتياجات التنفيذ {{ $w['needs'] }}% · مكان الفعالية {{ $w['place'] }}% · رضى المستفيدين {{ $w['sat'] }}%. درجة المحور = متوسط الفعاليات المقيّمة.</p>
        </div>
        <div class="text-center"><div class="small text-muted">درجة المحور</div>@include('pages.evaluation.sheet._pill', ['score' => $data['axes']['event']])</div>
    </div>
    @if ($data['activities']->isEmpty())
        <div class="im-empty"><i class="fas fa-calendar-xmark fa-2x mb-2 d-block" aria-hidden="true"></i>لا توجد فعاليات منفذة لهذا الفرع في {{ $period['label'] }}.</div>
    @else
        <div class="table-responsive">
            <table class="table im-table align-middle mb-0">
                <thead><tr>
                    <th scope="col">الفعالية</th><th scope="col">تاريخ التنفيذ</th><th scope="col">الأجندة</th>
                    <th scope="col" class="text-center">الاحتياجات</th><th scope="col" class="text-center">المكان</th><th scope="col" class="text-center">الرضى</th>
                    <th scope="col" class="text-center">درجة الفعالية</th><th scope="col"><span class="visually-hidden">إجراء</span></th>
                </tr></thead>
                <tbody>
                    @foreach ($data['activities'] as $activity)
                        @php($scores = $data['events'][$activity->id])
                        @php($review = $activity->sheetReview)
                        <tr>
                            <th scope="row" class="fw-semibold">{{ $activity->title }}
                                @if ($review)<div class="im-values fw-normal">آخر تعديل {{ $review->updated_at->format('d/m/Y H:i') }}@if ($review->updatedBy) — {{ $review->updatedBy->name }}@endif</div>@endif
                            </th>
                            <td class="text-nowrap">{{ optional($activity->actual_date ?? $activity->proposed_date)->format('d/m/Y') }}</td>
                            <td>{!! $activity->agenda_event_id ? '<span class="sh-owner">من الأجندة</span>' : '<span class="sh-owner">مقترحة من الفرع</span>' !!}</td>
                            <td class="text-center">@include('pages.evaluation.sheet._pill', ['score' => $scores['needs']])</td>
                            <td class="text-center">@include('pages.evaluation.sheet._pill', ['score' => $scores['place']])</td>
                            <td class="text-center">@include('pages.evaluation.sheet._pill', ['score' => $scores['sat']])</td>
                            <td class="text-center"><strong>{{ $sheet->formatScore($scores['event']) }}</strong></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm {{ $review ? 'btn-outline-primary' : 'btn-primary' }}" href="{{ route('evaluations.sheet.events.edit', $activity) }}">
                                    {{ $canManage ? ($review ? 'تعديل التقييم' : 'تقييم') : 'عرض' }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
