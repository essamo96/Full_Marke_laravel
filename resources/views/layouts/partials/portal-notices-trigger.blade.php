{{-- Header pill beside the page title that opens the circulars modal.
     Expects: $audience ('students' | 'teachers'). --}}
@php $noticeItems = \App\Models\Announcement::forPortal($audience); @endphp
@if($noticeItems->isNotEmpty())
  <button type="button" class="an-trigger" id="portalNoticesTrigger"
          data-bs-toggle="modal" data-bs-target="#portalNoticesModal"
          aria-label="التعميمات والسياسات" title="التعميمات والسياسات">
    <span class="an-trigger__icon"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i></span>
    <span class="an-trigger__label" data-en="Circulars & policies" data-ar="التعميمات والسياسات">التعميمات والسياسات</span>
    <span class="an-trigger__count" data-notices-count>0</span>
  </button>
@endif
