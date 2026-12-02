{{-- Usage policies the student agrees to before creating an account.
     Managed in admin → التعميمات والسياسات ("show on registration page").
     Expects: $policies (Collection of Announcement), $autoOpen (bool). --}}
<div class="modal fade an-modal" id="registerPoliciesModal" tabindex="-1" aria-labelledby="registerPoliciesTitle" aria-hidden="true" data-auto-open="{{ $autoOpen ? '1' : '0' }}">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <header class="an-hero">
        <span class="an-hero__badge"><i class="fa-solid fa-file-signature" aria-hidden="true"></i></span>
        <div>
          <h2 class="an-hero__title" id="registerPoliciesTitle" data-en="Before you begin" data-ar="قبل أن تبدأ رحلتك معنا">قبل أن تبدأ رحلتك معنا</h2>
          <p class="an-hero__sub" data-en="Please read the platform's terms of use and accept them to create your account" data-ar="يرجى قراءة سياسة استخدام المنصة والموافقة عليها لإنشاء حسابك">يرجى قراءة سياسة استخدام المنصة والموافقة عليها لإنشاء حسابك</p>
        </div>
        <button type="button" class="an-hero__close" data-bs-dismiss="modal" aria-label="إغلاق"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
      </header>

      <div class="an-body" data-policies-scroll>
        <ol class="an-list">
          @foreach($policies as $item)
            @include('layouts.partials.portal-notice-card', ['item' => $item, 'i' => $loop->index, 'policy' => true])
          @endforeach
        </ol>
      </div>
      <div class="an-progress" aria-hidden="true"><span data-policies-progress></span></div>

      <label class="an-agree mt-3">
        <input type="checkbox" data-policies-check>
        <span data-en="I have read all the terms above and agree to them" data-ar="قرأت جميع البنود أعلاه وأوافق عليها">قرأت جميع البنود أعلاه وأوافق عليها</span>
      </label>

      <footer class="an-foot an-foot--register">
        <button type="button" class="an-later" data-bs-dismiss="modal" data-en="Later" data-ar="لاحقاً">لاحقاً</button>
        <button type="button" class="btn btn-luxury btn-agree" data-policies-accept disabled>
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <span data-en="Agree & continue" data-ar="أوافق وأتابع التسجيل">أوافق وأتابع التسجيل</span>
        </button>
      </footer>
    </div>
  </div>
</div>

<script>
(function () {
  var modalEl = document.getElementById('registerPoliciesModal');
  if (!modalEl) return;
  var KEY = 'fma-register-policies-ok';
  var terms = document.getElementById('terms');
  var check = modalEl.querySelector('[data-policies-check]');
  var accept = modalEl.querySelector('[data-policies-accept]');
  var scroller = modalEl.querySelector('[data-policies-scroll]');
  var bar = modalEl.querySelector('[data-policies-progress]');

  function modal() { return bootstrap.Modal.getOrCreateInstance(modalEl); }

  check.addEventListener('change', function () { accept.disabled = !check.checked; });

  accept.addEventListener('click', function () {
    if (terms) {
      terms.checked = true;
      terms.dispatchEvent(new Event('change', { bubbles: true }));
    }
    try { sessionStorage.setItem(KEY, '1'); } catch (e) {}
    modal().hide();
  });

  // Reading progress along the policy list.
  function progress() {
    var max = scroller.scrollHeight - scroller.clientHeight;
    bar.style.width = (max <= 4 ? 100 : Math.min(100, (scroller.scrollTop / max) * 100)) + '%';
  }
  scroller.addEventListener('scroll', progress, { passive: true });
  modalEl.addEventListener('shown.bs.modal', function () {
    if (terms && terms.checked) { check.checked = true; accept.disabled = false; }
    progress();
  });

  // "Terms & Conditions" link beside the checkbox opens the same modal.
  document.querySelectorAll('[data-open-policies]').forEach(function (link) {
    link.addEventListener('click', function (e) { e.preventDefault(); modal().show(); });
  });

  // Unticking the form checkbox re-asks for agreement.
  if (terms) {
    terms.addEventListener('click', function (e) {
      if (!terms.checked) return;
      var agreed = false;
      try { agreed = sessionStorage.getItem(KEY) === '1'; } catch (err) {}
      if (!agreed) { e.preventDefault(); modal().show(); }
    });
  }

  var agreedBefore = false;
  try { agreedBefore = sessionStorage.getItem(KEY) === '1'; } catch (e) {}
  if (modalEl.dataset.autoOpen === '1' && !agreedBefore) {
    window.addEventListener('load', function () {
      setTimeout(function () {
        if (!document.querySelector('.modal.show')) modal().show();
      }, 450);
    });
  }
})();
</script>
