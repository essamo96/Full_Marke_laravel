@extends('layouts.student-auth')

@section('title', 'Student Login | FULL MARK ACADEMY')

@section('content')
          @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
          @endif
          @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
          @endif
          @if ($recovery = session('device_recovery'))
            {{-- Device-replacement quota used up: the way back is a passkey (it survives a cookie wipe) or support. --}}
            <div class="alert alert-warning d-flex flex-column gap-2" role="status">
              @if (! empty($recovery['passkey']))
                <span><i class="bi bi-fingerprint"></i> لديك مفتاح مرور: اضغط «الدخول بمفتاح المرور» بالأسفل لاستعادة جهازك.</span>
              @endif
              @if (! empty($recovery['support_url']))
                <a href="{{ $recovery['support_url'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-success align-self-start">
                  <i class="bi bi-whatsapp"></i> تواصل مع الدعم الفني لإعادة ضبط أجهزتك
                </a>
              @endif
            </div>
          @endif

          <!-- Login Form -->
          <form id="studentLoginForm" method="POST" action="{{ route('student.login.submit') }}">
            @csrf
            <div class="d-flex flex-column gap-4">

              <!-- Username / Student ID -->
              <div class="input-group-luxe">
                <label for="studentId" data-en="Email or Student ID" data-ar="البريد الإلكتروني أو رقم الطالب">Email or Student ID</label>
                <div class="position-relative">
                  <i class="bi bi-person-fill input-icon"></i>
                  <input type="email" id="studentId" name="email" value="{{ old('email') }}" class="lux-input" placeholder="student@fullmark.jo" autocomplete="username webauthn" autofocus required>
                </div>
              </div>

              <!-- Password -->
              <div class="input-group-luxe">
                <label for="studentPassword" data-en="Password" data-ar="كلمة المرور">Password</label>
                <div class="position-relative pw-input-wrap">
                  <i class="bi bi-lock-fill input-icon"></i>
                  <input type="password" id="studentPassword" name="password" class="lux-input" placeholder="••••••••" autocomplete="current-password" required>
                  <button type="button" class="pw-toggle-btn" id="pwToggleStudent" aria-label="Toggle password visibility">
                    <i class="bi bi-eye" id="pwToggleIconStudent"></i>
                  </button>
                </div>
              </div>

              <!-- Remember & Forgot -->
              <div class="form-meta">
                <label>
                  <input type="checkbox" id="rememberMe" name="remember">
                  <span data-en="Remember me" data-ar="تذكرني">Remember me</span>
                </label>
                <a href="{{ route('student.password.request') }}" data-en="Forgot password?" data-ar="نسيت كلمة المرور؟">Forgot password?</a>
              </div>

              <!-- Submit -->
              <button type="submit" id="studentLoginBtn" class="btn btn-luxury w-100 py-3 rounded-lg d-flex align-items-center justify-content-center gap-2" style="font-size:1rem; font-weight:700; margin-top:0.5rem;">
                <i class="bi bi-box-arrow-in-right"></i>
                <span data-en="Access My Platform" data-ar="دخول المنصة">Access My Platform</span>
              </button>

              <button type="button" id="studentPasskeyLoginBtn" class="btn btn-outline-light w-100 py-3 rounded-lg d-none align-items-center justify-content-center gap-2" style="font-size:0.95rem; font-weight:600; border-color: rgba(197,168,128,0.45); color: var(--text-primary);">
                <i class="bi bi-fingerprint"></i>
                <span data-en="Sign in with passkey" data-ar="الدخول بمفتاح المرور">الدخول بمفتاح المرور</span>
              </button>
              <p id="studentPasskeyLoginError" class="text-danger text-center d-none mb-0" style="font-size:0.85rem;"></p>

              <!-- Divider -->
              <div class="or-divider">
                <span data-en="or" data-ar="أو">or</span>
              </div>

              <!-- Quick access chips -->
              <div>
                <p class="text-center mb-2" style="font-size:0.8rem; color:var(--text-muted);" data-en="Quick Access" data-ar="دخول سريع">Quick Access</p>
                <div class="quick-access">
                  <span class="quick-chip"><i class="bi bi-mortarboard-fill"></i> <span data-en="Tawjihi" data-ar="التوجيهي">Tawjihi</span></span>
                  <span class="quick-chip"><i class="bi bi-person-hearts"></i> <span data-en="Children" data-ar="الأطفال">Children</span></span>
                  <span class="quick-chip"><i class="bi bi-chat-dots-fill"></i> <span data-en="Speech" data-ar="النطق">Speech</span></span>
                  <span class="quick-chip"><i class="bi bi-stars"></i> <span data-en="Rehab" data-ar="التأهيلي">Rehab</span></span>
                </div>
              </div>

              <!-- Teacher portal link -->
              <div class="signup-link" style="padding-top:0.5rem; border-top: 1px solid rgba(197,168,128,0.1); margin-top:0.25rem;">
                <i class="bi bi-shield-lock-fill" style="color:var(--text-muted); font-size:0.8rem;"></i>
                <a href="{{ route('teacher.login') }}" style="font-size:0.82rem; font-weight:500;" data-en="Teacher / Staff Portal →" data-ar="← بوابة المعلمين والموظفين">Teacher / Staff Portal →</a>
              </div>
            </div>
          </form>
@endsection

@push('scripts')
<script>
  window.studentPasskeyRoutes = {
    loginOptions: @json(route('passkey.login-options')),
    login: @json(route('passkey.login'))
  };
</script>
<script src="{{ asset_ver('assets/js/student-passkeys.js') }}"></script>
<script>
  document.getElementById('pwToggleStudent').addEventListener('click', function() {
    const inp = document.getElementById('studentPassword');
    const icon = document.getElementById('pwToggleIconStudent');
    if (inp.type === 'password') { inp.type = 'text'; icon.className = 'bi bi-eye-slash'; }
    else { inp.type = 'password'; icon.className = 'bi bi-eye'; }
  });

  (function () {
    var btn = document.getElementById('studentPasskeyLoginBtn');
    var err = document.getElementById('studentPasskeyLoginError');
    if (!btn || !err) return;
    var secure = !!window.isSecureContext;
    var api = !!(window.PublicKeyCredential && navigator.credentials);
    if (!secure || !api) {
      err.textContent = !secure
        ? 'القياسات الحيوية تحتاج رابطاً آمناً (https). على الجهاز المحلي فعّل SSL من Laragon وافتح https:// وليس http://.'
        : 'هذا المتصفح لا يدعم القياسات الحيوية.';
      err.classList.remove('d-none');
      return;
    }
    if (!window.StudentPasskeys || !StudentPasskeys.supported()) return;
    btn.classList.remove('d-none');
    btn.classList.add('d-flex');
    btn.addEventListener('click', function () {
      err.classList.add('d-none');
      btn.disabled = true;
      var remember = document.getElementById('rememberMe');
      StudentPasskeys.login(remember && remember.checked)
        .then(function (data) {
          window.location.href = data.redirect || @json(route('student.dashboard'));
        })
        .catch(function (e) {
          err.textContent = e.message || 'تعذّر الدخول بمفتاح المرور.';
          err.classList.remove('d-none');
          btn.disabled = false;
        });
    });
  })();
</script>
@endpush
