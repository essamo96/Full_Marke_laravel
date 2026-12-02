@extends('layouts.student-auth')

@section('title', 'تأكيد الجهاز | FULL MARK ACADEMY')

@section('content')
          <p class="card-subtitle text-center mb-2">
            <span data-en="New device or browser. We sent a 6-digit code to" data-ar="جهاز أو متصفح جديد. أرسلنا رمزاً من ستة أرقام إلى">جهاز أو متصفح جديد. أرسلنا رمزاً من ستة أرقام إلى</span>
            <strong>{{ $email }}</strong>
          </p>
          <p class="text-center mb-2" style="font-size:0.85rem; opacity:.75;">
            بعد إدخال الرمز يُعتمد هذا الجهاز ويُحذف الأقدم إذا اكتملت سماحية الأجهزة.
          </p>
          <p class="text-center mb-4" style="font-size:0.8rem; opacity:.7;">
            إن لم يصلك الرمز خلال دقيقة، افحص مجلد الرسائل غير المرغوب فيها (Spam / Junk).
          </p>

          @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
          @endif

          @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
          @endif

          <form method="POST" action="{{ route('student.device-otp.submit') }}" id="verifyOtpForm">
            @csrf
            <div class="d-flex justify-content-center gap-2 mb-5" dir="ltr">
              @for ($i = 0; $i < 6; $i++)
                <input type="text" inputmode="numeric" maxlength="1" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" pattern="[0-9]*" class="lux-input text-center otp-cell" style="width:48px; height:56px; font-size:1.4rem;" aria-label="رقم {{ $i + 1 }}">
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
@endsection

@push('scripts')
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
