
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
    <aside id="dashboardSidebar" class="dashboard-sidebar" aria-label="Teacher navigation">
      @php
        $sidebarTeacher = auth('teacher')->user();
        $openAcademic = request()->routeIs('teacher.subjects.*', 'teacher.groups.*', 'teacher.schedule.*', 'teacher.availability.*');
        $openStudents = request()->routeIs('teacher.students.*');
        $openContent = request()->routeIs('teacher.content.*', 'teacher.library.*');
        $openSessions = false;
        $openExams = request()->routeIs('teacher.exams.*', 'teacher.grading.*');
        $openFinance = request()->routeIs('teacher.finance.*');
        $openComm = false;
        $openProfile = request()->routeIs('teacher.profile.*');
        $sidebarTeacherPhoto = $sidebarTeacher && $sidebarTeacher->photo ? asset('storage/'.$sidebarTeacher->photo) : asset('site/images/img/logo_backup.png');
      @endphp

      <!-- Brand -->
      <div class="sidebar-brand">
        <a href="{{ route('teacher.dashboard') }}" class="sidebar-brand-link">
          <img id="portal-sidebar-logo" src="{{ asset('site/images/logo_v2_gold.png') }}" alt="" class="sidebar-brand-logo">
          <span class="sidebar-brand-text">
            <span class="sidebar-brand-name">FULL MARK</span>
            <span class="sidebar-brand-sub" data-en="Teacher Portal" data-ar="بوابة المعلم">Teacher Portal</span>
          </span>
        </a>
        <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close menu" title="إغلاق القائمة">
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
      </div>

      <!-- Profile -->
      <div class="sidebar-profile">
        <a href="{{ route('teacher.profile.edit') }}" class="sidebar-profile-card">
          <span class="sidebar-profile-avatar">
            <img src="{{ $sidebarTeacherPhoto }}" alt="">
          </span>
          <span class="sidebar-profile-meta">
            <span class="sidebar-profile-name"><span>{{ $sidebarTeacher?->name ?? '' }}</span></span>
            <span class="sidebar-profile-role">
              <i class="bi bi-person-workspace" aria-hidden="true"></i>
              <span data-en="Teacher" data-ar="معلم">Teacher</span>
            </span>
          </span>
        </a>
      </div>

      <nav class="sidebar-nav" aria-label="Main">
        <!-- Overview -->
        <a href="{{ route('teacher.dashboard') }}" class="sidebar-nav-item {{ request()->routeIs('teacher.dashboard') ? 'active' : '' }}" @if(request()->routeIs('teacher.dashboard')) aria-current="page" @endif>
          <i class="bi bi-grid-1x2 sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Overview" data-ar="الرئيسية">Overview</span>
        </a>

        <span class="sidebar-section-label" data-en="Teaching" data-ar="التدريس">Teaching</span>

        <!-- Academic Management -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openAcademic ? 'true' : 'false' }}" aria-controls="menuAcademic">
          <i class="bi bi-journal-bookmark sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Academic Mgmt" data-ar="الإدارة الأكاديمية">Academic Mgmt</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openAcademic ? 'expanded' : '' }}" id="menuAcademic">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('teacher.subjects.index') }}" class="sidebar-submenu-item" data-en="Programs" data-ar="البرامج الدراسية">Programs</a></li>
          <li><a href="{{ route('teacher.subjects.index') }}" class="sidebar-submenu-item" data-en="Courses" data-ar="المواد التعليمية">Courses</a></li>
          <li><a href="{{ route('teacher.groups.index') }}" class="sidebar-submenu-item" data-en="Study Groups" data-ar="المجموعات الدراسية">Study Groups</a></li>
          <li><a href="{{ route('teacher.schedule.index') }}" class="sidebar-submenu-item" data-en="Academic Schedule" data-ar="الجدول الأكاديمي">Academic Schedule</a></li>
          <li><a href="{{ route('teacher.availability.index') }}" class="sidebar-submenu-item" data-en="My Available Times" data-ar="أوقاتي المتاحة">My Available Times</a></li>
        </ul>
        </div>

        <!-- Students -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openStudents ? 'true' : 'false' }}" aria-controls="menuStudents">
          <i class="bi bi-people sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Students" data-ar="الطلاب">Students</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openStudents ? 'expanded' : '' }}" id="menuStudents">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('teacher.students.index') }}" class="sidebar-submenu-item" data-en="All Students" data-ar="جميع الطلاب">All Students</a></li>
          <li><a href="{{ route('teacher.students.index') }}" class="sidebar-submenu-item" data-en="Course Students" data-ar="طلاب المادة">Course Students</a></li>
          <li><a href="{{ route('teacher.groups.index') }}" class="sidebar-submenu-item" data-en="Attendance" data-ar="الحضور والغياب">Attendance</a></li>
          <li><a href="{{ route('teacher.grading.index') }}" class="sidebar-submenu-item" data-en="Performance" data-ar="الأداء الأكاديمي">Performance</a></li>
          <li><a href="{{ route('teacher.groups.index') }}" class="sidebar-submenu-item" data-en="Academic Notes" data-ar="الملاحظات الأكاديمية">Academic Notes</a></li>
        </ul>
        </div>

        <!-- Educational Content -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openContent ? 'true' : 'false' }}" aria-controls="menuContent">
          <i class="bi bi-collection-play sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Content" data-ar="المحتوى التعليمي">Content</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openContent ? 'expanded' : '' }}" id="menuContent">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('teacher.content.hub') }}" class="sidebar-submenu-item" data-en="Content Hub" data-ar="مركز المحتوى">Content Hub</a></li>
          <li><a href="{{ route('teacher.library.index') }}" class="sidebar-submenu-item {{ request()->routeIs('teacher.library.*') ? 'active' : '' }}" data-en="Resource Library" data-ar="مكتبة الموارد">Resource Library</a></li>
          <li><a href="{{ route('teacher.content.index') }}" class="sidebar-submenu-item" data-en="Files" data-ar="الملفات التعليمية">Files</a></li>
          <li><a href="{{ route('teacher.content.index') }}" class="sidebar-submenu-item" data-en="Videos" data-ar="الفيديوهات">Videos</a></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Recordings" data-ar="التسجيلات">Recordings</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Assignments" data-ar="الواجبات">Assignments</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><a href="{{ route('teacher.content.index') }}" class="sidebar-submenu-item" data-en="Resources" data-ar="الموارد التعليمية">Resources</a></li>
        </ul>
        </div>

        <!-- Sessions -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openSessions ? 'true' : 'false' }}" aria-controls="menuSessions">
          <i class="bi bi-camera-video sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Sessions" data-ar="الجلسات والمحاضرات">Sessions</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openSessions ? 'expanded' : '' }}" id="menuSessions">
        <ul class="sidebar-submenu">
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Upcoming" data-ar="الجلسات القادمة">Upcoming</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Live Sessions" data-ar="الجلسات المباشرة">Live Sessions</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Create Session" data-ar="إنشاء جلسة جديدة">Create Session</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Archive" data-ar="أرشيف الجلسات">Archive</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
        </ul>
        </div>

        <!-- Exams & Assessments -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openExams ? 'true' : 'false' }}" aria-controls="menuExams">
          <i class="bi bi-pencil-square sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Exams" data-ar="الامتحانات والتقييمات">Exams</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openExams ? 'expanded' : '' }}" id="menuExams">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('teacher.exams.index') }}" class="sidebar-submenu-item" data-en="Tests Management" data-ar="الامتحانات">Tests Management</a></li>
          <li><a href="{{ route('teacher.grading.index') }}" class="sidebar-submenu-item" data-en="Grading" data-ar="التصحيح">Grading</a></li>
          <li><a href="{{ route('teacher.grading.index') }}" class="sidebar-submenu-item" data-en="Scores" data-ar="الدرجات">Scores</a></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Surveys" data-ar="الاستبيانات والتقييمات">Surveys</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
        </ul>
        </div>

        <span class="sidebar-section-label" data-en="Management" data-ar="الإدارة">Management</span>

        <!-- Finance -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openFinance ? 'true' : 'false' }}" aria-controls="menuFinance">
          <i class="bi bi-wallet2 sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Finance" data-ar="المالية">Finance</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openFinance ? 'expanded' : '' }}" id="menuFinance">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('teacher.finance.index') }}" class="sidebar-submenu-item {{ request()->routeIs('teacher.finance.index') ? 'active' : '' }}" data-en="Overview" data-ar="نظرة عامة">Overview</a></li>
          <li><a href="{{ route('teacher.finance.groups') }}" class="sidebar-submenu-item {{ request()->routeIs('teacher.finance.groups') || request()->routeIs('teacher.finance.group') ? 'active' : '' }}" data-en="By Group" data-ar="حسب المجموعة">By Group</a></li>
          <li><a href="{{ route('teacher.finance.students') }}" class="sidebar-submenu-item {{ request()->routeIs('teacher.finance.students') || request()->routeIs('teacher.finance.registration') ? 'active' : '' }}" data-en="By Student" data-ar="حسب الطالب">By Student</a></li>
          <li><a href="{{ route('teacher.finance.students', ['filter' => 'outstanding']) }}" class="sidebar-submenu-item" data-en="Outstanding" data-ar="المبالغ المتبقية">Outstanding</a></li>
          <li><a href="{{ route('teacher.finance.payments') }}" class="sidebar-submenu-item {{ request()->routeIs('teacher.finance.payments') ? 'active' : '' }}" data-en="Payments" data-ar="سجل المدفوعات">Payments</a></li>
        </ul>
        </div>

        <!-- Reports -->
        <span class="sidebar-nav-item sidebar-nav-disabled" aria-disabled="true">
          <i class="bi bi-bar-chart sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Reports" data-ar="التقارير">Reports</span>
          <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span>
        </span>

        <!-- Communication -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openComm ? 'true' : 'false' }}" aria-controls="menuComm">
          <i class="bi bi-chat-left-dots sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="Communication" data-ar="التواصل">Communication</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openComm ? 'expanded' : '' }}" id="menuComm">
        <ul class="sidebar-submenu">
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Messages" data-ar="الرسائل">Messages</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Announcements" data-ar="الإعلانات">Announcements</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Mass Notification" data-ar="إرسال إشعار جماعي">Mass Notification</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
        </ul>
        </div>

        <span class="sidebar-section-label" data-en="Account" data-ar="الحساب">Account</span>

        <!-- Profile -->
        <button type="button" class="sidebar-nav-item accordion-trigger" aria-expanded="{{ $openProfile ? 'true' : 'false' }}" aria-controls="menuProfile">
          <i class="bi bi-person-gear sidebar-nav-item-icon" aria-hidden="true"></i>
          <span class="sidebar-nav-item-text" data-en="My Account" data-ar="حسابي">My Account</span>
          <i class="bi bi-chevron-down sidebar-nav-item-chevron" aria-hidden="true"></i>
        </button>
        <div class="sidebar-submenu-wrapper {{ $openProfile ? 'expanded' : '' }}" id="menuProfile">
        <ul class="sidebar-submenu">
          <li><a href="{{ route('teacher.profile.edit') }}" class="sidebar-submenu-item" data-en="Profile" data-ar="الملف الشخصي">Profile</a></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Resume & Certs" data-ar="الشهادات والخبرات">Resume &amp; Certs</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
          <li><span class="sidebar-submenu-item sidebar-item-disabled" data-en="Settings" data-ar="إعدادات الحساب">Settings</span> <span class="sidebar-soon-badge" data-en="Soon" data-ar="قريباً">Soon</span></li>
        </ul>
        </div>
      </nav>

      <div class="sidebar-footer">
        <!-- Phones: language & theme live here because the header hides them -->
        <div class="sidebar-prefs">
          <button type="button" class="sidebar-pref-btn" onclick="toggleLanguage()">
            <i class="bi bi-globe2" aria-hidden="true"></i>
            <span data-en="العربية" data-ar="English">العربية</span>
          </button>
          <button type="button" class="sidebar-pref-btn" data-theme-cycle>
            <i class="bi bi-palette2" aria-hidden="true"></i>
            <span data-en="Theme" data-ar="المظهر">Theme</span>
          </button>
        </div>
        <form method="POST" action="{{ route('teacher.logout') }}">
          @csrf
          <button type="submit" class="sidebar-nav-item sidebar-logout">
            <i class="bi bi-box-arrow-left sidebar-nav-item-icon" aria-hidden="true"></i>
            <span class="sidebar-nav-item-text" data-en="Logout" data-ar="تسجيل الخروج">Logout</span>
          </button>
        </form>
      </div>
    </aside>
