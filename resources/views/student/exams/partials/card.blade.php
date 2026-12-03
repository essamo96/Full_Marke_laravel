@php
    $now = now();
    $grade = $exam->grades->first();
    $hasSubmitted = (bool) $grade;
    $isAvailable = $exam->status === 'published';
    $statusText = 'متاح الآن';
    $statusClass = 'bg-success';
    // only the group(s) this student belongs to, not every group the exam was published to
    $myGroups = $exam->groupNames($groupIds->all());

    if ($hasSubmitted) {
        $isAvailable = false;
        $statusText = 'تم التسليم';
        $statusClass = 'bg-primary';
    } elseif ($exam->status === 'completed') {
        $isAvailable = false;
        $statusText = 'مغلق';
        $statusClass = 'bg-secondary';
    } elseif ($exam->start_time && $now->lt($exam->start_time)) {
        $isAvailable = false;
        $statusText = 'يبدأ لاحقاً';
        $statusClass = 'bg-warning';
    } elseif ($exam->end_time && $now->gt($exam->end_time)) {
        $isAvailable = false;
        $statusText = 'انتهى وقته';
        $statusClass = 'bg-danger';
    }
@endphp
<div class="col-md-6 col-lg-4">
    <div class="glass-panel rounded-4 h-100 p-4 d-flex flex-column hover-elevate {{ $past ? 'exam-card--past' : '' }}">
        <div class="d-flex justify-content-between align-items-start mb-3 gap-2">
            <span class="badge {{ $statusClass }} rounded-pill px-3">{{ $statusText }}</span>
            <div class="text-white opacity-75 fs-7 text-nowrap">
                <i class="bi bi-clock me-1"></i> {{ $exam->duration_minutes ? $exam->duration_minutes . ' دقيقة' : 'مفتوح' }}
            </div>
        </div>

        <h4 class="fw-bold text-white mb-1">{{ $exam->title }}</h4>
        <p class="text-white opacity-75 fs-7 mb-4">{{ $exam->subject->name ?? '' }}@if($myGroups !== '-') - {{ $myGroups }}@endif</p>

        <div class="mt-auto pt-3 border-top border-white/10 d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <div class="min-w-0">
                @if($exam->start_time)
                    <div class="fs-8 text-white opacity-50">تاريخ: {{ $exam->start_time->format('Y-m-d') }}</div>
                @endif
                @if($hasSubmitted && $grade->max_score)
                    <div class="fs-7 text-white fw-bold mt-1" dir="ltr">{{ rtrim(rtrim(number_format((float) $grade->score, 2), '0'), '.') }} / {{ rtrim(rtrim(number_format((float) $grade->max_score, 2), '0'), '.') }}</div>
                @endif
            </div>

            @if($hasSubmitted)
                <a href="{{ route('student.results.show', $grade->id) }}" class="btn btn-sm btn-success rounded-pill">
                    <i class="bi bi-check-circle-fill me-1"></i> عرض النتيجة
                </a>
            @elseif($isAvailable)
                <a href="{{ route('student.exams.take', $exam) }}" class="btn exam-start-btn rounded-pill">
                    <i class="bi bi-play-circle-fill me-1"></i> بدء الامتحان
                </a>
            @else
                <span class="btn exam-start-btn is-locked rounded-pill" aria-disabled="true">
                    <i class="bi bi-lock-fill me-1"></i> {{ $past ? 'لم يُقدَّم' : 'بدء الامتحان' }}
                </span>
            @endif
        </div>
    </div>
</div>
