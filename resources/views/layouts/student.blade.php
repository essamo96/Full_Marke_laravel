@php
    $isRtl = app()->getLocale() === 'ar';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="theme-gold" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="referrer" content="strict-origin-when-cross-origin">
  <meta name="color-scheme" content="dark light">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Student Dashboard | FULL MARK ACADEMY')</title>
  <meta name="description" content="Student Dashboard for Full Mark Academy">

  <!-- Favicons -->
  <link rel="icon" type="image/png" href="{{ asset('site/images/logo_v2_blue.png') }}">
  <link rel="shortcut icon" href="{{ asset('site/images/logo_v2_blue.png') }}">

  <!-- Typography -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Tajawal:wght@400;500;700;800&family=Outfit:wght@300;400;600;700;800&family=Almarai:wght@300;400;700&display=swap" rel="stylesheet">

  <!-- CSS Libraries -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <!-- Tailwind CSS -->
  @vite('resources/css/app.css')

  <!-- Custom Theme Stylesheets -->
  <link rel="stylesheet" href="{{ asset_ver('site/css/variables.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/themes/dark.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/themes/light.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/themes/gold.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/animations/transitions.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/animations/scroll-effects.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/landing.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/hero-animation.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('student/css/dashboard.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('assets/css/student-saved.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('site/css/rtl.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('assets/css/portal.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('assets/css/announcements.css') }}">

  <!-- Theme loading script -->
  <script src="{{ asset_ver('site/js/theme-manager.js') }}"></script>

  @stack('styles')
</head>
<body class="position-relative overflow-x-hidden selection:bg-gold-light selection:text-black">

@include('layouts.partials.student-sidebar')

@include('layouts.partials.student-header')

    <!-- ════ MAIN CONTENT ════ -->
    <main class="dashboard-main" id="main-content" tabindex="-1">
      <div class="container-fluid px-0">

@yield('content')

      </div>
    </main>


  </div>

  @auth('student')
    @include('student.partials.saved-lectures-drawer')
    @include('student.partials.quick-actions')
  @endauth

  <!-- Chat Widget (Floating) -->
  <button type="button" class="btn btn-luxury portal-fab" aria-label="Chat" title="تواصل معنا">
    <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
  </button>

  @include('layouts.partials.portal-notices-modal', ['audience' => 'students'])

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="{{ asset_ver('site/js/lang.js') }}"></script>
  <script src="{{ asset_ver('assets/js/dashboard-sidebar.js') }}"></script>
  <script src="{{ asset_ver('student/js/dashboard.js') }}"></script>
  @auth('student')
    <script src="{{ asset_ver('assets/js/student-hls-shelf.js') }}"></script>
    <script src="{{ asset_ver('assets/js/student-saved-drawer.js') }}"></script>
  @endauth
  <script>
    // Initialize Theme Cycle logic dynamically using existing mechanism if available, 
    // or handle it individually for the dashboard.
    const cycleBtn = document.getElementById('themeCycleBtn');
    if(cycleBtn) {
      cycleBtn.addEventListener('click', () => {
        window.dispatchEvent(new Event('themeCycleRequest'));
      });
    }

    // Border RTL fix script
    document.addEventListener('languageChanged', (e) => {
      // Dynamic adjust border-start to border-end based on RTL
      const borders = document.querySelectorAll('.border-start, .border-end');
      borders.forEach(el => {
        if (e.detail.dir === 'rtl') {
          if (el.classList.contains('border-start')) {
            el.classList.replace('border-start', 'border-end');
          }
        } else {
          if (el.classList.contains('border-end')) {
            el.classList.replace('border-end', 'border-start');
          }
        }
      });
    });
  </script>

  @auth('student')
  <!-- Notifications: mark-read handlers -->
  <script>
    (function () {
      const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

      function postJson(url) {
        return fetch(url, {
          method: 'POST',
          keepalive: true,
          headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          }
        });
      }

      document.addEventListener('click', function (e) {
        const item = e.target.closest('.student-notification-item');
        if (item) {
          postJson(`/student/notifications/${item.dataset.id}/read`);
        }
      });

      const markAllBtn = document.getElementById('studentMarkAllReadBtn');
      if (markAllBtn) {
        markAllBtn.addEventListener('click', function () {
          postJson('{{ route("student.notifications.read-all") }}').then(function () {
            document.querySelectorAll('.student-notification-item').forEach(el => el.remove());
            const list = document.getElementById('studentNotificationsList');
            if (list && !document.getElementById('studentNoNotificationsMsg')) {
              const empty = document.createElement('div');
              empty.className = 'portal-notif-empty';
              empty.id = 'studentNoNotificationsMsg';
              empty.innerHTML = '<i class="fa-solid fa-bell-slash" aria-hidden="true"></i><strong>لا توجد إشعارات جديدة</strong><p class="mb-0">ستظهر التنبيهات الجديدة هنا</p>';
              list.appendChild(empty);
            }
            ['studentNotificationsBadge', 'studentNotifCount'].forEach(function (id) {
              const el = document.getElementById(id);
              if (el) {
                el.classList.add('d-none');
                el.textContent = '0';
              }
            });
          });
        });
      }
    })();
  </script>

  <!-- Notifications: real-time delivery -->
  <script src="https://cdn.jsdelivr.net/npm/pusher-js@8.3.0/dist/web/pusher.min.js"></script>
  <script>
    (function () {
      if (typeof Pusher === 'undefined') return;

      const connection = '{{ config("broadcasting.default", "pusher") }}';
      const isReverb = connection === 'reverb';
      const appKey = isReverb ? '{{ config("broadcasting.connections.reverb.key") }}' : '{{ config("broadcasting.connections.pusher.key") }}';
      if (!appKey) return;

      const pusherOptions = {
        cluster: '{{ config("broadcasting.connections.pusher.options.cluster", "mt1") }}',
        forceTLS: true,
        disableStats: true,
        enabledTransports: ['ws', 'wss']
      };
      if (isReverb) {
        pusherOptions.wsHost = window.location.hostname;
        pusherOptions.wsPort = {{ config('broadcasting.connections.reverb.options.port', 8080) }};
        pusherOptions.forceTLS = false;
      }

      const pusher = new Pusher(appKey, pusherOptions);
      const channel = pusher.subscribe('student-notifications.{{ auth("student")->id() }}');

      // Back/forward cache: the browser force-closes open sockets when the page
      // is frozen ("Page entered Back-Forward Cache"). Close it ourselves on
      // pagehide and reconnect when the page is restored from the cache.
      window.addEventListener('pagehide', function () { pusher.disconnect(); });
      window.addEventListener('pageshow', function (e) { if (e.persisted) pusher.connect(); });

      // Icon + hue per event, matching layouts/partials/portal-notif-item
      const NOTIF_KINDS = {
        StudentFeeDuesEvent: ['fa-file-invoice-dollar', 'hue-amber'],
        StudentPaymentConfirmedEvent: ['fa-circle-check', 'hue-emerald'],
        NewExamPublishedEvent: ['fa-file-pen', 'hue-orange'],
        NewGroupNoteEvent: ['fa-note-sticky', 'hue-violet'],
        ExamStartingNowEvent: ['fa-stopwatch', 'hue-red'],
        ProfileChangeReviewedEvent: ['fa-id-card', 'hue-teal']
      };

      function handleIncoming(data, eventName) {
        const message = typeof data.message === 'object' ? data.message.message : data.message;
        const url = data.url || '#';
        const kind = NOTIF_KINDS[eventName] || ['fa-bell', 'hue-blue'];

        // Bell badge + panel counter
        ['studentNotificationsBadge', 'studentNotifCount'].forEach(function (id) {
          const el = document.getElementById(id);
          if (el) {
            const current = parseInt(el.textContent || '0', 10) || 0;
            el.textContent = current + 1;
            el.classList.remove('d-none');
          }
        });

        // Dropdown list
        const list = document.getElementById('studentNotificationsList');
        const noMsg = document.getElementById('studentNoNotificationsMsg');
        if (noMsg) noMsg.remove();
        if (list) {
          const item = document.createElement('a');
          item.href = url;
          item.className = 'portal-notif-item student-notification-item ' + kind[1];
          item.dataset.id = data.id || '';
          item.innerHTML = `
            <span class="portal-notif-icon"><i class="fa-solid ${kind[0]}" aria-hidden="true"></i></span>
            <span class="portal-notif-body">
              <span class="portal-notif-text"></span>
              <span class="portal-notif-time"><i class="fa-regular fa-clock" aria-hidden="true"></i> الآن</span>
            </span>
          `;
          item.querySelector('.portal-notif-text').textContent = message;
          item.querySelector('.portal-notif-text').title = message;
          list.insertAdjacentElement('afterbegin', item);
          // keep the dropdown to the latest 5
          while (list.children.length > 5) list.lastElementChild.remove();
        }

        showStudentToast(message, kind);

        // Play Notification Sound
        var audio = new Audio('{{ asset("assets/sounds/notification.mp3") }}');
        var playPromise = audio.play();
        if (playPromise !== undefined) {
          playPromise.catch(function(error) {
            console.log('Audio play failed: ', error);
          });
        }
      }

      function handleNewExam(data, eventName) {
          // First, do the regular processing (add to dropdown list, badge, sound)
          handleIncoming(data, eventName);
          
          const message = typeof data.message === 'object' ? data.message.message : data.message;
          const url = data.url || '#';
          
          // Show a large SweetAlert popup
          if (typeof Swal !== 'undefined') {
              Swal.fire({
                  title: 'امتحان جديد متاح!',
                  text: message,
                  icon: 'info',
                  showCancelButton: true,
                  confirmButtonText: 'الذهاب للامتحان الآن',
                  cancelButtonText: 'إغلاق',
                  confirmButtonColor: 'var(--accent-color)',
                  backdrop: `rgba(0,0,0,0.8)`
              }).then((result) => {
                  if (result.isConfirmed) {
                      window.location.href = url;
                  }
              });
          }
      }

      channel.bind('StudentFeeDuesEvent', function (d) { handleIncoming(d, 'StudentFeeDuesEvent'); });
      channel.bind('StudentPaymentConfirmedEvent', function (d) { handleIncoming(d, 'StudentPaymentConfirmedEvent'); });
      channel.bind('NewExamPublishedEvent', function (d) { handleNewExam(d, 'NewExamPublishedEvent'); });
      channel.bind('NewGroupNoteEvent', function (d) { handleIncoming(d, 'NewGroupNoteEvent'); });
      channel.bind('ExamStartingNowEvent', function (d) { handleNewExam(d, 'ExamStartingNowEvent'); });
      channel.bind('ProfileChangeReviewedEvent', function (d) {
        handleIncoming(d, 'ProfileChangeReviewedEvent');
        if (typeof Swal === 'undefined') return;
        var payload = (d && d.data && typeof d.data === 'object') ? Object.assign({}, d, d.data) : d;
        var approved = !!payload.approved;
        var rawMessage = payload.message;
        Swal.fire({
          title: approved ? 'تم قبول تحديث بياناتك' : 'تم رفض تحديث بياناتك',
          text: (typeof rawMessage === 'object' ? rawMessage.message : rawMessage) || '',
          icon: approved ? 'success' : 'error',
          confirmButtonText: 'حسناً'
        }).then(function (result) {
          if (result.isConfirmed && payload.url) window.location.href = payload.url;
        });
      });

      // Admin cleared this student's locked device — sign this open tab out
      // immediately instead of waiting for its next request. logout is a
      // POST route, so this submits a real form (not a GET redirect/fetch)
      // to make sure it works the same as the normal logout button.
      function forceLogoutNow() {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '{{ route('student.logout') }}';
        const csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = '_token';
        csrfInput.value = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        form.appendChild(csrfInput);
        document.body.appendChild(form);
        form.submit();
      }

      channel.bind('StudentForceLogoutEvent', function (data) {
        if (typeof Swal !== 'undefined') {
          Swal.fire({
            title: 'تم تسجيل الخروج',
            text: data.message || 'تم إلغاء ربط هذا الجهاز من لوحة الإدارة.',
            icon: 'info',
            allowOutsideClick: false,
            confirmButtonText: 'حسناً'
          }).then(forceLogoutNow);
        } else {
          forceLogoutNow();
        }
      });
    })();

    function showStudentToast(message, kind) {
      kind = kind || ['fa-bell', 'hue-blue'];
      const toast = document.createElement('div');
      toast.className = 'portal-toast ' + kind[1];
      toast.setAttribute('role', 'status');
      toast.innerHTML = `
        <span class="portal-notif-icon"><i class="fa-solid ${kind[0]}" aria-hidden="true"></i></span>
        <div class="portal-toast__text"></div>
      `;
      // textContent: the message carries user-entered data (exam titles, notes)
      toast.querySelector('.portal-toast__text').textContent = message;
      document.body.appendChild(toast);
      requestAnimationFrame(() => toast.classList.add('is-in'));
      setTimeout(() => {
        toast.classList.remove('is-in');
        setTimeout(() => toast.remove(), 300);
      }, 6000);
    }
  </script>
  @endauth
  @stack('scripts')
</body>
</html>
