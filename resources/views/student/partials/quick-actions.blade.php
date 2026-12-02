{{-- Floating quick actions above the chat button (pay invoices, WhatsApp support)
     and the quick-pay modal. Included once in layouts/student. --}}
@php
  $qpStudent = auth('student')->user();
  $qpCurrency = rescue(fn () => \App\Models\SiteSetting::current()->options['currency'] ?? 'JOD', 'JOD', false);

  $qpInvoices = $qpStudent
      ? \App\Models\Registration::with(['subject.program', 'paymentItems.payment'])
          ->where('student_id', $qpStudent->id)
          ->whereIn('status', ['pending', 'partially_paid'])
          ->latest()
          ->get()
          ->filter(fn ($r) => $r->remaining_amount > 0)
          ->map(function ($r) {
              $pending = (float) $r->paymentItems
                  ->filter(fn ($item) => $item->payment && $item->payment->status === 'pending')
                  ->sum('allocated_amount');
              $fee = (float) $r->fee_snapshot;

              return (object) [
                  'id' => $r->id,
                  'subject' => $r->subject->name ?? '—',
                  'program' => $r->subject->program->name ?? null,
                  'fee' => $fee,
                  'paid' => (float) $r->amount_paid,
                  'remaining' => (float) $r->remaining_amount,
                  'pending' => $pending,
                  'payable' => round(max(0, $r->remaining_amount - $pending), 2),
                  'percent' => $fee > 0 ? (int) round(min(100, ($r->amount_paid / $fee) * 100)) : 0,
                  'action' => route('student.registrations.pay-remaining', $r),
              ];
          })
          // Invoices that can be paid now first; ones fully covered by a payment under review last.
          ->sortBy(fn ($inv) => $inv->payable > 0 ? 0 : 1)
          ->values()
      : collect();

  $qpTotalDue = $qpInvoices->sum('remaining');
  $qpTotalPending = $qpInvoices->sum('pending');
  $qpPayableCount = $qpInvoices->where('payable', '>', 0)->count();
  $qpMethods = rescue(fn () => \App\Models\PaymentMethod::active()->orderBy('sort_order')->get(), collect(), false);

  $qpWhatsapp = preg_replace('/\D+/', '', (string) config('portal.support_whatsapp'));
  $qpWhatsappText = 'مرحباً، أنا ' . ($qpStudent?->name ?? 'طالب') . ' من منصة Full Mark وأحتاج مساعدة من الدعم الفني.';

  $qpFromModal = old('from_quick_pay') && $errors->any();
  $qpSuccess = session('quick_pay_success');
  $fmt = fn ($n) => number_format((float) $n, 2);
@endphp

{{-- ── Floating stack ── --}}
<div class="qa-stack" id="quickActions" aria-label="اختصارات سريعة">
  <button type="button" class="qa-btn qa-btn--pay {{ $qpPayableCount ? 'is-due' : '' }}" style="--d: 1"
          data-bs-toggle="modal" data-bs-target="#quickPayModal" aria-label="تسديد الفواتير">
    <i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>
    <span class="qa-btn__label" data-en="Pay invoices" data-ar="تسديد الفواتير">تسديد الفواتير</span>
    @if($qpPayableCount)
      <span class="qa-btn__badge">{{ $qpPayableCount }}</span>
    @endif
  </button>
  @if($qpWhatsapp)
    <a class="qa-btn qa-btn--wa" style="--d: 0" target="_blank" rel="noopener"
       href="https://wa.me/{{ $qpWhatsapp }}?text={{ rawurlencode($qpWhatsappText) }}" aria-label="الدعم الفني عبر واتساب">
      <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
      <span class="qa-btn__label" data-en="Tech support" data-ar="الدعم الفني">الدعم الفني</span>
    </a>
  @endif
</div>

{{-- ── Quick-pay modal ── --}}
<div class="modal fade an-modal qp-modal" id="quickPayModal" tabindex="-1" aria-labelledby="quickPayTitle" aria-hidden="true"
     data-start="{{ $qpSuccess ? 'success' : ($qpFromModal ? 'pay' : 'list') }}"
     data-selected="{{ old('registration_ref') }}">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <header class="an-hero">
        <span class="an-hero__badge"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i></span>
        <div>
          <h2 class="an-hero__title" id="quickPayTitle" data-en="Pay invoices" data-ar="تسديد الفواتير">تسديد الفواتير</h2>
          <p class="an-hero__sub" data-en="Pay an outstanding balance and track your unpaid invoices" data-ar="سدّد رصيدك المستحق وتابع فواتيرك غير المدفوعة">سدّد رصيدك المستحق وتابع فواتيرك غير المدفوعة</p>
        </div>
        <button type="button" class="an-hero__close" data-bs-dismiss="modal" aria-label="إغلاق"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
      </header>

      {{-- Stepper --}}
      <ol class="qp-steps" aria-hidden="true">
        <li class="qp-steps__item" data-step-dot="list"><span>1</span><em data-en="Invoice" data-ar="الفاتورة">الفاتورة</em></li>
        <li class="qp-steps__item" data-step-dot="pay"><span>2</span><em data-en="Payment" data-ar="الدفع">الدفع</em></li>
        <li class="qp-steps__item" data-step-dot="success"><span><i class="fa-solid fa-check"></i></span><em data-en="Sent" data-ar="تم الإرسال">تم الإرسال</em></li>
      </ol>

      <div class="an-body qp-body">
        {{-- STEP 1 — unpaid invoices --}}
        <section class="qp-step" data-step="list">
          @if($qpInvoices->isEmpty())
            <div class="an-empty">
              <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
              <strong data-en="You're all paid up" data-ar="لا توجد فواتير مستحقة">لا توجد فواتير مستحقة</strong>
              <span data-en="Every registration is fully paid." data-ar="جميع تسجيلاتك مسددة بالكامل.">جميع تسجيلاتك مسددة بالكامل.</span>
            </div>
          @else
            <div class="qp-summary">
              <div class="qp-summary__item qp-summary__item--due">
                <span data-en="Outstanding" data-ar="الرصيد المستحق">الرصيد المستحق</span>
                <strong>{{ $fmt($qpTotalDue) }} <small>{{ $qpCurrency }}</small></strong>
              </div>
              <div class="qp-summary__item qp-summary__item--pending">
                <span data-en="Under review" data-ar="قيد المراجعة">قيد المراجعة</span>
                <strong>{{ $fmt($qpTotalPending) }} <small>{{ $qpCurrency }}</small></strong>
              </div>
              <div class="qp-summary__item">
                <span data-en="Unpaid invoices" data-ar="فواتير غير مدفوعة">فواتير غير مدفوعة</span>
                <strong>{{ $qpInvoices->count() }}</strong>
              </div>
            </div>

            <div class="qp-invoices" role="radiogroup" aria-label="الفواتير غير المدفوعة">
              @foreach($qpInvoices as $inv)
                <label class="qp-invoice {{ $inv->payable <= 0 ? 'is-locked' : '' }}" style="--i: {{ $loop->index }}">
                  <input type="radio" name="qp_invoice" value="{{ $inv->id }}" @disabled($inv->payable <= 0)
                         data-action="{{ $inv->action }}" data-payable="{{ $inv->payable }}"
                         data-subject="{{ $inv->subject }}" data-remaining="{{ $fmt($inv->remaining) }}">
                  <span class="qp-invoice__radio" aria-hidden="true"></span>
                  <span class="qp-invoice__main">
                    <span class="qp-invoice__title">{{ $inv->subject }}</span>
                    @if($inv->program)<span class="qp-invoice__sub">{{ $inv->program }}</span>@endif
                    <span class="qp-invoice__bar"><span style="width: {{ $inv->percent }}%"></span></span>
                    <span class="qp-invoice__nums">
                      <span><span data-en="Paid" data-ar="المدفوع">المدفوع</span> {{ $fmt($inv->paid) }} / {{ $fmt($inv->fee) }}</span>
                      @if($inv->pending > 0)
                        <span class="qp-tag qp-tag--pending"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> <span data-en="Under review" data-ar="قيد المراجعة">قيد المراجعة</span> {{ $fmt($inv->pending) }}</span>
                      @endif
                    </span>
                  </span>
                  <span class="qp-invoice__due">
                    <small data-en="Remaining" data-ar="المتبقي">المتبقي</small>
                    <strong>{{ $fmt($inv->remaining) }}</strong>
                    <small>{{ $qpCurrency }}</small>
                  </span>
                  @if($inv->payable <= 0)
                    <span class="qp-invoice__lock" data-en="Awaiting approval of your payment" data-ar="بانتظار اعتماد دفعتك"><i class="fa-solid fa-lock" aria-hidden="true"></i> بانتظار اعتماد دفعتك</span>
                  @endif
                </label>
              @endforeach
            </div>
          @endif
        </section>

        {{-- STEP 2 — payment form --}}
        <section class="qp-step" data-step="pay" hidden>
          <form method="POST" action="#" enctype="multipart/form-data" id="quickPayForm" novalidate>
            @csrf
            <input type="hidden" name="from_quick_pay" value="1">
            <input type="hidden" name="registration_ref" value="{{ old('registration_ref') }}" data-qp-ref>

            @if($qpFromModal)
              <div class="qp-alert" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <div>@foreach($errors->all() as $err)<div>{{ $err }}</div>@endforeach</div>
              </div>
            @endif

            <div class="qp-selected">
              <span class="qp-selected__icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span>
              <span class="qp-selected__text">
                <strong data-qp-subject>—</strong>
                <small><span data-en="Remaining" data-ar="المتبقي">المتبقي</span>: <b data-qp-remaining>0.00</b> {{ $qpCurrency }}</small>
              </span>
              <button type="button" class="qp-link" data-qp-go="list"><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> <span data-en="Change" data-ar="تغيير">تغيير</span></button>
            </div>

            <div class="qp-field">
              <label class="qp-label" for="qpAmount" data-en="Amount to pay" data-ar="المبلغ المراد دفعه">المبلغ المراد دفعه</label>
              <div class="qp-amount">
                <input type="text" id="qpAmount" name="amount" inputmode="decimal" autocomplete="off" required value="{{ old('amount') }}">
                <span class="qp-amount__cur">{{ $qpCurrency }}</span>
              </div>
              <div class="qp-chips">
                <button type="button" class="qp-chip" data-qp-fill="1" data-en="Full balance" data-ar="كامل المبلغ">كامل المبلغ</button>
                <button type="button" class="qp-chip" data-qp-fill="0.5" data-en="Half" data-ar="النصف">النصف</button>
              </div>
            </div>

            <div class="qp-field">
              <span class="qp-label" data-en="Payment method" data-ar="طريقة الدفع">طريقة الدفع</span>
              @if($qpMethods->isEmpty())
                <div class="qp-alert qp-alert--info">
                  <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                  <div data-en="No payment method is available right now — please contact support." data-ar="لا توجد طرق دفع مفعّلة حالياً، يرجى التواصل مع الدعم الفني.">لا توجد طرق دفع مفعّلة حالياً، يرجى التواصل مع الدعم الفني.</div>
                </div>
              @else
                <div class="qp-methods">
                  @foreach($qpMethods as $method)
                    <label class="qp-method">
                      <input type="radio" name="payment_method_id" value="{{ $method->id }}" required @checked((string) old('payment_method_id') === (string) $method->id)>
                      <span class="qp-method__tile">
                        <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                        <span>{{ $method->name }}</span>
                      </span>
                    </label>
                  @endforeach
                </div>
                @foreach($qpMethods as $method)
                  <div class="qp-method-details" data-method-details="{{ $method->id }}" hidden>
                    @if(!empty($method->credentials) && is_array($method->credentials))
                      <ul class="qp-creds">
                        @foreach($method->credentials as $cred)
                          <li>
                            <span class="qp-creds__name">{{ $cred['name'] ?? '' }}</span>
                            <span class="qp-creds__value" dir="ltr">{{ $cred['value'] ?? '' }}</span>
                            @if(!empty($cred['value']))
                              <button type="button" class="qp-copy" data-copy="{{ $cred['value'] }}" aria-label="نسخ"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
                            @endif
                          </li>
                        @endforeach
                      </ul>
                    @endif
                    @if($method->details)
                      <div class="qp-method-note">{!! $method->details !!}</div>
                    @endif
                  </div>
                @endforeach
              @endif
            </div>

            <div class="qp-field">
              <span class="qp-label" data-en="Payment receipt" data-ar="إيصال الدفع">إيصال الدفع</span>
              <label class="qp-drop" data-qp-drop>
                <input type="file" name="receipt" accept="image/*,.pdf" required data-qp-file>
                <span class="qp-drop__empty">
                  <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                  <strong data-en="Upload the receipt" data-ar="ارفع صورة الإيصال">ارفع صورة الإيصال</strong>
                  <small data-en="PNG, JPG or PDF — up to 5 MB" data-ar="PNG أو JPG أو PDF — حتى 5 ميجابايت">PNG أو JPG أو PDF — حتى 5 ميجابايت</small>
                </span>
                <span class="qp-drop__file" hidden>
                  <img alt="" data-qp-thumb hidden>
                  <i class="fa-solid fa-file-pdf" data-qp-pdf hidden aria-hidden="true"></i>
                  <span class="qp-drop__name" data-qp-name></span>
                  <span class="qp-link" data-en="Replace" data-ar="استبدال">استبدال</span>
                </span>
              </label>
            </div>

            <div class="qp-field">
              <label class="qp-label" for="qpNotes"><span data-en="Notes" data-ar="ملاحظات">ملاحظات</span> <small data-en="(optional)" data-ar="(اختياري)">(اختياري)</small></label>
              <textarea id="qpNotes" name="notes" rows="2" maxlength="1000" class="qp-textarea">{{ old('notes') }}</textarea>
            </div>
          </form>
        </section>

        {{-- STEP 3 — confirmation --}}
        <section class="qp-step qp-done" data-step="success" hidden>
          <div class="qp-done__check" aria-hidden="true">
            <svg viewBox="0 0 52 52"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-16"/></svg>
          </div>
          <h3 data-en="Payment received" data-ar="تم استلام دفعتك بنجاح">تم استلام دفعتك بنجاح</h3>
          <p data-en="Your receipt is now under review. The invoice is updated as soon as the administration approves it." data-ar="الإيصال الآن قيد المراجعة، وسيتم تحديث الفاتورة فور اعتماد الإدارة للدفعة.">الإيصال الآن قيد المراجعة، وسيتم تحديث الفاتورة فور اعتماد الإدارة للدفعة.</p>
          @if(is_string($qpSuccess))<span class="qp-tag qp-tag--pending"><i class="fa-solid fa-book-open" aria-hidden="true"></i> {{ $qpSuccess }}</span>@endif
        </section>
      </div>

      <footer class="an-foot qp-foot">
        <a class="qp-link" href="{{ route('student.registrations') }}" data-qp-show="list">
          <i class="fa-solid fa-list-ul" aria-hidden="true"></i> <span data-en="All invoices" data-ar="كل الفواتير">كل الفواتير</span>
        </a>
        <button type="button" class="an-later" data-qp-go="list" data-qp-show="pay" hidden>
          <span data-en="Back" data-ar="رجوع">رجوع</span>
        </button>
        <span class="qp-foot__spacer"></span>
        <button type="button" class="btn btn-luxury" data-qp-next data-qp-show="list" disabled @if($qpInvoices->isEmpty()) hidden @endif>
          <span data-en="Continue to payment" data-ar="متابعة للدفع">متابعة للدفع</span>
          <i class="fa-solid fa-arrow-left qp-dir" aria-hidden="true"></i>
        </button>
        <button type="submit" form="quickPayForm" class="btn btn-luxury" data-qp-submit data-qp-show="pay" hidden @if($qpMethods->isEmpty()) disabled @endif>
          <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
          <span data-en="Send payment" data-ar="إرسال الدفعة">إرسال الدفعة</span>
        </button>
        <button type="button" class="btn btn-luxury" data-bs-dismiss="modal" data-qp-show="success" hidden>
          <span data-en="Done" data-ar="تم">تم</span>
        </button>
      </footer>
    </div>
  </div>
</div>
<script src="{{ asset_ver('assets/js/student-quick-pay.js') }}" defer></script>
