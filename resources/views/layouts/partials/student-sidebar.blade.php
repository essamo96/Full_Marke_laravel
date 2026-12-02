
  <a href="#main-content" class="portal-skip-link" data-en="Skip to content" data-ar="تخطَّ إلى المحتوى">Skip to content</a>

  <!-- Ambient background (theme-accent tinted, desktop only) -->
  <div class="portal-ambient" aria-hidden="true">
    <span class="portal-ambient__orb portal-ambient__orb--a"></span>
    <span class="portal-ambient__orb portal-ambient__orb--b"></span>
  </div>

  <div class="dashboard-wrapper">
    <!-- Drawer backdrop (phones & tablets) -->
    <div id="sidebarOverlay" class="sidebar-overlay" aria-hidden="true"></div>

    <!-- ════ SIDEBAR ════ -->
    <aside id="dashboardSidebar" class="dashboard-sidebar" aria-label="Student navigation">
      @php
        $sidebarStudent = auth('student')->user();
        $openAcademy = request()->routeIs('student.programs', 'student.groups', 'student.groups.*', 'student.schedule', 'student.resources');
        $openExams = request()->routeIs('student.exams.*', 'student.results.*');
        $openFinance = request()->routeIs('student.registrations', 'student.registrations.*', 'student.checkout');
        $openComm = false;
      @endphp

      <!-- Brand -->
      <div class="sidebar-brand">
        <a href="{{ route('student.dashboard') }}" class="sidebar-brand-link">
          <img id="portal-sidebar-logo" src="{{ asset('site/images/logo_v2_gold.png') }}" alt="" class="sidebar-brand-logo">
          <span class="sidebar-brand-text">
            <span class="sidebar-brand-name">FULL MARK</span>
            <span class="sidebar-brand-sub" data-en="Student Portal" data-ar="بوابة الطالب">Student Portal</span>
          </span>
        </a>
        <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close menu" title="إغلاق القائمة">
          <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
      </div>

      <!-- Profile -->
      <div class="sidebar-profile">
        <a href="{{ route('student.profile') }}" class="sidebar-profile-card">
          <span class="sidebar-profile-avatar">
            <img src="{{ $sidebarStudent?->photo_url ?? asset('assets/admin/media/avatars/blank.png') }}" alt="">
          </span>
          <span class="sidebar-profile-meta">
            <span class="sidebar-profile-name">
              <span>{{ $sidebarStudent?->name ?? '' }}</span>
              @if($sidebarStudent?->status)
                <i class="fa-solid fa-circle-check" title="حساب مفعل" aria-label="حساب مفعل"></i>
              @endif
            </span>
            <span class="sidebar-profile-role">
              <i class="fa-solid fa-user-graduate" aria-hidden="true"></i>
              <span data-en="Student" data-ar="طالب">Student</span>
            </span>
          </span>
        </a>
      </div>

      <nav class="sidebar-nav" aria-label="Main">
        <!-- Dashboard -->
        <a href="{{ route('student.dashboard') }}" class="sidebar-nav-item hue-blue {{ request()->routeIs('student.dashboard') ? 'active' : '' }}" @if(request()->routeIs('student.dashboard')) aria-current="page" @endif>
          <i class="fa-solid fa-house-chimney sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Overview" data-ar="الرئيسية">Overview</span>
        </a>

        <button type="button" class="sidebar-nav-item hue-amber" data-open-saved-lectures>
          <i class="fa-solid fa-bookmark sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Saved lectures" data-ar="محاضراتي المحفوظة">Saved lectures</span>
          <span class="saved-lectures-count" data-saved-count>0</span>
        </button>

        <span class="sidebar-section-label" data-en="Learning" data-ar="التعلّم">Learning</span>

        <!-- Academy -->
        <button type="button" class="sidebar-nav-item accordion-trigger hue-violet" aria-expanded="{{ $openAcademy ? 'true' : 'false' }}" aria-controls="menuAcademy">
          <i class="fa-solid fa-graduation-cap sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Academy" data-ar="الأكاديمية">Academy</span>
          <i class="fa-solid fa-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper hue-violet {{ $openAcademy ? 'expanded' : '' }}" id="menuAcademy">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('student.programs') }}" class="sidebar-submenu-item {{ request()->routeIs('student.programs') ? 'active' : '' }}" data-en="Programs" data-ar="البرامج الدراسية">Programs</a></li>
          <li><a href="{{ route('student.groups') }}" class="sidebar-submenu-item {{ request()->routeIs('student.groups') || request()->routeIs('student.groups.*') ? 'active' : '' }}" data-en="Study Groups & Sessions" data-ar="المجموعات والجلسات الدراسية">Study Groups &amp; Sessions</a></li>
          <li><a href="{{ route('student.schedule') }}" class="sidebar-submenu-item {{ request()->routeIs('student.schedule') ? 'active' : '' }}" data-en="My Schedule" data-ar="جدولي الدراسي">My Schedule</a></li>
          <li><a href="{{ route('student.resources') }}" class="sidebar-submenu-item {{ request()->routeIs('student.resources') ? 'active' : '' }}" data-en="Resources" data-ar="الموارد التعليمية">Resources</a></li>
        </ul>
        </div>

        <!-- Exams -->
        <button type="button" class="sidebar-nav-item accordion-trigger hue-orange" aria-expanded="{{ $openExams ? 'true' : 'false' }}" aria-controls="menuExams">
          <i class="fa-solid fa-file-pen sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Exams & Assessments" data-ar="الامتحانات والتقييمات">Exams &amp; Assessments</span>
          <i class="fa-solid fa-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper hue-orange {{ $openExams ? 'expanded' : '' }}" id="menuExams">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('student.exams.index') }}" class="sidebar-submenu-item {{ request()->routeIs('student.exams.*') ? 'active' : '' }}" data-en="Exams" data-ar="الامتحانات">Exams</a></li>
          <li><a href="{{ route('student.results.index') }}" class="sidebar-submenu-item {{ request()->routeIs('student.results.*') ? 'active' : '' }}" data-en="Results" data-ar="النتائج">Results</a></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Assessments" data-ar="التقييمات">Assessments</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Certificates" data-ar="الشهادات">Certificates</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
        </ul>
        </div>

        <!-- Attendance (single destination → direct link, no one-item accordion) -->
        <a href="{{ route('student.attendance.index') }}" class="sidebar-nav-item hue-emerald {{ request()->routeIs('student.attendance.*') ? 'active' : '' }}" @if(request()->routeIs('student.attendance.*')) aria-current="page" @endif>
          <i class="fa-solid fa-calendar-check sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Attendance" data-ar="الحضور والغياب">Attendance</span>
        </a>

        <span class="sidebar-section-label" data-en="Account & Payments" data-ar="الحساب والمدفوعات">Account &amp; Payments</span>

        <!-- Financials -->
        <button type="button" class="sidebar-nav-item accordion-trigger hue-teal" aria-expanded="{{ $openFinance ? 'true' : 'false' }}" aria-controls="menuFinance">
          <i class="fa-solid fa-wallet sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Financials" data-ar="المالية">Financials</span>
          <i class="fa-solid fa-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper hue-teal {{ $openFinance ? 'expanded' : '' }}" id="menuFinance">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('student.registrations') }}" class="sidebar-submenu-item {{ request()->routeIs('student.registrations') || request()->routeIs('student.registrations.*') ? 'active' : '' }}" data-en="My Registrations" data-ar="طلباتي">My Registrations</a></li>
          <li><a href="{{ route('student.checkout') }}" class="sidebar-submenu-item {{ request()->routeIs('student.checkout') ? 'active' : '' }}" data-en="Checkout" data-ar="الدفع">Checkout</a></li>
        </ul>
        </div>

        <!-- Cart -->
        <a href="{{ route('student.cart') }}" class="sidebar-nav-item hue-pink {{ request()->routeIs('student.cart') ? 'active' : '' }}" @if(request()->routeIs('student.cart')) aria-current="page" @endif>
          <i class="fa-solid fa-cart-shopping sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="My Cart" data-ar="سلة التسجيل">My Cart</span>
        </a>

        <!-- Communication -->
        <button type="button" class="sidebar-nav-item accordion-trigger hue-indigo" aria-expanded="{{ $openComm ? 'true' : 'false' }}" aria-controls="menuComm">
          <i class="fa-solid fa-comments sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Communication" data-ar="التواصل">Communication</span>
          <i class="fa-solid fa-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper hue-indigo {{ $openComm ? 'expanded' : '' }}" id="menuComm">
        <ul class="sidebar-submenu">
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Messages" data-ar="الرسائل">Messages</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Announcements" data-ar="الإعلانات">Announcements</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><a href="{{ route('site.home') }}#contact" class="sidebar-submenu-item" data-en="Support" data-ar="الدعم الفني">Support</a></li>
        </ul>
        </div>

        <!-- Profile -->
        <a href="{{ route('student.profile') }}" class="sidebar-nav-item hue-cyan {{ request()->routeIs('student.profile', 'student.profile.*') ? 'active' : '' }}" @if(request()->routeIs('student.profile', 'student.profile.*')) aria-current="page" @endif>
          <i class="fa-solid fa-user-shield sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Profile & Security" data-ar="الملف الشخصي والأمان">Profile &amp; Security</span>
        </a>
      </nav>

      <div class="sidebar-footer">
        <!-- Phones: language & theme live here because the header hides them -->
        <div class="sidebar-prefs">
          <button type="button" class="sidebar-pref-btn" onclick="toggleLanguage()">
            <i class="fa-solid fa-globe" aria-hidden="true"></i>
            <span data-en="العربية" data-ar="English">العربية</span>
          </button>
          <button type="button" class="sidebar-pref-btn" data-theme-cycle>
            <i class="fa-solid fa-palette" aria-hidden="true"></i>
            <span data-en="Theme" data-ar="المظهر">Theme</span>
          </button>
        </div>
        <form action="{{ route('student.logout') }}" method="POST">
          @csrf
          <button type="submit" class="sidebar-nav-item sidebar-logout hue-red">
            <i class="fa-solid fa-right-from-bracket sidebar-nav-item-icon" aria-hidden="true"></i>
            <span class="sidebar-nav-item-text" data-en="Logout" data-ar="تسجيل الخروج">Logout</span>
          </button>
        </form>
      </div>
    </aside>
