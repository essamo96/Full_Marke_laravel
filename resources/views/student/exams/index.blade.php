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

    <div class="row g-4">
        @forelse($exams as $exam)
            @php
                $now = now();
                $isAvailable = true;
                $statusText = 'متاح الآن';
                $statusClass = 'bg-success';
                // only the group(s) this student belongs to, not every group the exam was published to
                $myGroups = $exam->groupNames($groupIds->all());
                
                if($exam->start_time && $now->lt($exam->start_time)) {
                    $isAvailable = false;
                    $statusText = 'يبدأ لاحقاً';
                    $statusClass = 'bg-warning';
                } elseif($exam->end_time && $now->gt($exam->end_time)) {
                    $isAvailable = false;
                    $statusText = 'انتهى وقته';
                    $statusClass = 'bg-danger';
                }
            @endphp
            <div class="col-md-6 col-lg-4">
                <div class="glass-panel rounded-4 h-100 p-4 d-flex flex-column hover-elevate">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="badge {{ $statusClass }} rounded-pill px-3">{{ $statusText }}</span>
                        <div class="text-white opacity-75 fs-7">
                            <i class="bi bi-clock me-1"></i> {{ $exam->duration_minutes ? $exam->duration_minutes . ' دقيقة' : 'مفتوح' }}
                        </div>
                    </div>
                    
                    <h4 class="fw-bold text-white mb-1">{{ $exam->title }}</h4>
                    <p class="text-white opacity-75 fs-7 mb-4">{{ $exam->subject->name ?? '' }}@if($myGroups !== '-') - {{ $myGroups }}@endif</p>
                    
                    <div class="mt-auto pt-3 border-top border-white/10 d-flex justify-content-between align-items-center">
                        <div>
                            @if($exam->start_time)
                                <div class="fs-8 text-white opacity-50">تاريخ: {{ $exam->start_time->format('Y-m-d') }}</div>
                            @endif
                        </div>
                        
                        @php
                            $hasSubmitted = $exam->grades->isNotEmpty();
                        @endphp
                        
                        @if($hasSubmitted)
                            <a href="{{ route('student.results.show', $exam->grades->first()->id) }}" class="btn btn-sm btn-success rounded-pill">
                                <i class="bi bi-check-circle-fill me-1"></i> تم التسليم
                            </a>
                        @elseif($isAvailable)
                            <a href="{{ route('student.exams.take', $exam) }}" class="btn exam-start-btn rounded-pill">
                                <i class="bi bi-play-circle-fill me-1"></i> بدء الامتحان
                            </a>
                        @else
                            <span class="btn exam-start-btn is-locked rounded-pill" aria-disabled="true">
                                <i class="bi bi-lock-fill me-1"></i> بدء الامتحان
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="glass-panel rounded-4 p-5 text-center text-white opacity-75">
                    <i class="bi bi-journal-x fs-1 d-block mb-3"></i>
                    <h5 data-en="No exams available currently" data-ar="لا يوجد امتحانات متاحة حالياً">لا يوجد امتحانات متاحة حالياً</h5>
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
