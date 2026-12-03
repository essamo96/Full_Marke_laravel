<div class="d-flex align-items-center">
    <div class="symbol symbol-circle symbol-45px overflow-hidden me-3 opacity-75">
        @if($student->image)
            <div class="symbol-label">
                <img src="{{ asset('storage/' . $student->image) }}" alt="" class="w-100" />
            </div>
        @else
            <div class="symbol-label fs-4 bg-light-danger text-danger">
                {{ mb_substr($student->full_name_ar ?: $student->full_name_en ?: '؟', 0, 1) }}
            </div>
        @endif
    </div>
    <div class="d-flex flex-column min-w-0">
        <span class="text-gray-800 fw-bold text-truncate">{{ $student->full_name_ar ?: $student->full_name_en }}</span>
        <span class="text-muted fs-7 text-truncate" dir="ltr">{{ $student->email ?? $student->phone ?? '—' }}</span>
    </div>
</div>
