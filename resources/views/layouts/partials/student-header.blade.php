    <header class="dashboard-header">
      <div class="header-start">
        <!-- Drawer toggle (below 992px) -->
        <button type="button" class="btn btn-glass icon-btn sidebar-toggle-btn" data-sidebar-toggle aria-controls="dashboardSidebar" aria-expanded="false" aria-label="Open menu" title="القائمة">
          <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>

        @if(!Request::is('student/dashboard') && !Request::is('student'))
        <!-- Back Button -->
        <button type="button" class="btn btn-glass icon-btn" onclick="history.back()" title="عودة" aria-label="Back">
          <i class="fa-solid fa-arrow-left rtl:rotate-180" aria-hidden="true"></i>
        </button>
        @endif

        <div class="header-title-wrap">
          <span class="header-eyebrow" data-en="{{ now()->locale('en')->translatedFormat('l, j F Y') }}" data-ar="{{ now()->locale('ar')->translatedFormat('l، j F Y') }}">{{ now()->locale('en')->translatedFormat('l, j F Y') }}</span>
          <h2 class="header-title"
              data-en="@yield('page_title_en', 'Overview')" data-ar="@yield('page_title_ar', 'نظرة عامة')">@yield('page_title_en', 'Overview')</h2>
        </div>
        @include('layouts.partials.portal-notices-trigger', ['audience' => 'students'])
      </div>

      @php
        $headerStudent = auth('student')->user();
        $headerUnreadNotifications = $headerStudent ? $headerStudent->unreadNotifications()->latest()->limit(10)->get() : collect();
        $headerUnreadCount = $headerStudent ? $headerStudent->unreadNotifications()->count() : 0;
        $headerRegistrations = $headerStudent
            ? \App\Models\Registration::with('subject')
                ->where('student_id', $headerStudent->id)
                ->whereIn('status', ['pending', 'partially_paid', 'fully_paid'])
                ->latest()
                ->get()
            : collect();
        $headerDueCount = $headerRegistrations->filter(fn ($r) => $r->remaining_amount > 0)->count();
      @endphp
      <div class="portal-header-actions">
        <!-- Language Switcher -->
        <button id="langToggleBtn" type="button" class="btn btn-glass icon-btn header-opt" onclick="toggleLanguage()" title="Toggle language" aria-label="Toggle language">
          <i class="fa-solid fa-globe" aria-hidden="true"></i>
        </button>

        <!-- Accessibility Menu (سهولة الوصول) -->
        <div class="dropdown header-opt">
          <button class="btn btn-glass icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="سهولة الوصول" aria-label="Accessibility">
            <i class="fa-solid fa-universal-access" aria-hidden="true"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end p-2">
            <li><button type="button" class="dropdown-item gap-2 mb-1" onclick="document.documentElement.style.fontSize='110%'"><i class="fa-solid fa-magnifying-glass-plus fa-fw" aria-hidden="true"></i> <span data-en="Increase Font" data-ar="تكبير الخط">تكبير الخط</span></button></li>
            <li><button type="button" class="dropdown-item gap-2 mb-1" onclick="document.documentElement.style.fontSize='100%'"><i class="fa-solid fa-font fa-fw" aria-hidden="true"></i> <span data-en="Default Font" data-ar="الخط الافتراضي">الخط الافتراضي</span></button></li>
            <li><button type="button" class="dropdown-item gap-2" onclick="document.documentElement.style.fontSize='90%'"><i class="fa-solid fa-magnifying-glass-minus fa-fw" aria-hidden="true"></i> <span data-en="Decrease Font" data-ar="تصغير الخط">تصغير الخط</span></button></li>
          </ul>
        </div>

        <!-- Theme Cycle -->
        <button id="themeCycleBtn" class="btn btn-glass icon-btn header-opt" data-icon-set="fa" type="button" title="Switch theme" aria-label="Switch theme">
          <i class="fa-solid fa-crown" aria-hidden="true"></i>
        </button>

        <span class="header-divider header-opt" aria-hidden="true"></span>

        <button class="btn btn-glass icon-btn position-relative header-opt" type="button" data-open-saved-lectures title="التنزيلات" aria-label="التنزيلات">
          <i class="fa-solid fa-circle-down" aria-hidden="true"></i>
          <span class="saved-lectures-count position-absolute badge rounded-pill bg-danger" data-saved-count style="top: -2px; inset-inline-end: -2px; font-size: 0.65rem;">0</span>
        </button>

        <!-- My Invoices — slide-in side panel listing every subject registration with its payment status -->
        <button class="btn btn-glass icon-btn position-relative" type="button" id="studentInvoicesBtn" data-bs-toggle="offcanvas" data-bs-target="#studentInvoicesPanel" aria-controls="studentInvoicesPanel" title="فواتيري" aria-label="فواتيري">
          <i class="fa-solid fa-receipt" aria-hidden="true"></i>
          <span class="position-absolute badge rounded-pill bg-danger {{ $headerDueCount > 0 ? '' : 'd-none' }}" style="top: -2px; inset-inline-end: -2px; font-size: 0.65rem;">{{ $headerDueCount }}</span>
        </button>

        <!-- Notifications Bell -->
        <div class="dropdown">
          <button class="btn btn-glass icon-btn position-relative portal-bell" type="button" id="studentNotificationsBell" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="الإشعارات" aria-label="الإشعارات">
            <i class="fa-solid fa-bell portal-bell-glyph" aria-hidden="true"></i>
            <span id="studentNotificationsBadge" class="position-absolute badge rounded-pill bg-danger {{ $headerUnreadCount > 0 ? '' : 'd-none' }}" style="top: -2px; inset-inline-end: -2px; font-size: 0.65rem;">{{ $headerUnreadCount }}</span>
          </button>
          <div class="dropdown-menu dropdown-menu-end p-0 notification-dropdown" aria-labelledby="studentNotificationsBell">
            <div class="portal-notif-head">
              <span class="portal-notif-title">
                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                <span data-en="Notifications" data-ar="الإشعارات">الإشعارات</span>
                <span class="portal-notif-count {{ $headerUnreadCount > 0 ? '' : 'd-none' }}" id="studentNotifCount">{{ $headerUnreadCount }}</span>
              </span>
              <button type="button" class="portal-notif-markall" id="studentMarkAllReadBtn">
                <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                <span data-en="Mark all read" data-ar="تعليم الكل كمقروء">تعليم الكل كمقروء</span>
              </button>
            </div>
            <div id="studentNotificationsList" class="portal-notif-list">
              @forelse($headerUnreadNotifications as $notification)
                @include('layouts.partials.portal-notif-item', ['href' => str_replace('/public/student', '/student', $notification->data['url'] ?? '#'), 'itemClass' => 'student-notification-item'])
              @empty
                <div class="portal-notif-empty" id="studentNoNotificationsMsg">
                  <i class="fa-solid fa-bell-slash" aria-hidden="true"></i>
                  <strong data-en="You're all caught up" data-ar="لا توجد إشعارات جديدة">لا توجد إشعارات جديدة</strong>
                  <p class="mb-0" data-en="New alerts will appear here" data-ar="ستظهر التنبيهات الجديدة هنا">ستظهر التنبيهات الجديدة هنا</p>
                </div>
              @endforelse
            </div>
          </div>
        </div>

        <!-- Profile Mini — opens a dropdown with profile & logout -->
        <div class="dropdown">
          <button type="button" class="header-profile-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
            <span class="position-relative d-inline-flex">
              <img src="{{ $headerStudent?->photo_url ?? asset('assets/admin/media/avatars/blank.png') }}" alt="">
              @if($headerStudent && $headerStudent->email_verified_at)
                <span class="position-absolute d-flex align-items-center justify-content-center rounded-circle" style="bottom: -2px; inset-inline-end: -2px; width: 15px; height: 15px; background: var(--accent-color); border: 2px solid var(--bg-secondary);" title="طالب موثوق">
                  <i class="fa-solid fa-check" style="color: var(--accent-contrast); font-size: 10px; line-height: 1; -webkit-text-stroke: 1px currentColor;" aria-hidden="true"></i>
                </span>
              @endif
            </span>
            <span class="header-profile-name">{{ $headerStudent?->name }}</span>
            <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end p-2" style="min-width: 220px;">
            <li class="px-2 pt-1 pb-2 d-md-none">
              <div class="fw-bold text-truncate" style="color: var(--text-primary);">{{ $headerStudent?->name }}</div>
              <div class="fs-8" style="color: var(--text-muted);" data-en="Student" data-ar="طالب">Student</div>
            </li>
            <li class="d-md-none"><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item gap-2" href="{{ route('student.profile') }}">
                <i class="fa-solid fa-circle-user fa-fw" style="color: var(--accent-color);" aria-hidden="true"></i>
                <span data-en="My Profile" data-ar="الملف الشخصي">الملف الشخصي</span>
              </a>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form action="{{ route('student.logout') }}" method="POST">
                @csrf
                <button type="submit" class="dropdown-item gap-2" style="color: var(--portal-danger);">
                  <i class="fa-solid fa-right-from-bracket fa-fw portal-logout-glyph" aria-hidden="true"></i>
                  <span data-en="Logout" data-ar="تسجيل الخروج">تسجيل الخروج</span>
                </button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <!-- My Invoices — slide-in side panel (Bootstrap Offcanvas), reachable from every
         student page so payment status is never just "hidden" behind the groups page. -->
    <div class="offcanvas offcanvas-end student-invoices-panel" tabindex="-1" id="studentInvoicesPanel" aria-labelledby="studentInvoicesPanelLabel" style="width: 400px; max-width: 92vw; background: var(--bg-primary); border-inline-start: 1px solid var(--separator-color);">
      <div class="offcanvas-header" style="border-bottom: 1px solid var(--separator-color);">
        <h5 class="offcanvas-title fw-bold d-flex align-items-center gap-2" id="studentInvoicesPanelLabel" style="color: var(--text-primary);">
          <i class="fa-solid fa-receipt" style="color: var(--accent-color);"></i>
          <span data-en="My Invoices" data-ar="فواتيري">فواتيري</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
      </div>
      <div class="offcanvas-body p-0">
        @if($headerRegistrations->isEmpty())
          <div class="text-center p-5">
            <i class="fa-solid fa-receipt fs-1 mb-3 d-block opacity-50" style="color: var(--accent-color);"></i>
            <p class="opacity-75 mb-3" style="color: var(--text-primary);" data-en="You don't have any subject registrations yet." data-ar="لا يوجد لديك أي تسجيل في مواد بعد.">You don't have any subject registrations yet.</p>
            <a href="{{ route('student.programs') }}" class="btn btn-luxury px-4 py-2" data-en="Browse Programs" data-ar="تصفح البرامج">Browse Programs</a>
          </div>
        @else
          <div class="d-flex flex-column gap-3 p-3">
            @php $headerCurrency = \App\Models\SiteSetting::current()->options['currency'] ?? 'JOD'; @endphp
            @foreach($headerRegistrations as $registration)
              @php
                $statusMeta = match($registration->status) {
                  'fully_paid' => ['label_ar' => 'مدفوع بالكامل', 'label_en' => 'Fully Paid', 'color' => '#10b981'],
                  'partially_paid' => ['label_ar' => 'مدفوع جزئياً', 'label_en' => 'Partially Paid', 'color' => '#eab308'],
                  default => ['label_ar' => 'قيد الانتظار', 'label_en' => 'Pending', 'color' => '#eab308'],
                };
              @endphp
              <div class="rounded-3 p-3" style="background: var(--bg-secondary); border: 1px solid var(--separator-color);">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                  <span class="fw-bold" style="color: var(--text-primary);">{{ $registration->subject->name ?? '-' }}</span>
                  <span class="badge rounded-pill flex-shrink-0" style="background: color-mix(in srgb, {{ $statusMeta['color'] }} 18%, transparent); color: {{ $statusMeta['color'] }};"
                        data-en="{{ $statusMeta['label_en'] }}" data-ar="{{ $statusMeta['label_ar'] }}">{{ $statusMeta['label_ar'] }}</span>
                </div>
                <div class="d-flex justify-content-between fs-7 mb-1" style="color: var(--text-secondary);">
                  <span data-en="Total Fee" data-ar="الرسوم الكلية">الرسوم الكلية</span>
                  <span>{{ number_format($registration->fee_snapshot, 2) }} {{ $headerCurrency }}</span>
                </div>
                <div class="d-flex justify-content-between fs-7 mb-2" style="color: var(--text-secondary);">
                  <span data-en="Paid" data-ar="المدفوع">المدفوع</span>
                  <span>{{ number_format($registration->amount_paid, 2) }} {{ $headerCurrency }}</span>
                </div>
                @if($registration->remaining_amount > 0)
                  <div class="d-flex justify-content-between align-items-center pt-2" style="border-top: 1px dashed var(--separator-color);">
                    <span class="fw-bold fs-7" style="color: #eab308;" data-en="Remaining" data-ar="المتبقي">المتبقي</span>
                    <span class="fw-bold" style="color: #eab308;">{{ number_format($registration->remaining_amount, 2) }} {{ $headerCurrency }}</span>
                  </div>
                  <a href="{{ route('student.registrations.show', $registration) }}" data-quick-pay="{{ $registration->id }}" class="btn btn-luxury w-100 mt-3 py-2 rounded-pill fs-7 fw-bold">
                    <i class="fa-solid fa-credit-card me-1"></i>
                    <span data-en="Complete Payment" data-ar="استكمال الدفع">استكمال الدفع</span>
                  </a>
                @else
                  <a href="{{ route('student.registrations.show', $registration) }}" class="btn btn-glass w-100 mt-2 py-2 rounded-pill fs-7">
                    <span data-en="View Details" data-ar="عرض التفاصيل">عرض التفاصيل</span>
                  </a>
                @endif
              </div>
            @endforeach
          </div>
        @endif
      </div>
    </div>
