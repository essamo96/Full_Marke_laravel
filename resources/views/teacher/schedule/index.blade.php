@extends('layouts.teacher')

@section('title', 'Academic Schedule | FULL MARK ACADEMY')
@section('page_title_en', 'Academic Schedule')
@section('page_title_ar', 'الجدول الأكاديمي')

@php
  use App\Services\WeeklySchedule;

  $dayLabels = WeeklySchedule::DAY_LABELS_AR;
  $statusMeta = [
    'active'   => ['label' => 'جارية',  'class' => 'sched-pill--active'],
    'upcoming' => ['label' => 'قادمة',  'class' => 'sched-pill--upcoming'],
    'not_started' => ['label' => 'لم تبدأ بعد', 'class' => 'sched-pill--upcoming'],
    'ended'    => ['label' => 'منتهية', 'class' => 'sched-pill--ended'],
  ];
@endphp

@section('content')

  <div class="sched-header">
    <div>
      <h1 class="sched-title" data-en="Academic Schedule" data-ar="الجدول الأكاديمي">الجدول الأكاديمي</h1>
      <p class="sched-subtitle" dir="rtl">{{ now()->translatedFormat('l، j F Y') }}</p>
    </div>

    <div class="sched-summary">
      <div class="sched-summary__item">
        <span class="sched-summary__value">{{ $todayCount }}</span>
        <span class="sched-summary__label" data-en="Today" data-ar="حصص اليوم">حصص اليوم</span>
      </div>
      <div class="sched-summary__item">
        <span class="sched-summary__value">{{ $weeklyCount }}</span>
        <span class="sched-summary__label" data-en="This week" data-ar="حصص الأسبوع">حصص الأسبوع</span>
      </div>
      <div class="sched-summary__item">
        <span class="sched-summary__value">{{ $groups->count() }}</span>
        <span class="sched-summary__label" data-en="Groups" data-ar="المجموعات">المجموعات</span>
      </div>
    </div>
  </div>

  @include('partials.schedule.week', [
    'byDay' => $groupsByDay,
    'todayKey' => $todayKey,
    'linkRoute' => 'teacher.groups.show',
  ])

  <h2 class="sched-section-title" data-en="All Groups" data-ar="كل المجموعات">كل المجموعات</h2>

  <div class="sched-cards">
    @forelse($groups as $group)
      @php $meta = $statusMeta[$group->schedule_status] ?? $statusMeta['active']; @endphp
      <a href="{{ route('teacher.groups.show', $group) }}" class="sched-card">
        <div class="sched-card__top">
          <h3 class="sched-card__title">{{ $group->name }}</h3>
          <span class="sched-pill {{ $meta['class'] }}">{{ $meta['label'] }}</span>
        </div>

        <p class="sched-card__subject">{{ $group->subject->name_ar ?? $group->subject->name ?? '' }}</p>

        <div class="sched-card__days">
          @foreach($group->days ?? [] as $d)
            <span class="sched-daychip {{ $d === $todayKey ? 'is-today' : '' }}">{{ WeeklySchedule::DAY_SHORT_AR[$d] ?? $d }}</span>
          @endforeach
        </div>

        <div class="sched-card__meta">
          <span dir="ltr"><i class="bi bi-clock"></i> {{ WeeklySchedule::formatTime($group->start_time) }} – {{ WeeklySchedule::formatTime($group->end_time) }}</span>
        </div>

        @if($group->start_date || $group->end_date)
          <div class="sched-card__meta">
            <span><i class="bi bi-calendar-range"></i>
              <span dir="ltr">{{ $group->start_date?->format('Y-m-d') ?? '؟' }} — {{ $group->end_date?->format('Y-m-d') ?? '؟' }}</span>
            </span>
          </div>
        @endif

        @if($group->remaining_lectures !== null)
          <div class="sched-card__meta">
            <span><i class="bi bi-journal-check"></i> {{ $group->remaining_lectures }} محاضرة متبقية</span>
          </div>
        @endif
      </a>
    @empty
      <div class="sched-empty" data-en="No groups yet." data-ar="لا توجد مجموعات بعد.">لا توجد مجموعات بعد.</div>
    @endforelse
  </div>

@endsection

@push('styles')
  @include('partials.schedule.styles')
  @include('partials.schedule.page-styles')
@endpush

@push('scripts')
  @include('partials.schedule.scripts')
@endpush
