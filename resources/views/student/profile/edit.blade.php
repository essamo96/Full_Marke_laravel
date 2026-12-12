@extends('layouts.student')

@section('title', 'My Profile | FULL MARK ACADEMY')
@section('page_title_en', 'My Profile')
@section('page_title_ar', 'الملف الشخصي')

@section('content')
  <h1 class="h3 fw-bold mb-4" style="color: var(--text-primary);" data-en="My Profile" data-ar="الملف الشخصي">My Profile</h1>

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif
  @if (!empty($pending))
    <div class="alert alert-warning">
      <div class="fw-bold mb-1">{{ __('app.profile_change_pending_notice') }}</div>
      <ul class="mb-0 ps-3">
        @foreach(($pending->changed_fields ?? []) as $field)
          <li>
            {{ \App\Models\StudentProfileChange::fieldLabel($field) }}:
            {{ $field === 'image' ? basename((string) ($pending->new_values[$field] ?? '')) : ($pending->new_values[$field] ?? '—') }}
          </li>
        @endforeach
      </ul>
    </div>
  @endif

  <div class="glass-panel rounded-4 p-4 mb-4">
    <form method="POST" action="{{ route('student.profile.update') }}" enctype="multipart/form-data" id="studentProfileForm">
      @csrf
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label" data-en="Full Name (English)" data-ar="الاسم الكامل (إنجليزي)">Full Name (English)</label>
          <input type="text" name="full_name_en" id="profileNameEn" value="{{ old('full_name_en', $student->full_name_en) }}" class="form-control @error('full_name_en') is-invalid @enderror" required autocomplete="name">
          <div class="invalid-feedback" id="profileNameEnError">{{ $errors->first('full_name_en') }}</div>
          <small class="text-muted" data-en="At least three parts: first, father, family." data-ar="ثلاثة مقاطع على الأقل: الاسم واسم الأب والعائلة.">ثلاثة مقاطع على الأقل: الاسم واسم الأب والعائلة.</small>
        </div>
        <div class="col-md-6">
          <label class="form-label" data-en="Full Name (Arabic)" data-ar="الاسم الكامل (عربي)">Full Name (Arabic)</label>
          <input type="text" name="full_name_ar" id="profileNameAr" value="{{ old('full_name_ar', $student->full_name_ar) }}" class="form-control @error('full_name_ar') is-invalid @enderror" required autocomplete="name">
          <div class="invalid-feedback" id="profileNameArError">{{ $errors->first('full_name_ar') }}</div>
          <small class="text-muted" data-en="At least three parts: first, father, family." data-ar="ثلاثة مقاطع على الأقل: الاسم واسم الأب والعائلة.">ثلاثة مقاطع على الأقل: الاسم واسم الأب والعائلة.</small>
        </div>
        <div class="col-md-6">
          <label class="form-label" data-en="Email" data-ar="البريد الإلكتروني">Email</label>
          <input type="email" name="email" id="profileEmail" value="{{ old('email', $student->email) }}" class="form-control @error('email') is-invalid @enderror" required autocomplete="email">
          <div class="invalid-feedback" id="profileEmailError">{{ $errors->first('email') }}</div>
        </div>
        <div class="col-md-6">
          <label class="form-label" data-en="Phone" data-ar="الهاتف">Phone</label>
          <input type="text" name="phone" id="profilePhone" value="{{ old('phone', $student->phone) }}" class="form-control @error('phone') is-invalid @enderror" required inputmode="tel" autocomplete="tel">
          <div class="invalid-feedback" id="profilePhoneError">{{ $errors->first('phone') }}</div>
        </div>
        <div class="col-md-6">
          <label class="form-label" data-en="Photo" data-ar="الصورة">Photo</label>
          <input type="file" name="image" class="form-control" accept="image/*">
        </div>
        <div class="col-12">
          <label class="form-label" data-en="Address" data-ar="العنوان">Address</label>
          <textarea name="address" class="form-control" rows="2">{{ old('address', $student->address) }}</textarea>
        </div>
      </div>
      <button type="submit" class="btn btn-luxury mt-4" id="profileSaveBtn" data-en="Save Changes" data-ar="حفظ التغييرات">Save Changes</button>
    </form>
  </div>

  <div class="glass-panel rounded-4 p-4">
    <h5 class="fw-bold mb-3" style="color: var(--text-primary);" data-en="Change Password" data-ar="تغيير كلمة المرور">Change Password</h5>
    <form method="POST" action="{{ route('student.profile.password') }}">
      @csrf
      <div class="row g-3">
        <div class="col-md-4">
          <input type="password" name="current_password" class="form-control" placeholder="{{ __('app.password') }}" required>
        </div>
        <div class="col-md-4">
          <input type="password" name="password" class="form-control" placeholder="New Password" required>
        </div>
        <div class="col-md-4">
          <input type="password" name="password_confirmation" class="form-control" placeholder="Confirm Password" required>
        </div>
      </div>
      <button type="submit" class="btn btn-luxury mt-3" data-en="Update Password" data-ar="تحديث كلمة المرور">Update Password</button>
    </form>
  </div>

  <div class="glass-panel rounded-4 p-4 mt-4">
    <h5 class="fw-bold mb-2" style="color: var(--text-primary);" data-en="Passkeys" data-ar="مفاتيح المرور">مفاتيح المرور</h5>
    <p class="text-muted mb-3" style="font-size:0.9rem;" data-en="Register this device’s fingerprint or screen lock to sign in without a password. Requires HTTPS on the live site." data-ar="سجّل بصمة هذا الجهاز أو قفل الشاشة للدخول بدون كلمة مرور. على الموقع الفعلي يلزم HTTPS.">سجّل بصمة هذا الجهاز أو قفل الشاشة للدخول بدون كلمة مرور. على الموقع الفعلي يلزم HTTPS.</p>
    <div id="passkeyStatus" class="alert d-none" style="font-size:0.9rem;"></div>
    @forelse ($student->passkeys as $passkey)
      <div class="d-flex justify-content-between align-items-center border-bottom py-2">
        <div>
          <strong>{{ $passkey->name }}</strong>
          @if ($passkey->authenticator)
            <span class="text-muted small"> — {{ $passkey->authenticator }}</span>
          @endif
        </div>
        <form method="POST" action="{{ route('passkey.destroy', $passkey) }}" onsubmit="return confirm('حذف هذا المفتاح؟');">
          @csrf
          @method('DELETE')
          <button type="submit" class="btn btn-sm btn-outline-danger">حذف</button>
        </form>
      </div>
    @empty
      <p class="text-muted mb-3" data-en="No passkeys yet." data-ar="لا توجد مفاتيح بعد.">لا توجد مفاتيح بعد.</p>
    @endforelse
    <button type="button" id="addPasskeyBtn" class="btn btn-luxury mt-3 d-none" data-en="Add passkey for this device" data-ar="إضافة مفتاح لهذا الجهاز">إضافة مفتاح لهذا الجهاز</button>
  </div>
@endsection

@push('scripts')
<script>
  (function () {
    var form = document.getElementById('studentProfileForm');
    var phoneInput = document.getElementById('profilePhone');
    var emailInput = document.getElementById('profileEmail');
    var nameArInput = document.getElementById('profileNameAr');
    var nameEnInput = document.getElementById('profileNameEn');
    var phoneError = document.getElementById('profilePhoneError');
    var emailError = document.getElementById('profileEmailError');
    var nameArError = document.getElementById('profileNameArError');
    var nameEnError = document.getElementById('profileNameEnError');
    var saveBtn = document.getElementById('profileSaveBtn');
    if (!form || !phoneInput || !emailInput) return;

    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var checkUrl = @json(route('student.profile.check-unique'));
    var ar = document.documentElement.lang === 'ar';
    var lastKey = '';
    var available = { phone: true, email: true };

    function stripPhone() {
      phoneInput.value = (phoneInput.value || '').replace(/\s+/g, '');
    }

    function isTripartiteName(value) {
      var parts = String(value || '').trim().replace(/\s+/g, ' ').split(' ');
      if (parts.length < 3) return false;
      return parts.every(function (part) { return /[\p{L}]/u.test(part); });
    }

    var nameMessage = @json(__('app.tripartite_full_name'));

    function namesAreTripartite() {
      var arOk = !nameArInput || isTripartiteName(nameArInput.value);
      var enOk = !nameEnInput || isTripartiteName(nameEnInput.value);
      if (nameArInput) setFieldState(nameArInput, nameArError, arOk, nameMessage);
      if (nameEnInput) setFieldState(nameEnInput, nameEnError, enOk, nameMessage);
      return arOk && enOk;
    }

    function setFieldState(input, errorEl, ok, message) {
      input.classList.toggle('is-invalid', !ok);
      input.classList.toggle('is-valid', ok && input.value.trim() !== '');
      if (errorEl) errorEl.textContent = ok ? '' : (message || '');
    }

    function checkUnique() {
      stripPhone();
      var payload = new URLSearchParams();
      payload.set('phone', phoneInput.value.trim());
      payload.set('email', emailInput.value.trim());
      var key = payload.toString();
      if (key === lastKey) {
        return Promise.resolve(available);
      }

      return fetch(checkUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrf,
          'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: payload.toString()
      })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          if (!data) return available;
          lastKey = key;
          available.phone = !!(data.phone && data.phone.available);
          available.email = !!(data.email && data.email.available);
          setFieldState(phoneInput, phoneError, available.phone, data.phone && data.phone.message);
          setFieldState(emailInput, emailError, available.email, data.email && data.email.message);
          return available;
        })
        .catch(function () { return available; });
    }

    var debounce;
    function scheduleCheck() {
      clearTimeout(debounce);
      debounce = setTimeout(checkUnique, 400);
    }

    phoneInput.addEventListener('input', function () {
      stripPhone();
      scheduleCheck();
    });
    emailInput.addEventListener('input', scheduleCheck);
    phoneInput.addEventListener('blur', checkUnique);
    emailInput.addEventListener('blur', checkUnique);

    if (nameArInput) nameArInput.addEventListener('input', namesAreTripartite);
    if (nameEnInput) nameEnInput.addEventListener('input', namesAreTripartite);

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      stripPhone();
      if (!namesAreTripartite()) {
        if (window.Swal) {
          Swal.fire({ icon: 'error', title: ar ? 'لا يمكن الحفظ' : 'Cannot save', text: nameMessage });
        }
        return;
      }
      if (saveBtn) saveBtn.disabled = true;
      checkUnique().then(function (state) {
        if (!state.phone || !state.email) {
          if (saveBtn) saveBtn.disabled = false;
          var msg = !state.phone
            ? (phoneError.textContent || (ar ? 'رقم الجوال مستخدم لحساب آخر.' : 'This phone number is already used.'))
            : (emailError.textContent || (ar ? 'البريد الإلكتروني مستخدم لحساب آخر.' : 'This email is already used.'));
          if (window.Swal) {
            Swal.fire({ icon: 'error', title: ar ? 'لا يمكن الحفظ' : 'Cannot save', text: msg });
          }
          return;
        }
        HTMLFormElement.prototype.submit.call(form);
      }).catch(function () {
        if (saveBtn) saveBtn.disabled = false;
      });
    });
  })();
</script>
<script>
  window.studentPasskeyRoutes = {
    registerOptions: @json(route('passkey.registration-options')),
    register: @json(route('passkey.store'))
  };
</script>
<script src="{{ asset_ver('assets/js/student-passkeys.js') }}"></script>
<script>
  (function () {
    var btn = document.getElementById('addPasskeyBtn');
    var status = document.getElementById('passkeyStatus');
    if (!btn || !status) return;
    var secure = !!window.isSecureContext;
    var api = !!(window.PublicKeyCredential && navigator.credentials);
    if (!secure || !api) {
      status.textContent = !secure
        ? 'القياسات الحيوية تحتاج رابطاً آمناً (https). على الجهاز المحلي فعّل SSL من Laragon وافتح https:// وليس http://.'
        : 'هذا المتصفح لا يدعم القياسات الحيوية.';
      status.className = 'alert alert-warning';
      return;
    }
    if (!window.StudentPasskeys || !StudentPasskeys.supported()) return;
    btn.classList.remove('d-none');
    btn.addEventListener('click', function () {
      var name = window.prompt('اسم هذا الجهاز (مثلاً: هاتفي)', 'هذا الجهاز');
      if (!name) return;
      status.classList.add('d-none');
      btn.disabled = true;
      StudentPasskeys.register(name)
        .then(function () { window.location.reload(); })
        .catch(function (e) {
          status.textContent = e.message || 'تعذّر إنشاء المفتاح.';
          status.className = 'alert alert-danger';
          btn.disabled = false;
        });
    });
  })();
</script>
@endpush
