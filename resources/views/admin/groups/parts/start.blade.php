@if($group->isNotStarted())
    <span class="badge badge-light-warning fs-7 fw-bold" title="تاريخ البدء لم يحدد بعد — يمكن إضافة الطلاب للمجموعة الآن">
        <i class="bi bi-hourglass-split text-warning me-1"></i> لم تبدأ بعد
    </span>
@else
    <span class="text-gray-800 fw-semibold d-block" dir="ltr">{{ $group->start_date->format('Y-m-d') }}</span>
    @if($group->end_date)
        <span class="text-muted fs-8" dir="ltr">→ {{ $group->end_date->format('Y-m-d') }}</span>
    @endif
@endif
