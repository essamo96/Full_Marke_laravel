@extends('layouts.student')

@section('title', 'Student Dashboard | FULL MARK ACADEMY')
@section('page_title_en', 'Overview')
@section('page_title_ar', 'الرئيسية')

@push('styles')
<style>
  #groupJoinCodeInput { letter-spacing: 0.04em; font-weight: 600; }
  #groupJoinCodeInput::placeholder { letter-spacing: 0; font-weight: 400; }
</style>
@endpush

@section('content')
        @php
          $dayLabels = [
            'sun' => ['ar' => 'الأحد', 'en' => 'Sun'],
            'mon' => ['ar' => 'الاثنين', 'en' => 'Mon'],
            'tue' => ['ar' => 'الثلاثاء', 'en' => 'Tue'],
            'wed' => ['ar' => 'الأربعاء', 'en' => 'Wed'],
            'thu' => ['ar' => 'الخميس', 'en' => 'Thu'],
            'fri' => ['ar' => 'الجمعة', 'en' => 'Fri'],
            'sat' => ['ar' => 'السبت', 'en' => 'Sat'],
          ];
          $lang = app()->getLocale();
          $ringPct = min(100, max(0, (int) $paidPercent));
          $ringOffset = 251.2 - (251.2 * $ringPct / 100);
          $sessionDays = fn ($session, $l) => $session['days']->map(fn ($d) => $dayLabels[$d][$l] ?? $d)->implode(' · ');
          $statusTag = [
            'fully_paid' => ['ok', 'Fully Paid', 'مدفوع بالكامل'],
            'partially_paid' => ['warn', 'Partially Paid', 'مدفوع جزئياً'],
            'pending' => ['muted', 'Pending', 'قيد الانتظار'],
          ];
        @endphp

        {{-- ═══════════ Welcome ═══════════ --}}
        <section class="ph-hero fade-in-up">
          <div class="ph-hero__avatar">
            <img src="{{ $student->photo_url ?? asset('assets/admin/media/avatars/blank.png') }}" alt="">
          </div>

          <div class="min-w-0">
            <p class="ph-hero__eyebrow" data-en="Welcome back," data-ar="مرحباً بعودتك،">مرحباً بعودتك،</p>
            <h1 class="ph-hero__title"><span class="ph-accent">{{ $student->name }}</span></h1>
            @if($registrations->isEmpty())
              <p class="ph-hero__text" data-en="You have no subject registrations yet — browse our programs to get started." data-ar="لا يوجد لديك أي تسجيل في مواد بعد — تصفح برامجنا لتبدأ رحلتك.">لا يوجد لديك أي تسجيل في مواد بعد — تصفح برامجنا لتبدأ رحلتك.</p>
            @elseif($totalRemaining <= 0)
              <p class="ph-hero__text" data-en="All your registration fees are fully paid. You're all set!" data-ar="جميع رسوم تسجيلك مدفوعة بالكامل. أنت جاهز تماماً!">جميع رسوم تسجيلك مدفوعة بالكامل. أنت جاهز تماماً!</p>
            @else
              <p class="ph-hero__text">
                <span data-en="You've paid" data-ar="لقد دفعت">لقد دفعت</span>
                <strong>{{ $ringPct }}%</strong>
                <span data-en="of your total fees." data-ar="من إجمالي رسومك.">من إجمالي رسومك.</span>
              </p>
            @endif
          </div>

          <div class="ph-hero__aside">
            <div class="ph-ring" role="img" aria-label="{{ $ringPct }}%">
              <svg viewBox="0 0 100 100" aria-hidden="true">
                <circle class="ph-ring__track" cx="50" cy="50" r="40" fill="none" stroke-width="9"></circle>
                <circle class="ph-ring__bar" cx="50" cy="50" r="40" fill="none" stroke-width="9" stroke-linecap="round" stroke-dasharray="251.2" stroke-dashoffset="{{ $ringOffset }}"></circle>
              </svg>
              <span class="ph-ring__value">{{ $ringPct }}%</span>
            </div>
            <span class="ph-ring__label" data-en="Fees paid" data-ar="نسبة السداد">نسبة السداد</span>
          </div>

          <div class="ph-hero__actions">
            @if($totalRemaining > 0)
              <a href="{{ route('student.registrations') }}" data-quick-pay class="ph-chip-btn ph-chip-btn--primary"><i class="bi bi-credit-card" aria-hidden="true"></i><span data-en="Pay now" data-ar="ادفع الآن">ادفع الآن</span></a>
            @elseif($registrations->isEmpty())
              <a href="{{ route('student.programs') }}" class="ph-chip-btn ph-chip-btn--primary"><i class="bi bi-mortarboard" aria-hidden="true"></i><span data-en="Browse programs" data-ar="تصفح البرامج">تصفح البرامج</span></a>
            @endif
            <a href="{{ route('student.schedule') }}" class="ph-chip-btn"><i class="bi bi-calendar-week" aria-hidden="true"></i><span data-en="My schedule" data-ar="جدولي">جدولي</span></a>
            <a href="{{ route('student.exams.index') }}" class="ph-chip-btn"><i class="bi bi-journal-check" aria-hidden="true"></i><span data-en="Exams" data-ar="الامتحانات">الامتحانات</span></a>
            <a href="{{ route('student.resources') }}" class="ph-chip-btn"><i class="bi bi-collection-play" aria-hidden="true"></i><span data-en="Resources" data-ar="الموارد">الموارد</span></a>
          </div>
        </section>

        {{-- ═══════════ Key numbers ═══════════ --}}
        <section class="ph-kpis fade-in-up delay-1" aria-label="Summary">
          <a href="{{ route('student.registrations') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon"><i class="bi bi-journal-bookmark" aria-hidden="true"></i></span>
              @if($pendingCount > 0)
                <span class="ph-tag ph-tag--warn" data-en="{{ $pendingCount }} pending" data-ar="{{ $pendingCount }} قيد الانتظار">{{ $pendingCount }} قيد الانتظار</span>
              @endif
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Enrolled subjects" data-ar="المواد المسجلة">المواد المسجلة</p>
              <p class="ph-kpi__value">{{ $registrations->count() }}</p>
            </div>
          </a>

          <a href="{{ route('student.programs') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon"><i class="bi bi-mortarboard" aria-hidden="true"></i></span>
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Programs joined" data-ar="البرامج الملتحق بها">البرامج الملتحق بها</p>
              <p class="ph-kpi__value">{{ $programsCount }}</p>
            </div>
          </a>

          <a href="{{ $totalRemaining > 0 ? route('student.checkout') : route('student.registrations') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon {{ $totalRemaining > 0 ? 'ph-kpi__icon--danger' : 'ph-kpi__icon--ok' }}"><i class="bi bi-wallet2" aria-hidden="true"></i></span>
              @if($totalRemaining <= 0 && $registrations->isNotEmpty())
                <span class="ph-tag ph-tag--ok" data-en="Settled" data-ar="مسدد">مسدد</span>
              @endif
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Balance due" data-ar="الرصيد المتبقي">الرصيد المتبقي</p>
              <p class="ph-kpi__value">{{ number_format($totalRemaining, 2) }}<small>JOD</small></p>
            </div>
          </a>

          <a href="{{ route('student.groups') }}" class="ph-kpi">
            <div class="ph-kpi__top">
              <span class="ph-kpi__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
              @if($needsGroupCount > 0)
                <span class="ph-tag ph-tag--warn" data-en="{{ $needsGroupCount }} without group" data-ar="{{ $needsGroupCount }} بلا مجموعة">{{ $needsGroupCount }} بلا مجموعة</span>
              @endif
            </div>
            <div>
              <p class="ph-kpi__label" data-en="Study groups" data-ar="مجموعاتي الدراسية">مجموعاتي الدراسية</p>
              <p class="ph-kpi__value">{{ $upcomingSessions->count() }}</p>
            </div>
          </a>
        </section>

        {{-- ═══════════ Tabs ═══════════ --}}
        <ul class="nav ph-tabs fade-in-up delay-2" id="dashboardTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="overview-tab" data-bs-toggle="pill" data-bs-target="#overview" type="button" role="tab" aria-controls="overview" aria-selected="true">
              <i class="bi bi-grid-1x2" aria-hidden="true"></i><span data-en="Overview" data-ar="نظرة عامة">نظرة عامة</span>
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="finance-tab" data-bs-toggle="pill" data-bs-target="#finance" type="button" role="tab" aria-controls="finance" aria-selected="false">
              <i class="bi bi-wallet2" aria-hidden="true"></i><span data-en="Finance" data-ar="اللوحة المالية">اللوحة المالية</span>
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="schedule-tab" data-bs-toggle="pill" data-bs-target="#schedule" type="button" role="tab" aria-controls="schedule" aria-selected="false">
              <i class="bi bi-calendar-week" aria-hidden="true"></i><span data-en="Schedule" data-ar="الجدول الأسبوعي">الجدول الأسبوعي</span>
            </button>
          </li>
        </ul>

        <div class="tab-content" id="dashboardTabsContent">

          {{-- ───────── Overview ───────── --}}
          <div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview-tab" tabindex="0">
            <div class="ph-grid">

              {{-- Main: registered subjects --}}
              <section class="min-w-0">
                <div class="ph-section-head">
                  <h2 class="ph-section-title"><i class="bi bi-journal-bookmark" aria-hidden="true"></i><span data-en="My registered subjects" data-ar="موادي المسجلة">موادي المسجلة</span></h2>
                  @if($registrations->isNotEmpty())
                    <a href="{{ route('student.registrations') }}" class="ph-link"><span data-en="View all" data-ar="عرض الكل">عرض الكل</span><i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i></a>
                  @endif
                </div>

                @if($registrations->isEmpty())
                  <div class="ph-card ph-empty">
                    <i class="bi bi-journal-plus" aria-hidden="true"></i>
                    <p data-en="You haven't registered in any subject yet." data-ar="لم تسجل في أي مادة بعد.">لم تسجل في أي مادة بعد.</p>
                    <a href="{{ route('student.programs') }}" class="btn btn-luxury px-4" data-en="Browse programs" data-ar="تصفح البرامج">تصفح البرامج</a>
                  </div>
                @else
                  <div class="ph-subjects">
                    @foreach($registrations as $registration)
                      @php
                        $fee = (float) $registration->fee_snapshot;
                        $paid = (float) $registration->amount_paid;
                        $pct = $fee > 0 ? min(100, round(($paid / $fee) * 100)) : 0;
                        $tag = $statusTag[$registration->status] ?? $statusTag['pending'];
                      @endphp
                      <a href="{{ route('student.registrations.show', $registration) }}" class="ph-subject">
                        <div class="ph-subject__head">
                          <span class="ph-subject__icon"><i class="bi bi-book" aria-hidden="true"></i></span>
                          <div class="ph-subject__titles">
                            <h3 class="ph-subject__name">{{ $registration->subject?->name ?? '-' }}</h3>
                            <div class="ph-subject__program">{{ $registration->subject->program->title ?? '' }}</div>
                          </div>
                          <span class="ph-tag ph-tag--{{ $tag[0] }}" data-en="{{ $tag[1] }}" data-ar="{{ $tag[2] }}">{{ $tag[2] }}</span>
                        </div>
                        <div>
                          <div class="ph-progress-meta">
                            <span data-en="Paid" data-ar="المدفوع">المدفوع</span>
                            <b>{{ number_format($paid, 2) }} / {{ number_format($fee, 2) }}</b>
                          </div>
                          <div class="ph-progress" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $pct }}%;"></span></div>
                        </div>
                        <div class="ph-subject__foot">
                          @if($registration->group)
                            <span><i class="bi bi-people me-1" aria-hidden="true"></i>{{ $registration->group->name }}</span>
                          @else
                            <span data-en="No group selected" data-ar="بدون مجموعة">بدون مجموعة</span>
                          @endif
                          <span>{{ $pct }}%</span>
                        </div>
                      </a>
                    @endforeach
                  </div>
                @endif
              </section>

              {{-- Aside --}}
              <aside class="ph-stack">
                @if($needsGroupCount > 0)
                  <div class="ph-alert" role="status">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <div class="ph-alert__body">
                      <span data-en="You have {{ $needsGroupCount }} subject(s) without a study group yet." data-ar="لديك {{ $needsGroupCount }} مادة بدون مجموعة دراسية بعد.">لديك {{ $needsGroupCount }} مادة بدون مجموعة دراسية بعد.</span>
                      <div><a href="{{ route('student.cart') }}" class="ph-link"><span data-en="Choose a group" data-ar="اختر مجموعة">اختر مجموعة</span><i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i></a></div>
                    </div>
                  </div>
                @endif

                {{-- Join by code --}}
                <div class="ph-card ph-card--tint">
                  <h2 class="ph-card__title"><i class="bi bi-qr-code" aria-hidden="true"></i><span data-en="Join a group with a code" data-ar="الانضمام لمجموعة عبر الكود">الانضمام لمجموعة عبر الكود</span></h2>
                  <p class="ph-card__text mb-3" data-en="Enter the code your teacher gave you to join a study group directly." data-ar="أدخل الكود الذي زوّدك به المعلم للانضمام إلى المجموعة مباشرة.">أدخل الكود الذي زوّدك به المعلم للانضمام إلى المجموعة مباشرة.</p>
                  <form id="joinGroupForm" class="d-flex gap-2">
                    <input type="text" id="groupJoinCodeInput" class="form-control" placeholder="مثال: G-12345" required
                           autocomplete="off" autocapitalize="characters" spellcheck="false" aria-label="Group code">
                    <button type="submit" class="btn btn-luxury px-4 flex-shrink-0" id="joinGroupBtn">
                      <span class="indicator-label" data-en="Join" data-ar="انضمام">انضمام</span>
                      <span class="indicator-progress d-none"><i class="fas fa-circle-notch fa-spin"></i></span>
                    </button>
                  </form>
                  <div id="joinGroupFeedback" class="mt-2 text-sm d-none" role="status"></div>
                </div>

                {{-- This week --}}
                <div class="ph-card">
                  <div class="ph-section-head mb-2">
                    <h2 class="ph-card__title mb-0"><i class="bi bi-calendar-week" aria-hidden="true"></i><span data-en="My week" data-ar="أسبوعي الدراسي">أسبوعي الدراسي</span></h2>
                    <a href="{{ route('student.schedule') }}" class="ph-link"><span data-en="Full schedule" data-ar="الجدول الكامل">الجدول الكامل</span></a>
                  </div>
                  @if($upcomingSessions->isEmpty())
                    <div class="ph-empty py-3">
                      <i class="bi bi-calendar-x" aria-hidden="true"></i>
                      <p data-en="No scheduled sessions yet." data-ar="لا توجد جلسات مجدولة بعد.">لا توجد جلسات مجدولة بعد.</p>
                    </div>
                  @else
                    <ul class="ph-list">
                      @foreach($upcomingSessions->take(4) as $session)
                        @php $st = $session['group']->start_time ? \Carbon\Carbon::parse($session['group']->start_time) : null; @endphp
                        <li class="ph-row">
                          <span class="ph-time">{{ $st ? $st->format('h:i') : '—' }}<small>{{ $st ? $st->format('A') : '' }}</small></span>
                          <span class="ph-row__body">
                            <span class="ph-row__title">{{ $session['subject']->name }}</span>
                            <span class="ph-row__sub">
                              <span data-en="{{ $sessionDays($session, 'en') }}" data-ar="{{ $sessionDays($session, 'ar') }}">{{ $sessionDays($session, $lang) }}</span>
                              <span>· {{ $session['group']->name }}</span>
                            </span>
                          </span>
                        </li>
                      @endforeach
                    </ul>
                  @endif
                </div>
              </aside>
            </div>
          </div>

          {{-- ───────── Finance ───────── --}}
          <div class="tab-pane fade" id="finance" role="tabpanel" aria-labelledby="finance-tab" tabindex="0">
            <div class="ph-card mb-4">
              <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                  <h2 class="ph-card__title"><i class="bi bi-wallet2" aria-hidden="true"></i><span data-en="Fees summary" data-ar="ملخص الرسوم">ملخص الرسوم</span></h2>
                  @if($totalRemaining > 0)
                    <span class="ph-tag ph-tag--danger"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span data-en="Balance due" data-ar="رصيد مستحق">رصيد مستحق</span></span>
                  @else
                    <span class="ph-tag ph-tag--ok"><i class="bi bi-patch-check" aria-hidden="true"></i><span data-en="No outstanding balance" data-ar="لا يوجد رصيد مستحق">لا يوجد رصيد مستحق</span></span>
                  @endif
                </div>
                @if($totalRemaining > 0)
                  <a href="{{ route('student.registrations') }}" data-quick-pay class="btn btn-luxury px-4"><i class="bi bi-credit-card" aria-hidden="true"></i><span data-en="Pay now" data-ar="ادفع الآن">ادفع الآن</span></a>
                @endif
              </div>

              <div class="ph-balance">
                <div class="ph-balance__item">
                  <p class="ph-balance__label" data-en="Total fees" data-ar="إجمالي الرسوم">إجمالي الرسوم</p>
                  <p class="ph-balance__value">{{ number_format($totalFee, 2) }} <small>JOD</small></p>
                </div>
                <div class="ph-balance__item">
                  <p class="ph-balance__label" data-en="Paid" data-ar="المدفوع">المدفوع</p>
                  <p class="ph-balance__value ph-balance__value--ok">{{ number_format($totalPaid, 2) }} <small>JOD</small></p>
                </div>
                <div class="ph-balance__item">
                  <p class="ph-balance__label" data-en="Remaining" data-ar="المتبقي">المتبقي</p>
                  <p class="ph-balance__value {{ $totalRemaining > 0 ? 'ph-balance__value--danger' : '' }}">{{ number_format($totalRemaining, 2) }} <small>JOD</small></p>
                </div>
              </div>

              <div class="ph-progress-meta">
                <span data-en="Payment progress" data-ar="تقدم السداد">تقدم السداد</span>
                <b>{{ $ringPct }}%</b>
              </div>
              <div class="ph-progress" role="progressbar" aria-valuenow="{{ $ringPct }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $ringPct }}%;"></span></div>
            </div>

            <div class="ph-section-head">
              <h2 class="ph-section-title"><i class="bi bi-receipt" aria-hidden="true"></i><span data-en="Recent payments" data-ar="آخر العمليات المالية">آخر العمليات المالية</span></h2>
            </div>
            <div class="ph-card">
              @if($recentPayments->isEmpty())
                <div class="ph-empty">
                  <i class="bi bi-receipt" aria-hidden="true"></i>
                  <p data-en="No payment activity yet." data-ar="لا يوجد عمليات دفع بعد.">لا يوجد عمليات دفع بعد.</p>
                </div>
              @else
                <div class="ph-scroll">
                  <table class="ph-table">
                    <thead>
                      <tr>
                        <th data-en="Date" data-ar="التاريخ">التاريخ</th>
                        <th data-en="Amount" data-ar="المبلغ">المبلغ</th>
                        <th data-en="Method" data-ar="الطريقة">الطريقة</th>
                        <th data-en="Status" data-ar="الحالة">الحالة</th>
                      </tr>
                    </thead>
                    <tbody>
                      @foreach($recentPayments as $payment)
                        <tr>
                          <td>{{ $payment->created_at->format('Y-m-d') }}</td>
                          <td class="num">{{ number_format($payment->amount, 2) }} JOD</td>
                          <td>{{ $payment->paymentMethod->name ?? 'Cash' }}</td>
                          <td>
                            @if($payment->status === 'confirmed')
                              <span class="ph-tag ph-tag--ok"><i class="bi bi-check-circle" aria-hidden="true"></i><span data-en="Confirmed" data-ar="مؤكد">مؤكد</span></span>
                            @elseif($payment->status === 'rejected')
                              <span class="ph-tag ph-tag--danger"><i class="bi bi-x-circle" aria-hidden="true"></i><span data-en="Rejected" data-ar="مرفوض">مرفوض</span></span>
                            @else
                              <span class="ph-tag ph-tag--warn"><i class="bi bi-clock" aria-hidden="true"></i><span data-en="Under review" data-ar="قيد المراجعة">قيد المراجعة</span></span>
                            @endif
                          </td>
                        </tr>
                      @endforeach
                    </tbody>
                  </table>
                </div>
              @endif
            </div>
          </div>

          {{-- ───────── Schedule ───────── --}}
          <div class="tab-pane fade" id="schedule" role="tabpanel" aria-labelledby="schedule-tab" tabindex="0">
            @if($needsGroupCount > 0)
              <div class="ph-alert mb-4" role="status">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div class="ph-alert__body">
                  <span data-en="You have {{ $needsGroupCount }} subject(s) without a study group yet. Choose a group to see its schedule." data-ar="لديك {{ $needsGroupCount }} مادة بدون مجموعة دراسية بعد. اختر مجموعة لتتمكن من رؤية جدولها.">لديك {{ $needsGroupCount }} مادة بدون مجموعة دراسية بعد. اختر مجموعة لتتمكن من رؤية جدولها.</span>
                  <div><a href="{{ route('student.cart') }}" class="ph-link"><span data-en="Choose a group" data-ar="اختر مجموعة">اختر مجموعة</span><i class="bi bi-arrow-right rtl:rotate-180" aria-hidden="true"></i></a></div>
                </div>
              </div>
            @endif

            <div class="ph-section-head">
              <h2 class="ph-section-title"><i class="bi bi-calendar-week" aria-hidden="true"></i><span data-en="Weekly schedule" data-ar="الجدول الأسبوعي للمحاضرات">الجدول الأسبوعي للمحاضرات</span></h2>
              <a href="{{ route('student.schedule') }}" class="ph-link"><span data-en="Open calendar" data-ar="فتح التقويم">فتح التقويم</span></a>
            </div>

            @if($upcomingSessions->isEmpty())
              <div class="ph-card ph-empty">
                <i class="bi bi-calendar-x" aria-hidden="true"></i>
                <p data-en="No scheduled group sessions yet." data-ar="لا يوجد جلسات مجموعات مجدولة بعد.">لا يوجد جلسات مجموعات مجدولة بعد.</p>
              </div>
            @else
              @foreach($upcomingSessions as $session)
                @php $st = $session['group']->start_time ? \Carbon\Carbon::parse($session['group']->start_time) : null; @endphp
                <div class="ph-session">
                  <span class="ph-time">{{ $st ? $st->format('h:i') : '—' }}<small>{{ $st ? $st->format('A') : '' }}</small></span>
                  <div class="ph-session__body">
                    <h3 class="ph-session__title">{{ $session['subject']->name }}</h3>
                    <div class="ph-session__sub">
                      <span><i class="bi bi-calendar-event me-1" aria-hidden="true"></i><span data-en="{{ $sessionDays($session, 'en') }}" data-ar="{{ $sessionDays($session, 'ar') }}">{{ $sessionDays($session, $lang) }}</span></span>
                      @if($session['group']->teacher)
                        <span><i class="bi bi-person me-1" aria-hidden="true"></i>{{ $session['group']->teacher->name }}</span>
                      @endif
                      @unless($st)
                        <span data-en="Time to be announced" data-ar="يحدد الوقت لاحقاً">يحدد الوقت لاحقاً</span>
                      @endunless
                    </div>
                  </div>
                  <span class="ph-tag ph-tag--accent">{{ $session['group']->name }}</span>
                </div>
              @endforeach
            @endif
          </div>
        </div>

@push('scripts')
@if(session('show_welcome'))
<script>
  document.addEventListener('DOMContentLoaded', function () {
    // Same corner-toast pattern (and the same notification sound) already
    // used for realtime student notifications elsewhere in the portal — a
    // non-blocking "welcome back" cue instead of a modal the student has to
    // dismiss before they can do anything.
    try {
      var audio = new Audio('{{ asset("assets/sounds/notification.mp3") }}');
      var playPromise = audio.play();
      if (playPromise !== undefined) playPromise.catch(function () {});
    } catch (e) {}

    var isAr = document.documentElement.lang === 'ar';
    var photoUrl = @json($student->photo_url ?? asset('assets/admin/media/avatars/blank.png'));
    var studentName = @json($student->name);

    // Sits below the 80px header, under its stacking level (.dashboard-header
    // is z-index 990) and lets clicks through: at top: 20px / z-index 2000 it lay
    // exactly over the profile avatar (inline-end = left in RTL), so the first
    // clicks after signing in hit the toast and the profile/logout menu "never opened".
    var toast = document.createElement('div');
    toast.className = 'position-fixed shadow-lg';
    toast.style.cssText = 'top: calc(var(--portal-header-h) + 12px); inset-inline-end: 20px; z-index: 980; pointer-events: none; max-width: 320px; background: var(--bg-secondary); color: var(--text-primary); border: 1px solid var(--separator-color); border-radius: 12px; padding: 14px 16px; opacity: 0; transform: translateY(-10px); transition: all .3s ease;';
    toast.innerHTML = `
      <div class="d-flex align-items-center gap-2">
        <img src="${photoUrl}" alt="${studentName}" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; flex-shrink: 0;">
        <div>
          <div class="fw-bold fs-7">${(isAr ? 'أهلاً بعودتك، ' : 'Welcome back, ') + studentName}</div>
          <div class="fs-8 opacity-75">${isAr ? 'تم تسجيل الدخول بنجاح' : 'Signed in successfully'}</div>
        </div>
      </div>
    `;
    document.body.appendChild(toast);
    requestAnimationFrame(() => {
      toast.style.opacity = '1';
      toast.style.transform = 'translateY(0)';
    });
    setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(-10px)';
      setTimeout(() => toast.remove(), 300);
    }, 6000);
  });
</script>
@endif
<script>
  document.getElementById('joinGroupForm')?.addEventListener('submit', function (e) {
    e.preventDefault();
    const btn = document.getElementById('joinGroupBtn');
    const input = document.getElementById('groupJoinCodeInput');
    const feedback = document.getElementById('joinGroupFeedback');

    btn.disabled = true;
    btn.querySelector('.indicator-label').classList.add('d-none');
    btn.querySelector('.indicator-progress').classList.remove('d-none');
    feedback.classList.add('d-none');

    fetch('{{ route("student.groups.join-by-code") }}', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
        'Accept': 'application/json'
      },
      body: JSON.stringify({ code: input.value })
    })
    .then(response => response.json().then(data => ({ status: response.status, body: data })))
    .then(({ status, body }) => {
      btn.disabled = false;
      btn.querySelector('.indicator-label').classList.remove('d-none');
      btn.querySelector('.indicator-progress').classList.add('d-none');

      feedback.classList.remove('d-none');
      if (status === 200 && body.success) {
        feedback.className = 'mt-2 text-sm text-success';
        feedback.textContent = body.message;
        setTimeout(() => window.location.reload(), 1500);
      } else {
        feedback.className = 'mt-2 text-sm text-danger';
        feedback.textContent = body.message || 'حدث خطأ غير متوقع.';
      }
    })
    .catch(error => {
      btn.disabled = false;
      btn.querySelector('.indicator-label').classList.remove('d-none');
      btn.querySelector('.indicator-progress').classList.add('d-none');
      
      feedback.classList.remove('d-none');
      feedback.className = 'mt-2 text-sm text-danger';
      feedback.textContent = 'حدث خطأ في الاتصال بالخادم.';
    });
  });

</script>
@endpush
@endsection
