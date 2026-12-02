    <header class="dashboard-header">
      <div class="header-start">
        <!-- Drawer toggle (below 992px) -->
        <button type="button" class="btn btn-glass icon-btn sidebar-toggle-btn" data-sidebar-toggle aria-controls="dashboardSidebar" aria-expanded="false" aria-label="Open menu" title="القائمة">
          <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>

        @if(!Request::is('teacher/dashboard') && !Request::is('teacher'))
        <!-- Back Button -->
        <button type="button" class="btn btn-glass icon-btn" onclick="history.back()" title="عودة" aria-label="Back">
          <i class="fa-solid fa-arrow-left rtl:rotate-180" aria-hidden="true"></i>
        </button>
        @endif

        <div class="header-title-wrap">
          <span class="header-eyebrow" data-en="{{ now()->locale('en')->translatedFormat('l, j F Y') }}" data-ar="{{ now()->locale('ar')->translatedFormat('l، j F Y') }}">{{ now()->locale('en')->translatedFormat('l, j F Y') }}</span>
          <h2 class="header-title"
              data-en="@yield('page_title_en', 'Overview')" data-ar="@yield('page_title_ar', 'الرئيسية')">@yield('page_title_en', 'Overview')</h2>
        </div>
        @include('layouts.partials.portal-notices-trigger', ['audience' => 'teachers'])
      </div>

      @php
        $headerTeacher = auth('teacher')->user();
        $headerUnreadNotifications = $headerTeacher ? $headerTeacher->unreadNotifications()->latest()->limit(10)->get() : collect();
        $headerUnreadCount = $headerTeacher ? $headerTeacher->unreadNotifications()->count() : 0;
        $headerTeacherPhoto = $headerTeacher && $headerTeacher->photo ? asset('storage/'.$headerTeacher->photo) : asset('site/images/img/logo_backup.png');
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

        <!-- Notifications -->
        <div class="dropdown">
          <button class="btn btn-glass icon-btn position-relative portal-bell" type="button" id="teacherNotificationsBell" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="الإشعارات" aria-label="الإشعارات">
            <i class="fa-solid fa-bell portal-bell-glyph" aria-hidden="true"></i>
            <span id="teacherNotificationsBadge" class="position-absolute badge rounded-pill bg-danger {{ $headerUnreadCount > 0 ? '' : 'd-none' }}" style="top: -2px; inset-inline-end: -2px; font-size: 0.65rem;">{{ $headerUnreadCount }}</span>
          </button>
          <div class="dropdown-menu dropdown-menu-end p-0 notification-dropdown" aria-labelledby="teacherNotificationsBell">
            <div class="portal-notif-head">
              <span class="portal-notif-title">
                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                <span data-en="Notifications" data-ar="الإشعارات">الإشعارات</span>
                <span class="portal-notif-count {{ $headerUnreadCount > 0 ? '' : 'd-none' }}" id="teacherNotifCount">{{ $headerUnreadCount }}</span>
              </span>
              <button type="button" class="portal-notif-markall" id="teacherMarkAllReadBtn">
                <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                <span data-en="Mark all read" data-ar="تعليم الكل كمقروء">تعليم الكل كمقروء</span>
              </button>
            </div>
            <div id="teacherNotificationsList" class="portal-notif-list">
              @forelse($headerUnreadNotifications as $notification)
                @include('layouts.partials.portal-notif-item', ['href' => $notification->data['url'] ?? '#', 'itemClass' => 'teacher-notification-item'])
              @empty
                <div class="portal-notif-empty" id="teacherNoNotificationsMsg">
                  <i class="fa-solid fa-bell-slash" aria-hidden="true"></i>
                  <strong data-en="You're all caught up" data-ar="لا توجد إشعارات جديدة">لا توجد إشعارات جديدة</strong>
                  <p class="mb-0" data-en="New alerts will appear here" data-ar="ستظهر التنبيهات الجديدة هنا">ستظهر التنبيهات الجديدة هنا</p>
                </div>
              @endforelse
            </div>
          </div>
        </div>

        <!-- Profile Mini — dropdown with profile & logout -->
        <div class="dropdown">
          <button type="button" class="header-profile-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
            <img src="{{ $headerTeacherPhoto }}" alt="">
            <span class="header-profile-name">{{ $headerTeacher?->name }}</span>
            <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end p-2" style="min-width: 220px;">
            <li class="px-2 pt-1 pb-2 d-md-none">
              <div class="fw-bold text-truncate" style="color: var(--text-primary);">{{ $headerTeacher?->name }}</div>
              <div class="fs-8" style="color: var(--text-muted);" data-en="Teacher" data-ar="معلم">Teacher</div>
            </li>
            <li class="d-md-none"><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item gap-2" href="{{ route('teacher.profile.edit') }}">
                <i class="fa-solid fa-circle-user fa-fw" style="color: var(--accent-color);" aria-hidden="true"></i>
                <span data-en="My Profile" data-ar="الملف الشخصي">الملف الشخصي</span>
              </a>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form action="{{ route('teacher.logout') }}" method="POST">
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
