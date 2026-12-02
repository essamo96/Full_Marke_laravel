/**
 * Student quick-pay modal: pick an unpaid invoice → amount, method, receipt →
 * submit to the registration's existing "pay remaining" endpoint.
 * Any element with [data-quick-pay] (optionally = registration id) opens it.
 */
(function () {
  'use strict';

  var modalEl = document.getElementById('quickPayModal');
  if (!modalEl) return;

  var form = document.getElementById('quickPayForm');
  var amount = document.getElementById('qpAmount');
  var refInput = modalEl.querySelector('[data-qp-ref]');
  var nextBtn = modalEl.querySelector('[data-qp-next]');
  var submitBtn = modalEl.querySelector('[data-qp-submit]');
  var fileInput = modalEl.querySelector('[data-qp-file]');
  var drop = modalEl.querySelector('[data-qp-drop]');
  var current = 'list';
  var payable = 0;

  function isRtl() { return document.documentElement.dir === 'rtl'; }
  function t(ar, en) { return isRtl() ? ar : en; }
  function modal() { return bootstrap.Modal.getOrCreateInstance(modalEl); }
  function radios() { return Array.prototype.slice.call(modalEl.querySelectorAll('input[name="qp_invoice"]')); }

  /* ── Steps ─────────────────────────────────────────────────────────── */
  var ORDER = ['list', 'pay', 'success'];

  function go(step) {
    current = step;
    modalEl.querySelectorAll('[data-step]').forEach(function (el) {
      var on = el.getAttribute('data-step') === step;
      el.hidden = !on;
      if (on) { el.classList.remove('is-entering'); void el.offsetWidth; el.classList.add('is-entering'); }
    });
    modalEl.querySelectorAll('[data-qp-show]').forEach(function (el) {
      el.hidden = el.getAttribute('data-qp-show') !== step;
    });
    if (nextBtn && !radios().length) nextBtn.hidden = true;
    var idx = ORDER.indexOf(step);
    modalEl.querySelectorAll('[data-step-dot]').forEach(function (dot) {
      var i = ORDER.indexOf(dot.getAttribute('data-step-dot'));
      dot.classList.toggle('is-active', i === idx);
      dot.classList.toggle('is-done', i < idx);
    });
    var body = modalEl.querySelector('.qp-body');
    if (body) body.scrollTop = 0;
  }

  function select(radio) {
    if (!radio || radio.disabled) return false;
    radio.checked = true;
    payable = parseFloat(radio.getAttribute('data-payable')) || 0;
    form.setAttribute('action', radio.getAttribute('data-action'));
    refInput.value = radio.value;
    modalEl.querySelector('[data-qp-subject]').textContent = radio.getAttribute('data-subject');
    modalEl.querySelector('[data-qp-remaining]').textContent = radio.getAttribute('data-remaining');
    amount.max = payable.toFixed(2);
    if (!amount.value || parseFloat(amount.value) > payable) amount.value = payable.toFixed(2);
    if (nextBtn) nextBtn.disabled = false;
    return true;
  }

  radios().forEach(function (r) {
    r.addEventListener('change', function () { select(r); });
    // Double-click / Enter on an invoice jumps straight to payment.
    r.closest('.qp-invoice').addEventListener('dblclick', function () { if (select(r)) go('pay'); });
  });

  if (nextBtn) nextBtn.addEventListener('click', function () {
    var picked = radios().filter(function (r) { return r.checked; })[0];
    if (select(picked)) go('pay');
  });

  modalEl.querySelectorAll('[data-qp-go]').forEach(function (btn) {
    btn.addEventListener('click', function () { go(btn.getAttribute('data-qp-go')); });
  });

  /* ── Amount: accept Arabic-Indic digits and the Arabic decimal mark ── */
  function normaliseAmount(value) {
    return String(value)
      .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); })
      .replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
      .replace(/[٫،,]/g, '.')
      .replace(/[^0-9.]/g, '')
      .replace(/(\..*)\./g, '$1');
  }
  amount.addEventListener('input', function () {
    var clean = normaliseAmount(amount.value);
    if (clean !== amount.value) amount.value = clean;
  });

  /* ── Amount shortcuts ──────────────────────────────────────────────── */
  modalEl.querySelectorAll('[data-qp-fill]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var f = parseFloat(chip.getAttribute('data-qp-fill'));
      amount.value = (Math.round(payable * f * 100) / 100).toFixed(2);
      amount.dispatchEvent(new Event('input'));
    });
  });

  /* ── Payment method details ────────────────────────────────────────── */
  function showMethod() {
    var picked = modalEl.querySelector('input[name="payment_method_id"]:checked');
    modalEl.querySelectorAll('[data-method-details]').forEach(function (box) {
      box.hidden = !picked || box.getAttribute('data-method-details') !== picked.value;
    });
  }
  modalEl.querySelectorAll('input[name="payment_method_id"]').forEach(function (r) {
    r.addEventListener('change', showMethod);
  });
  showMethod();

  modalEl.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var value = btn.getAttribute('data-copy');
      var done = function () {
        btn.classList.add('is-copied');
        btn.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>';
        setTimeout(function () {
          btn.classList.remove('is-copied');
          btn.innerHTML = '<i class="fa-regular fa-copy" aria-hidden="true"></i>';
        }, 1600);
      };
      if (navigator.clipboard) navigator.clipboard.writeText(value).then(done, done); else done();
    });
  });

  /* ── Receipt ───────────────────────────────────────────────────────── */
  var thumbUrl = null;
  function showFile() {
    var f = fileInput.files && fileInput.files[0];
    var empty = drop.querySelector('.qp-drop__empty');
    var box = drop.querySelector('.qp-drop__file');
    var img = drop.querySelector('[data-qp-thumb]');
    var pdf = drop.querySelector('[data-qp-pdf]');
    if (thumbUrl) { URL.revokeObjectURL(thumbUrl); thumbUrl = null; }
    if (!f) { empty.hidden = false; box.hidden = true; drop.classList.remove('has-file'); return; }
    empty.hidden = true;
    box.hidden = false;
    drop.classList.add('has-file');
    drop.querySelector('[data-qp-name]').textContent = f.name;
    var isImg = /^image\//.test(f.type);
    img.hidden = !isImg;
    pdf.hidden = isImg;
    if (isImg) { thumbUrl = URL.createObjectURL(f); img.src = thumbUrl; }
  }
  if (fileInput) {
    fileInput.addEventListener('change', showFile);
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-drag'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function () { drop.classList.remove('is-drag'); });
    });
    drop.addEventListener('drop', function (e) {
      e.preventDefault();
      if (e.dataTransfer && e.dataTransfer.files.length) {
        fileInput.files = e.dataTransfer.files;
        showFile();
      }
    });
  }

  /* ── Submit ────────────────────────────────────────────────────────── */
  function flagError(el, message) {
    var field = el.closest('.qp-field') || el;
    var old = field.querySelector('.qp-error');
    if (old) old.remove();
    var msg = document.createElement('div');
    msg.className = 'qp-error';
    msg.textContent = message;
    field.appendChild(msg);
    field.classList.remove('is-shake'); void field.offsetWidth; field.classList.add('is-shake');
  }

  if (form) form.addEventListener('submit', function (e) {
    modalEl.querySelectorAll('.qp-error').forEach(function (n) { n.remove(); });
    var value = parseFloat(amount.value);
    var ok = true;
    if (!(value > 0) || value > payable + 0.001) {
      flagError(amount, t('أدخل مبلغاً بين 0.01 و ' + payable.toFixed(2), 'Enter an amount between 0.01 and ' + payable.toFixed(2)));
      ok = false;
    }
    if (!modalEl.querySelector('input[name="payment_method_id"]:checked')) {
      var anyMethod = modalEl.querySelector('input[name="payment_method_id"]');
      if (anyMethod) flagError(anyMethod, t('اختر طريقة الدفع', 'Choose a payment method'));
      ok = false;
    }
    if (!fileInput || !fileInput.files.length) {
      if (fileInput) flagError(fileInput, t('أرفق صورة الإيصال', 'Attach the receipt'));
      ok = false;
    } else if (fileInput.files[0].size > 5 * 1024 * 1024) {
      flagError(fileInput, t('حجم الملف أكبر من 5 ميجابايت', 'File is larger than 5 MB'));
      ok = false;
    }
    if (!ok) { e.preventDefault(); return; }
    submitBtn.disabled = true;
    submitBtn.classList.add('is-loading');
  });

  /* ── Openers elsewhere on the page ─────────────────────────────────── */
  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-quick-pay]');
    if (!opener) return;
    e.preventDefault();
    var id = opener.getAttribute('data-quick-pay');
    var radio = id && modalEl.querySelector('input[name="qp_invoice"][value="' + id + '"]');
    if (radio && select(radio)) go('pay'); else go('list');
    var panel = opener.closest('.offcanvas.show');
    if (panel && window.bootstrap) bootstrap.Offcanvas.getInstance(panel)?.hide();
    modal().show();
  });

  modalEl.addEventListener('hidden.bs.modal', function () {
    if (current === 'success') go('list');
    submitBtn && submitBtn.classList.remove('is-loading');
  });

  /* ── Initial state (after a redirect back) ─────────────────────────── */
  var start = modalEl.getAttribute('data-start') || 'list';
  if (start === 'pay') {
    var pre = modalEl.querySelector('input[name="qp_invoice"][value="' + modalEl.getAttribute('data-selected') + '"]');
    if (select(pre)) go('pay'); else go('list');
  } else {
    go(start);
  }
  if (start !== 'list') {
    window.addEventListener('load', function () { modal().show(); });
  }

  // Peek the button labels once per session so students learn what they are.
  var stack = document.getElementById('quickActions');
  if (stack) {
    var seen = false;
    try { seen = sessionStorage.getItem('fma-qa-peek') === '1'; } catch (err) {}
    if (!seen) {
      setTimeout(function () { stack.classList.add('is-peek'); }, 1200);
      setTimeout(function () { stack.classList.remove('is-peek'); }, 4200);
      try { sessionStorage.setItem('fma-qa-peek', '1'); } catch (err) {}
    }
  }
})();
