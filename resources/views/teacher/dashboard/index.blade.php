@extends('layouts.teacher')

@section('title', 'Teacher Dashboard | FULL MARK ACADEMY')
@section('page_title_en', 'Overview')
@section('page_title_ar', 'الرئيسية')

@section('content')
        @php
          // Only exams that have not finished yet are "upcoming".
          $nextExams = $upcomingExams
              ->filter(fn ($e) => ! $e->end_time || $e->end_time->isFuture())
              ->take(5);
          $absentees = $mostAbsentStudents->take(5);
          $collectionRate = min(100, max(0, (float) $financeTotals['rate']));
        @endphp

        {{-- ═══════════ Welcome ═══════════ --}}
        <section class="ph-hero fade-in-up">
          <div class="ph-hero__avatar">
            @if($teacher->photo)
              <img src="{{ Storage::url($teacher->photo) }}" alt="">
            @else
              <span aria-hidden="true">{{ mb_substr($teacher->name, 0, 1) }}</span>
            @endif
          </div>

          <div class="min-w-0">
            <p class="ph-hero__eyebrow" data-en="Welcome," data-ar="مرحباً،">مرحباً،</p>
            <h1 class="ph-hero__title"><span class="ph-accent">{{ $teacher->name }}</span></h1>
            <div class="ph-hero__meta">
              @if($teacher->email)
                <span><i class="bi bi-envelope" aria-hidden="true"></i><bdi>{{ $teacher->email }}</bdi></span>
              @endif
              @if($teacher->phone)
                <span><i class="bi bi-telephone" aria-hidden="true"></i><bdi>{{ $teacher->phone }}</bdi></span>
              @endif
              <span><i class="bi bi-calendar-check" aria-hidden="true"></i>
                <span data-en="{{ $todaysSessions->count() }} session(s) today" data-ar="{{ $todaysSessions->count() }} جلسة اليوم">{{ $todaysSessions->count() }} جلسة اليوم</span>
              </span>
            </div>
          </div>

          <div class="ph-hero__aside">
            <div class="ph-ring" role="img" aria-label="{{ $financeTotals['rate'] }}%">
              <svg viewBox="0 0 100 100" aria-hidden="true">
                <circle class="ph-ring__track" cx="50" cy="50" r="40" fill="none" stroke-width="9"></circle>
                <circle class="ph-ring__bar" cx="50" cy="50" r="40" fill="none" stroke-width="9" stroke-linecap="round" stroke-dasharray="251.2" stroke-dashoffset="{{ 251.2 - (251.2 * $collectionRate / 100) }}"></circle>
              </svg>
              <span class="ph-ring__value">{{ $financeTotals['rate'] }}%</span>
            </div>
            <span class="ph-ring__label" data-en="Collection rate" data-ar="نسبة التحصيل">نسبة التحصيل</span>
          </div>

          <div class="ph-hero__actions">
            <a href="{{ route('teacher.exams.create') }}" class="ph-chip-btn ph-chip-btn--primary"><i class="bi bi-plus-lg" aria-hidden="true"></i><span data-en="New exam" data-ar="امتحان جديد">امتحان جديد</span></a>
            <a href="{{ route('teacher.schedule.index') }}" class="ph-chip-btn"><i class="bi bi-calendar-week" aria-hidden="true"></i><span data-en="Schedule" data-ar="الجدول">الجدول</span></a>
            <a href="{{ route('teacher.content.hub') }}" class="ph-chip-btn"><i class="bi bi-collection-play" aria-hidden="true"></i><span data-en="Content" data-ar="المحتوى">المحتوى</span></a>
            <a href="{{ route('teacher.profile.edit') }}" class="ph-chip-btn"><i class="bi bi-person-gear" aria-hidden="true"></i><span data-en="Edit profile" data-ar="تعديل الملف">تعديل الملف</span></a>
          </div>
        </section>

        {{-- ═══════════ Key numbers ═══════════ --}}
        <section class="ph-kpis fade-in-up delay-1" aria-label="Summary">
          <a href="{{ route('teacher.students.index') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Total students" data-ar="إجمالي الطلاب">إجمالي الطلاب</p>
              <p class="ph-kpi__value">{{ number_format($totalStudents) }}</p>
            </div>
          </a>

          <a href="{{ route('teacher.groups.index') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon"><i class="bi bi-collection" aria-hidden="true"></i></span>
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Active classes" data-ar="الصفوف النشطة">الصفوف النشطة</p>
              <p class="ph-kpi__value">{{ $activeClassesCount }}</p>
            </div>
          </a>

          <a href="{{ route('teacher.grading.index') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon {{ $pendingReviewsCount > 0 ? 'ph-kpi__icon--danger' : 'ph-kpi__icon--ok' }}"><i class="bi bi-check2-square" aria-hidden="true"></i></span>
              @if($pendingReviewsCount > 0)
                <span class="ph-tag ph-tag--danger" data-en="Needs action" data-ar="بحاجة لإجراء">بحاجة لإجراء</span>
              @endif
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Pending reviews" data-ar="مراجعات معلقة">مراجعات معلقة</p>
              <p class="ph-kpi__value">{{ $pendingReviewsCount }}</p>
            </div>
          </a>

          <a href="{{ route('teacher.exams.index') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon"><i class="bi bi-journal-text" aria-hidden="true"></i></span>
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Upcoming exams" data-ar="امتحانات قادمة">امتحانات قادمة</p>
              <p class="ph-kpi__value">{{ $nextExams->count() }}</p>
            </div>
          </a>
        </section>

        <div class="ph-grid">
          {{-- ═══════════ Main column ═══════════ --}}
          <div class="min-w-0">
            <section class="ph-section fade-in-up delay-2">
              <div class="ph-section-head">
                <h2 class="ph-section-title"><i class="bi bi-camera-video" aria-hidden="true"></i><span data-en="Today's sessions" data-ar="جلسات اليوم">جلسات اليوم</span>
                  @if($todaysSessions->isNotEmpty())<span class="ph-tag ph-tag--accent">{{ $todaysSessions->count() }}</span>@endif
                </h2>
                <a href="{{ route('teacher.schedule.index') }}" class="ph-link"><span data-en="Full schedule" data-ar="الجدول الكامل">الجدول الكامل</span><i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i></a>
              </div>

              @forelse($todaysSessions as $sessionGroup)
                @php
                  $st = $sessionGroup->start_time ? \Carbon\Carbon::parse($sessionGroup->start_time) : null;
                  $et = $sessionGroup->end_time ? \Carbon\Carbon::parse($sessionGroup->end_time) : null;
                @endphp
                <div class="ph-session">
                  <span class="ph-time">{{ $st ? $st->format('h:i') : '—' }}<small>{{ $st ? $st->format('A') : '' }}</small></span>
                  <div class="ph-session__body">
                    <h3 class="ph-session__title">{{ $sessionGroup->name }}</h3>
                    <div class="ph-session__sub">
                      <span><i class="bi bi-book me-1" aria-hidden="true"></i>{{ $sessionGroup->subject->name ?? '' }}</span>
                      @if($st && $et)
                        <span><i class="bi bi-clock me-1" aria-hidden="true"></i><bdi>{{ $st->format('h:i A') }} – {{ $et->format('h:i A') }}</bdi></span>
                      @endif
                    </div>
                  </div>
                  <a href="{{ route('teacher.groups.show', \Illuminate\Support\Facades\Crypt::encryptString($sessionGroup->id)) }}" class="btn btn-luxury btn-sm px-3 rounded-pill ph-session__action">
                    <span data-en="Open group" data-ar="فتح المجموعة">فتح المجموعة</span>
                  </a>
                </div>
              @empty
                <div class="ph-card ph-empty">
                  <i class="bi bi-calendar-x" aria-hidden="true"></i>
                  <p data-en="No sessions scheduled for today." data-ar="لا يوجد جلسات مجدولة لليوم.">لا يوجد جلسات مجدولة لليوم.</p>
                  <a href="{{ route('teacher.availability.index') }}" class="ph-link"><span data-en="Manage my available times" data-ar="إدارة أوقاتي المتاحة">إدارة أوقاتي المتاحة</span></a>
                </div>
              @endforelse
            </section>

            {{-- Finance --}}
            @include('teacher.dashboard._finance-panel')
          </div>

          {{-- ═══════════ Aside ═══════════ --}}
          <aside class="ph-stack fade-in-up delay-3">
            <div class="ph-card">
              <h2 class="ph-card__title mb-3"><i class="bi bi-lightning-charge" aria-hidden="true"></i><span data-en="Quick actions" data-ar="إجراءات سريعة">إجراءات سريعة</span></h2>
              <div class="ph-actions">
                <a href="{{ route('teacher.content.hub') }}" class="ph-action">
                  <i class="bi bi-journal-richtext" aria-hidden="true"></i>
                  <span><span data-en="Content & groups" data-ar="المحتوى والمجموعات">المحتوى والمجموعات</span><small data-en="Add lessons & files" data-ar="أضف الدروس والملفات">أضف الدروس والملفات</small></span>
                </a>
                <a href="{{ route('teacher.exams.create') }}" class="ph-action">
                  <i class="bi bi-journal-plus" aria-hidden="true"></i>
                  <span><span data-en="Create exam" data-ar="إنشاء امتحان">إنشاء امتحان</span><small data-en="Draft a new exam" data-ar="إعداد امتحان جديد">إعداد امتحان جديد</small></span>
                </a>
                <a href="{{ route('teacher.grading.index') }}" class="ph-action">
                  <i class="bi bi-file-earmark-check" aria-hidden="true"></i>
                  <span><span data-en="Grade exams" data-ar="رصد الدرجات">رصد الدرجات</span><small data-en="Review submissions" data-ar="مراجعة الإجابات">مراجعة الإجابات</small></span>
                </a>
                <a href="{{ route('teacher.exams.index') }}" class="ph-action">
                  <i class="bi bi-card-checklist" aria-hidden="true"></i>
                  <span><span data-en="Manage exams" data-ar="إدارة الامتحانات">إدارة الامتحانات</span><small data-en="Exams & questions" data-ar="الامتحانات والأسئلة">الامتحانات والأسئلة</small></span>
                </a>
              </div>
            </div>

            <div class="ph-card">
              <div class="ph-section-head mb-2">
                <h2 class="ph-card__title mb-0"><i class="bi bi-journal-text" aria-hidden="true"></i><span data-en="Upcoming exams" data-ar="الامتحانات القادمة">الامتحانات القادمة</span></h2>
                <a href="{{ route('teacher.exams.index') }}" class="ph-link"><span data-en="All" data-ar="الكل">الكل</span></a>
              </div>
              @if($nextExams->isEmpty())
                <div class="ph-empty py-3">
                  <i class="bi bi-journal-x" aria-hidden="true"></i>
                  <p data-en="No upcoming exams." data-ar="لا توجد امتحانات قادمة.">لا توجد امتحانات قادمة.</p>
                </div>
              @else
                <ul class="ph-list">
                  @foreach($nextExams as $exam)
                    @php $examGroups = $exam->groups->pluck('name')->implode('، ') ?: ($exam->group->name ?? ''); @endphp
                    <li>
                      <a href="{{ route('teacher.exams.preview', $exam) }}" class="ph-row">
                        <span class="ph-row__icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span>
                        <span class="ph-row__body">
                          <span class="ph-row__title">{{ $exam->title }}</span>
                          <span class="ph-row__sub">
                            @if($exam->start_time)<span><i class="bi bi-calendar-event me-1" aria-hidden="true"></i><bdi>{{ $exam->start_time->format('Y-m-d H:i') }}</bdi></span>@endif
                            @if($examGroups)<span>{{ $examGroups }}</span>@endif
                          </span>
                        </span>
                      </a>
                    </li>
                  @endforeach
                </ul>
              @endif
            </div>

            <div class="ph-card">
              <div class="ph-section-head mb-2">
                <h2 class="ph-card__title mb-0"><i class="bi bi-person-exclamation" aria-hidden="true"></i><span data-en="Most absences" data-ar="الأكثر غياباً">الأكثر غياباً</span></h2>
                <a href="{{ route('teacher.groups.index') }}" class="ph-link"><span data-en="Attendance" data-ar="الحضور">الحضور</span></a>
              </div>
              @if($absentees->isEmpty())
                <div class="ph-empty py-3">
                  <i class="bi bi-emoji-smile" aria-hidden="true"></i>
                  <p data-en="No absences recorded." data-ar="لا يوجد غياب مسجّل.">لا يوجد غياب مسجّل.</p>
                </div>
              @else
                <ul class="ph-list">
                  @foreach($absentees as $row)
                    <li class="ph-row">
                      <span class="ph-row__icon ph-row__icon--danger"><i class="bi bi-person" aria-hidden="true"></i></span>
                      <span class="ph-row__body">
                        <span class="ph-row__title">{{ $row->student?->full_name_ar ?: ($row->student?->full_name_en ?: '—') }}</span>
                      </span>
                      <span class="ph-row__end ph-tag ph-tag--danger"><span>{{ $row->absences }}</span>&nbsp;<span data-en="absent" data-ar="غياب">غياب</span></span>
                    </li>
                  @endforeach
                </ul>
              @endif
            </div>
          </aside>
        </div>

@endsection
