{{-- Circulars & usage-policy modal for the portals (opened from the header pill).
     Expects: $audience ('students' | 'teachers'). Rendered at body level so the
     fixed header's stacking context cannot trap it under the backdrop. --}}
@php
  $noticeItems = \App\Models\Announcement::forPortal($audience);
  $noticeList = $noticeItems->where('category', '!=', 'policy')->values();
  $policyList = $noticeItems->where('category', 'policy')->values();
  $lastUpdate = $noticeItems->max('updated_at');
@endphp
@if($noticeItems->isNotEmpty())
<div class="modal fade an-modal" id="portalNoticesModal" tabindex="-1" aria-labelledby="portalNoticesTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <header class="an-hero">
        <span class="an-hero__badge"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i></span>
        <div>
          <h2 class="an-hero__title" id="portalNoticesTitle" data-en="Circulars & policies" data-ar="التعميمات والسياسات">التعميمات والسياسات</h2>
          <p class="an-hero__sub" data-en="Latest alerts and the platform's terms of use" data-ar="آخر التنبيهات وقوانين استخدام المنصة">آخر التنبيهات وقوانين استخدام المنصة</p>
        </div>
        <button type="button" class="an-hero__close" data-bs-dismiss="modal" aria-label="إغلاق"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
      </header>

      <nav class="nav an-tabs" role="tablist">
        <button class="nav-link {{ $noticeList->isNotEmpty() ? 'active' : '' }}" id="anTabNotices" data-bs-toggle="tab" data-bs-target="#anPaneNotices" type="button" role="tab" aria-controls="anPaneNotices" aria-selected="{{ $noticeList->isNotEmpty() ? 'true' : 'false' }}">
          <i class="fa-solid fa-bell" aria-hidden="true"></i>
          <span data-en="Alerts" data-ar="التنبيهات">التنبيهات</span>
          <span class="an-tabs__count">{{ $noticeList->count() }}</span>
        </button>
        <button class="nav-link {{ $noticeList->isEmpty() ? 'active' : '' }}" id="anTabPolicies" data-bs-toggle="tab" data-bs-target="#anPanePolicies" type="button" role="tab" aria-controls="anPanePolicies" aria-selected="{{ $noticeList->isEmpty() ? 'true' : 'false' }}">
          <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
          <span data-en="Terms of use" data-ar="سياسة الاستخدام">سياسة الاستخدام</span>
          <span class="an-tabs__count">{{ $policyList->count() }}</span>
        </button>
      </nav>

      <div class="an-body tab-content">
        <div class="tab-pane fade {{ $noticeList->isNotEmpty() ? 'show active' : '' }}" id="anPaneNotices" role="tabpanel" aria-labelledby="anTabNotices">
          @if($noticeList->isEmpty())
            <div class="an-empty">
              <i class="fa-solid fa-bell-slash" aria-hidden="true"></i>
              <strong data-en="No alerts right now" data-ar="لا توجد تنبيهات حالياً">لا توجد تنبيهات حالياً</strong>
              <span data-en="New circulars will appear here" data-ar="ستظهر التعميمات الجديدة هنا">ستظهر التعميمات الجديدة هنا</span>
            </div>
          @else
            <div class="an-list">
              @foreach($noticeList as $item)
                @include('layouts.partials.portal-notice-card', ['item' => $item, 'i' => $loop->index, 'policy' => false])
              @endforeach
            </div>
          @endif
        </div>
        <div class="tab-pane fade {{ $noticeList->isEmpty() ? 'show active' : '' }}" id="anPanePolicies" role="tabpanel" aria-labelledby="anTabPolicies">
          @if($policyList->isEmpty())
            <div class="an-empty">
              <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
              <strong data-en="No policies published" data-ar="لا توجد سياسات منشورة">لا توجد سياسات منشورة</strong>
            </div>
          @else
            <ol class="an-list">
              @foreach($policyList as $item)
                @include('layouts.partials.portal-notice-card', ['item' => $item, 'i' => $loop->index, 'policy' => true])
              @endforeach
            </ol>
          @endif
        </div>
      </div>

      <footer class="an-foot">
        <span>
          <i class="fa-regular fa-clock" aria-hidden="true"></i>
          <span data-en="Last updated" data-ar="آخر تحديث">آخر تحديث</span>:
          {{ $lastUpdate?->format('Y-m-d') }}
        </span>
        <button type="button" class="btn btn-luxury" data-bs-dismiss="modal">
          <i class="fa-solid fa-check" aria-hidden="true"></i>
          <span data-en="Got it" data-ar="فهمت">فهمت</span>
        </button>
      </footer>
    </div>
  </div>
</div>
<script src="{{ asset_ver('assets/js/portal-notices.js') }}" defer></script>
@endif
