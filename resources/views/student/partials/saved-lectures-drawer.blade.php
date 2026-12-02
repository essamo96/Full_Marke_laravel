<button type="button" class="fma-saved-fab" id="fmaSavedFab" data-open-saved-lectures data-count="0" title="محاضراتي المحفوظة" aria-label="محاضراتي المحفوظة">
  <i class="bi bi-collection-play-fill"></i>
</button>
<div class="fma-saved-scrim" id="fmaSavedScrim"></div>
<aside class="fma-saved-drawer" id="fmaSavedDrawer" aria-hidden="true" data-resources-url="{{ route('student.resources') }}">
  <div class="fma-saved-head">
    <div>
      <h2>محاضراتي المحفوظة</h2>
      <p>تُشغَّل من المنصة فقط. احذف أي محاضرة متى شئت.</p>
    </div>
    <button type="button" class="fma-saved-close" data-close-saved-lectures aria-label="إغلاق">×</button>
  </div>
  <div class="fma-saved-empty" data-saved-empty>
    <i class="bi bi-bookmark-heart"></i>
    لا توجد محاضرات محفوظة بعد.<br>استخدم «حفظ على حسابي» بجانب الفيديو أو داخل المشغّل.
  </div>
  <div class="fma-saved-list" data-saved-list></div>
</aside>
