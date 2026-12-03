@extends('layouts.student-auth')

@section('title', 'تأكيد الجهاز | FULL MARK ACADEMY')

@section('content')
          <p class="card-subtitle text-center mb-2">
            <span data-en="New device or browser. We sent a 6-digit code to" data-ar="جهاز أو متصفح جديد. أرسلنا رمزاً من ستة أرقام إلى">جهاز أو متصفح جديد. أرسلنا رمزاً من ستة أرقام إلى</span>
            <strong>{{ $email }}</strong>
          </p>
          @if (session('status'))
            <div class="alert alert-info" role="status">{{ session('status') }}</div>
          @endif
          <p class="text-center mb-2" style="font-size:0.85rem; opacity:.75;">
            @if ($wouldReplace ?? false)
              بعد إدخال الرمز يُعتمد هذا المتصفح بدلاً من جهازك السابق
              (يتبقى لك {{ $replacementsLeft ?? 0 }} استبدال خلال {{ $replacementDays ?? 30 }} يوماً).
            @else
              بعد إدخال الرمز يُضاف هذا المتصفح إلى أجهزتك المعتمدة.
            @endif
          </p>
          <p class="text-center mb-4" style="font-size:0.8rem; opacity:.7;">
            إن لم يصلك الرمز خلال دقيقة، افحص مجلد الرسائل غير المرغوب فيها (Spam / Junk).
          </p>

          @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
          @endif

          @if ($offerPasskey ?? false)
            {{-- A passkey lives in the phone / computer, not in the cookies: it can take the old device back. --}}
            <div class="text-center mb-4 d-none" id="passkeyRestoreBox">
              <button type="button" id="passkeyRestoreBtn" class="btn btn-outline-light w-100 py-2 d-flex align-items-center justify-content-center gap-2"
                      style="font-weight:600; border-color: rgba(197,168,128,0.45); color: var(--text-primary);">
                <i class="bi bi-fingerprint"></i>
                <span>استعادة جهازي بمفتاح المرور</span>
              </button>
              <p class="mb-0 mt-2" style="font-size:0.78rem; opacity:.7;">إن كان مفتاح المرور محفوظاً على هذا الجهاز فلن يُحتسب استبدالاً.</p>
              <p id="passkeyRestoreError" class="text-danger d-none mb-0 mt-2" style="font-size:0.85rem;"></p>
            </div>
          @endif

          @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
          @endif

          <form method="POST" action="{{ route('student.device-otp.submit') }}" id="verifyOtpForm">
            @csrf
            <div class="otp-cells" dir="ltr">
              @for ($i = 0; $i < 6; $i++)
                <input type="text" inputmode="numeric" maxlength="1" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" pattern="[0-9]*" class="otp-cell" aria-label="رقم {{ $i + 1 }}">
              @endfor
            </div>
            <input type="hidden" name="code" id="otpCodeInput">

            <button type="submit" class="btn btn-luxury w-100 py-3" id="verifySubmitBtn" data-en="Confirm this device" data-ar="تأكيد هذا الجهاز">تأكيد هذا الجهاز</button>
          </form>

          <form method="POST" action="{{ route('student.device-otp.resend') }}" class="mt-4 text-center">
            @csrf
            <button type="submit" id="resendBtn" class="btn btn-link" data-en="Resend Code" data-ar="إعادة إرسال الرمز">إعادة إرسال الرمز</button>
            <span id="resendCountdown" class="text-muted"></span>
          </form>

          @if (! empty($supportUrl))
            <p class="text-center mt-3 mb-0" style="font-size:0.8rem; opacity:.75;">
              تواجه مشكلة؟
              <a href="{{ $supportUrl }}" target="_blank" rel="noopener">تواصل مع الدعم الفني عبر واتساب</a>
            </p>
          @endif
@endsection

@push('scripts')
@if ($offerPasskey ?? false)
<script>
  window.studentPasskeyRoutes = {
    loginOptions: @json(route('passkey.login-options')),
    login: @json(route('passkey.login'))
  };
</script>
<script src="{{ asset_ver('assets/js/student-passkeys.js') }}"></script>
<script>
  (function () {
    var box = document.getElementById('passkeyRestoreBox');
    var btn = document.getElementById('passkeyRestoreBtn');
    var err = document.getElementById('passkeyRestoreError');
    if (!box || !window.StudentPasskeys || !StudentPasskeys.supported()) return;
    box.classList.remove('d-none');
    btn.addEventListener('click', function () {
      err.classList.add('d-none');
      btn.disabled = true;
      StudentPasskeys.login(@json((bool) ($remember ?? false)))
        .then(function (data) { window.location.href = data.redirect || @json(route('student.dashboard')); })
        .catch(function (e) {
          err.textContent = e.message || 'تعذّر التحقق بمفتاح المرور.';
          err.classList.remove('d-none');
          btn.disabled = false;
        });
    });
  })();
</script>
@endif
<script src="{{ asset_ver('assets/js/student-otp.js') }}"></script>
<script>
  const cells = document.querySelectorAll('.otp-cell');
  const hidden = document.getElementById('otpCodeInput');
  if (window.StudentOtp) StudentOtp.bind(cells);
  document.getElementById('verifyOtpForm').addEventListener('submit', () => {
    const joined = Array.from(cells).map(c => c.value).join('');
    hidden.value = window.StudentOtp ? StudentOtp.extract(joined) : joined;
  });

  let seconds = 60;
  const resendBtn = document.getElementById('resendBtn');
  const countdownEl = document.getElementById('resendCountdown');
  resendBtn.disabled = true;
  const timer = setInterval(() => {
    seconds--;
    countdownEl.textContent = seconds > 0 ? `(00:${String(seconds).padStart(2, '0')})` : '';
    if (seconds <= 0) {
      clearInterval(timer);
      resendBtn.disabled = false;
    }
  }, 1000);
</script>
@endpush
