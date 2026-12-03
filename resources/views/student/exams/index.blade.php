@extends('layouts.student')

@section('title', 'الامتحانات')
@section('page_title_en', 'Exams')
@section('page_title_ar', 'الامتحانات')

@section('content')
<div class="fade-in-up">
    <div class="mb-5 d-flex justify-content-between align-items-center">
        <h2 class="fw-bold mb-0 text-white" data-en="My Exams" data-ar="الامتحانات الخاصة بي">الامتحانات الخاصة بي</h2>
    </div>

    @if(session('success'))
        <div class="alert alert-success bg-success text-white border-0 d-flex align-items-center gap-3">
            <i class="bi bi-check-circle-fill fs-3 text-white"></i>
            <div>{{ session('success') }}</div>
        </div>
    @endif

    {{-- Current: can be taken now or starts later. Previous: submitted, closed, or past their end time. --}}
    <div class="d-flex align-items-center gap-2 mb-3">
        <h5 class="fw-bold text-white mb-0" data-en="Current exams" data-ar="الامتحانات الحالية">الامتحانات الحالية</h5>
        <span class="badge rounded-pill bg-secondary">{{ $currentExams->count() }}</span>
    </div>
    <div class="row g-4 mb-5">
        @forelse($currentExams as $exam)
            @include('student.exams.partials.card', ['exam' => $exam, 'past' => false])
        @empty
            <div class="col-12">
                <div class="glass-panel rounded-4 p-4 text-center text-white opacity-75">
                    <i class="bi bi-journal-x fs-2 d-block mb-2"></i>
                    <span data-en="No exams available currently" data-ar="لا يوجد امتحانات متاحة حالياً">لا يوجد امتحانات متاحة حالياً</span>
                </div>
            </div>
        @endforelse
    </div>

    <div class="d-flex align-items-center gap-2 mb-3">
        <h5 class="fw-bold text-white mb-0" data-en="Previous exams" data-ar="الامتحانات السابقة">الامتحانات السابقة</h5>
        <span class="badge rounded-pill bg-secondary">{{ $pastExams->count() }}</span>
    </div>
    <div class="row g-4">
        @forelse($pastExams as $exam)
            @include('student.exams.partials.card', ['exam' => $exam, 'past' => true])
        @empty
            <div class="col-12">
                <div class="glass-panel rounded-4 p-4 text-center text-white opacity-75">
                    <i class="bi bi-clock-history fs-2 d-block mb-2"></i>
                    <span data-en="No previous exams yet" data-ar="لا توجد امتحانات سابقة بعد">لا توجد امتحانات سابقة بعد</span>
                </div>
            </div>
        @endforelse
    </div>
</div>
@endsection

@push('styles')
<style>
    /* Solid, high-contrast call to action that reads well in every theme (light / dark / gold). */
    .exam-start-btn {
        background: linear-gradient(135deg, #d4af37 0%, #c5a880 100%);
        color: #111 !important;
        border: none;
        font-weight: 700;
        font-size: 0.95rem;
        padding: 0.55rem 1.4rem;
        box-shadow: 0 4px 14px color-mix(in srgb, var(--accent-color) 45%, transparent);
        transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
    }
    .exam-start-btn:hover,
    .exam-start-btn:focus-visible {
        color: #000 !important;
        filter: brightness(1.08);
        transform: translateY(-1px);
        box-shadow: 0 6px 18px color-mix(in srgb, var(--accent-color) 60%, transparent);
    }
    .exam-start-btn:focus-visible {
        outline: 3px solid color-mix(in srgb, var(--accent-color) 50%, transparent);
        outline-offset: 2px;
    }
    .exam-card--past { opacity: 0.92; }
    .exam-card--past:hover { opacity: 1; }
    .exam-start-btn.is-locked {
        background: #6b7280;
        color: #f3f4f6 !important;
        box-shadow: none;
        cursor: not-allowed;
        transform: none;
        filter: none;
    }
</style>
@endpush
