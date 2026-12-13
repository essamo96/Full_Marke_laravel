@extends('layouts.student')

@section('title', 'Learning Resources | FULL MARK ACADEMY')
@section('page_title_en', 'Resources')
@section('page_title_ar', 'الموارد التعليمية')

@section('content')
  <h1 class="h3 fw-bold mb-4" style="color: var(--text-primary);" data-en="Learning Resources" data-ar="الموارد التعليمية">Learning Resources</h1>
  <aside class="fma-saved-rail glass-panel rounded-4 p-3 mb-4">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
      <h6 class="fw-bold mb-0" style="color: var(--text-primary);">التنزيلات</h6>
      <button type="button" class="btn btn-sm btn-glass" data-open-saved-lectures>عرض الكل</button>
    </div>
    <p class="small opacity-75 mb-2 mb-md-3" data-saved-rail-empty>اضغط «حفظ على حسابي» بجانب الفيديو أو داخل المشغّل.</p>
    <div class="fma-saved-rail-list" data-saved-rail-list></div>
  </aside>

@push('styles')
  <link rel="stylesheet" href="{{ asset_ver('assets/css/student-resources.css') }}">
  <link rel="stylesheet" href="{{ asset_ver('assets/css/curriculum-accordion.css') }}">
@endpush

  @if($subjects->isEmpty())
    <div class="glass-panel rounded-4 p-5 text-center">
      <i class="bi bi-collection-play fs-1 mb-3 d-block" style="color: var(--accent-color);"></i>
      <p class="opacity-75 mb-3" data-en="No learning resources have been published for your subjects yet." data-ar="لا توجد موارد تعليمية منشورة لموادك حتى الآن.">No learning resources have been published for your subjects yet.</p>
      <a href="{{ route('student.registrations') }}" class="btn btn-glass px-4 py-2" data-en="View My Subjects" data-ar="عرض موادي">View My Subjects</a>
    </div>
  @else
    @foreach($subjects as $subject)
      @php
        $generalCount = ($subject->general_resources ?? collect())->count();
        $subjectResourceCount = $subject->units->sum(fn($u) => $u->lessons->sum(fn($l) => $l->resources->count()) + $u->directResources->count()) + $generalCount;
      @endphp
      <div class="glass-panel rounded-4 p-4 mb-4">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
          <h5 class="fw-bold mb-0 border-start border-4 ps-3" style="color: var(--text-primary); border-color: var(--accent-color) !important;">{{ $subject->name }}</h5>
          <span class="badge rounded-pill px-3 py-2" style="background: color-mix(in srgb, var(--accent-color) 12%, transparent); color: var(--accent-color);">{{ $subjectResourceCount }} <span data-en="resource(s)" data-ar="مورد">مورد</span></span>
        </div>

        @if($generalCount > 0)
          <div class="mb-4">
            <h6 class="fw-bold mb-3" style="color: var(--text-primary);" data-en="General resources" data-ar="مرفقات عامة">مرفقات عامة</h6>
            <div class="row g-3">
              @foreach($subject->general_resources as $resource)
                @include('student.resources.parts.resource-card', ['resource' => $resource])
              @endforeach
            </div>
          </div>
        @endif

        <div class="accordion curriculum-accordion" id="accordion_subject_{{ $subject->id }}">
          @foreach($subject->units as $unitIndex => $unit)
            @php $unitResourceCount = $unit->lessons->sum(fn($l) => $l->resources->count()) + $unit->directResources->count(); @endphp
            @continue($unitResourceCount === 0)
            
            <div class="unit-card">
              <button type="button" class="unit-toggle" data-bs-toggle="collapse" data-bs-target="#unitPanel{{ $unit->id }}" aria-expanded="{{ $unitIndex === 0 ? 'true' : 'false' }}">
                <span class="unit-num">{{ $unitIndex + 1 }}</span>
                <span class="flex-grow-1">
                  <span class="unit-title d-block">{{ $unit->name_ar ?? $unit->name_en }}</span>
                  <span class="unit-meta d-block">{{ $unit->lessons->count() }} <span data-en="lesson(s)" data-ar="درس">درس</span> · {{ $unitResourceCount }} <span data-en="resource(s)" data-ar="مورد">مورد</span></span>
                </span>
                <i class="bi bi-chevron-down"></i>
              </button>
              
              <div id="unitPanel{{ $unit->id }}" class="collapse {{ $unitIndex === 0 ? 'show' : '' }}">
                @if($unit->directResources->isNotEmpty())
                  <div class="lesson-resources px-3 pt-3">
                    <div class="row g-3">
                      @foreach($unit->directResources as $resource)
                        @include('student.resources.parts.resource-card', ['resource' => $resource])
                      @endforeach
                    </div>
                  </div>
                @endif
                @foreach($unit->lessons as $lesson)
                  @continue($lesson->resources->isEmpty())
                  <div class="lesson-block">
                    <button type="button" class="lesson-toggle collapsed" data-bs-toggle="collapse" data-bs-target="#lessonPanel{{ $lesson->id }}" aria-expanded="false">
                      <i class="bi bi-journal-text" style="color: var(--accent-color);"></i>
                      <span>{{ $lesson->name_ar ?? $lesson->name_en }}</span>
                      <span class="lesson-count">{{ $lesson->resources->count() }}</span>
                      <i class="bi bi-chevron-down"></i>
                    </button>
                    <div id="lessonPanel{{ $lesson->id }}" class="collapse">
                      <div class="lesson-resources">
                        <div class="row g-3">
                          @foreach($lesson->resources as $resource)
                            @include('student.resources.parts.resource-card', ['resource' => $resource])
                          @endforeach
                        </div>
                      </div>
                    </div>
                  </div>
                @endforeach
              </div>
            </div>
          @endforeach
        </div>
      </div>
    @endforeach
  @endif

  <!-- Fullscreen is redirected to #lessonMediaContainer so the watermark stays visible. -->
  <style>
    #lessonMediaContainer:fullscreen,
    #lessonMediaContainer:-webkit-full-screen,
    #lessonMediaContainer .smp-root:fullscreen,
    #lessonMediaContainer .smp-root:-webkit-full-screen {
      width: 100vw;
      height: 100vh;
      aspect-ratio: auto;
      border-radius: 0;
    }
    #lessonMediaModal.video-is-fullscreen .modal-header {
      display: none !important;
    }
  </style>

  <!-- Unified protected media modal (uploaded MP4 + YouTube + Drive) -->
  <div class="modal fade" id="lessonMediaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog viewer-modal size-md modal-dialog-centered">
      <div class="modal-content glass-panel">
        <div class="modal-header border-0">
          <h5 class="modal-title fw-bold" id="lessonMediaTitle" style="color: var(--text-primary);"></h5>
          @include('student.resources.parts.viewer-size-toggle')
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body pt-0" oncontextmenu="return false;">
          <div id="lessonMediaContainer" style="position: relative; width: 100%; aspect-ratio: 16/9; background: #000; border-radius: 12px; overflow: hidden;"></div>
          <p id="lessonMediaError" class="text-danger mt-3 mb-0 d-none"></p>
        </div>
      </div>
    </div>
  </div>

  <!-- Secure document (PDF) modal -->
  <div class="modal fade" id="lessonDocumentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog viewer-modal size-md modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content glass-panel">
        <div class="modal-header border-0">
          <h5 class="modal-title fw-bold" id="lessonDocumentTitle" style="color: var(--text-primary);"></h5>
          @include('student.resources.parts.viewer-size-toggle')
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body pt-0">
          <div id="lessonDocumentContainer" style="position: relative; width: 100%; height: 70vh; background: #1a1a1a; border-radius: 12px; overflow-y: auto; padding: 10px;">
            <div class="text-center text-white-50 py-5" id="lessonDocumentLoading">جاري تحميل الملف الآمن...</div>
          </div>
          <p id="lessonDocumentError" class="text-danger mt-3 mb-0 d-none"></p>
        </div>
      </div>
    </div>
  </div>

  <!-- Secure image modal -->
  <div class="modal fade" id="lessonImageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog viewer-modal size-md modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content glass-panel">
        <div class="modal-header border-0">
          <h5 class="modal-title fw-bold" id="lessonImageTitle" style="color: var(--text-primary);"></h5>
          @include('student.resources.parts.viewer-size-toggle')
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body pt-0">
          <div id="lessonImageContainer" style="position: relative; width: 100%; min-height: 40vh; background: #1a1a1a; border-radius: 12px; overflow: auto; padding: 10px; display: flex; align-items: center; justify-content: center;">
            <div class="text-center text-white-50 py-5" id="lessonImageLoading">جاري تحميل الصورة الآمنة...</div>
          </div>
          <p id="lessonImageError" class="text-danger mt-3 mb-0 d-none"></p>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset_ver('assets/js/secure-watermark.js') }}"></script>
  <script src="{{ asset_ver('assets/vendor/hls/hls.min.js') }}"></script>
  <script src="{{ asset_ver('assets/js/student-secure-media-player.js') }}"></script>
  <script src="{{ asset_ver('assets/vendor/pdfjs/pdf.min.js') }}"></script>
  <script src="{{ asset_ver('assets/js/student-document-viewer.js') }}"></script>
  <script src="{{ asset_ver('assets/js/student-image-viewer.js') }}"></script>
  <script>
    document.addEventListener('contextmenu', function(e) {
        e.preventDefault();
    });

    var VIEWER_SIZE_KEY = 'lessonViewerSize';

    function applyViewerSize(dialog, size) {
        dialog.classList.remove('size-sm', 'size-md', 'size-lg', 'modal-fullscreen');
        dialog.classList.add('size-' + size);
        if (size === 'lg') dialog.classList.add('modal-fullscreen');
        var modalEl = dialog.closest('.modal');
        if (!modalEl) return;
        modalEl.querySelectorAll('.viewer-size-btn').forEach(function (btn) {
            btn.classList.toggle('active', btn.dataset.size === size);
        });
    }

    document.querySelectorAll('.viewer-modal').forEach(function (dialog) {
        var savedSize = localStorage.getItem(VIEWER_SIZE_KEY) || 'md';
        applyViewerSize(dialog, savedSize);
    });

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.viewer-size-btn');
        if (!btn) return;
        var dialog = btn.closest('.viewer-modal');
        if (!dialog) return;
        var size = btn.dataset.size;
        applyViewerSize(dialog, size);
        localStorage.setItem(VIEWER_SIZE_KEY, size);
    });

    var studentMediaOpts = {
      studentName: @json(auth()->guard('student')->user()->name),
      studentPhotoUrl: @json(auth()->guard('student')->user()->photo_url),
      csrfToken: '{{ csrf_token() }}',
    };

    var lessonMediaDestroy = null;
    var lessonMediaModalEl = document.getElementById('lessonMediaModal');
    var lessonMediaModal = new bootstrap.Modal(lessonMediaModalEl);

    function openProtectedMedia(resourceId, title, knownKind) {
      document.getElementById('lessonMediaTitle').textContent = title;
      document.getElementById('lessonMediaError').classList.add('d-none');
      if (lessonMediaDestroy) {
        lessonMediaDestroy();
        lessonMediaDestroy = null;
      }
      var cancelled = false;
      function startPlayer() {
        if (cancelled) return;
        lessonMediaDestroy = mountSecureMediaPlayer({
          container: document.getElementById('lessonMediaContainer'),
          resourceId: resourceId,
          title: title,
          kind: knownKind || undefined,
          resolveUrl: '{{ url('student/resources') }}/' + encodeURIComponent(resourceId) + '/resolve',
          startUrl: '{{ url('student/videos') }}/' + encodeURIComponent(resourceId) + '/start',
          studentName: studentMediaOpts.studentName,
          studentPhotoUrl: studentMediaOpts.studentPhotoUrl,
          csrfToken: studentMediaOpts.csrfToken,
          onError: function (message) {
            var errorEl = document.getElementById('lessonMediaError');
            errorEl.textContent = message;
            errorEl.classList.remove('d-none');
          },
        });
      }
      if (lessonMediaModalEl.classList.contains('show')) {
        startPlayer();
      } else {
        lessonMediaModalEl.addEventListener('shown.bs.modal', function onShown() {
          lessonMediaModalEl.removeEventListener('shown.bs.modal', onShown);
          startPlayer();
        });
        lessonMediaModalEl.addEventListener('hide.bs.modal', function onHide() {
          cancelled = true;
          lessonMediaModalEl.removeEventListener('hide.bs.modal', onHide);
        }, { once: true });
        lessonMediaModal.show();
      }
    }

    function openLessonVideo(resourceId, title) { openProtectedMedia(resourceId, title); }
    function openLessonLink(resourceId, title) { openProtectedMedia(resourceId, title); }
    window.openProtectedMedia = openProtectedMedia;
    window.openLessonVideo = openLessonVideo;
    window.openLessonLink = openLessonLink;

    lessonMediaModalEl.addEventListener('hidden.bs.modal', function () {
      if (lessonMediaDestroy) {
        lessonMediaDestroy();
        lessonMediaDestroy = null;
      }
    });

    var lessonImageDestroy = null;
    var lessonImageModalEl = document.getElementById('lessonImageModal');
    var lessonImageModal = new bootstrap.Modal(lessonImageModalEl);

    function openLessonImage(resourceId, title) {
      var container = document.getElementById('lessonImageContainer');
      var errorEl = document.getElementById('lessonImageError');
      container.innerHTML = '<div class="text-center text-white-50 py-5" id="lessonImageLoading">جاري تحميل الصورة الآمنة...</div>';
      errorEl.classList.add('d-none');
      document.getElementById('lessonImageTitle').textContent = title;
      lessonImageModal.show();

      lessonImageDestroy = mountSecureImageViewer({
        container: container,
        fileUrl: '{{ url('student/resources') }}/' + encodeURIComponent(resourceId) + '/file',
        studentName: studentMediaOpts.studentName,
        studentPhotoUrl: studentMediaOpts.studentPhotoUrl,
        onLoaded: function () {
          var loadingEl = document.getElementById('lessonImageLoading');
          if (loadingEl) loadingEl.remove();
        },
        onError: function (message) {
          errorEl.textContent = message;
          errorEl.classList.remove('d-none');
        },
      });
    }

    lessonImageModalEl.addEventListener('hidden.bs.modal', function () {
      if (lessonImageDestroy) {
        lessonImageDestroy();
        lessonImageDestroy = null;
      }
    });

    var lessonDocumentDestroy = null;
    var lessonDocumentModalEl = document.getElementById('lessonDocumentModal');
    var lessonDocumentModal = new bootstrap.Modal(lessonDocumentModalEl);

    function openLessonDocument(resourceId, title) {
      var container = document.getElementById('lessonDocumentContainer');
      var errorEl = document.getElementById('lessonDocumentError');
      container.innerHTML = '<div class="text-center text-white-50 py-5" id="lessonDocumentLoading">جاري تحميل الملف الآمن...</div>';
      errorEl.classList.add('d-none');
      document.getElementById('lessonDocumentTitle').textContent = title;
      lessonDocumentModal.show();

      lessonDocumentDestroy = mountSecureDocumentViewer({
        container: container,
        fileUrl: '{{ url('student/resources') }}/' + encodeURIComponent(resourceId) + '/file',
        studentName: studentMediaOpts.studentName,
        studentPhotoUrl: studentMediaOpts.studentPhotoUrl,
        onLoaded: function () {
          var loadingEl = document.getElementById('lessonDocumentLoading');
          if (loadingEl) loadingEl.remove();
        },
        onError: function (message) {
          errorEl.textContent = message;
          errorEl.classList.remove('d-none');
        },
      });
    }

    lessonDocumentModalEl.addEventListener('hidden.bs.modal', function () {
      if (lessonDocumentDestroy) {
        lessonDocumentDestroy();
        lessonDocumentDestroy = null;
      }
    });

    window.openLessonImage = openLessonImage;
    window.openLessonDocument = openLessonDocument;

    document.addEventListener('click', function (e) {
      var saveBtn = e.target.closest('[data-resource-save]');
      if (saveBtn) {
        e.preventDefault();
        e.stopPropagation();
        saveResourceToAccount(saveBtn);
        return;
      }
      var btn = e.target.closest('[data-resource-open]');
      if (!btn || btn.disabled) return;
      var kind = btn.getAttribute('data-resource-open');
      var id = btn.getAttribute('data-resource-id');
      var title = btn.getAttribute('data-resource-title') || '';
      if (!id) return;
      if (kind === 'video') openProtectedMedia(id, title, 'mp4');
      else if (kind === 'link') openProtectedMedia(id, title);
      else if (kind === 'image') openLessonImage(id, title);
      else if (kind === 'document') openLessonDocument(id, title);
    });

    function saveToast(message) {
      var el = document.getElementById('resourceSaveToast');
      if (!el) {
        el = document.createElement('div');
        el.id = 'resourceSaveToast';
        el.style.cssText = 'position:fixed;bottom:24px;inset-inline-start:50%;transform:translateX(-50%);z-index:2000;background:rgba(10,10,14,.94);color:#fff;padding:10px 16px;border-radius:999px;font-size:13px;font-weight:600;max-width:90%;text-align:center;';
        document.body.appendChild(el);
      }
      el.textContent = message;
      el.style.display = 'block';
      clearTimeout(saveToast.timer);
      saveToast.timer = setTimeout(function () { el.style.display = 'none'; }, 4000);
    }

    function paintSaveButtons() {
      document.querySelectorAll('[data-resource-save]').forEach(function (btn) {
        var id = btn.getAttribute('data-resource-id');
        var saved = window.StudentHlsShelf && StudentHlsShelf.has(id);
        btn.textContent = saved ? 'محفوظ على حسابي' : 'حفظ على حسابي';
        btn.classList.toggle('is-saved', !!saved);
      });
    }

    function preferredSaveQuality() {
      try {
        var v = localStorage.getItem('smpQuality');
        if (v === 'high' || v === 'saver') return v;
        return 'low';
      } catch (e) {
        return 'low';
      }
    }

    function saveResourceToAccount(btn) {
      var shelf = window.StudentHlsShelf;
      if (!shelf) {
        saveToast('تعذّر الحفظ على هذا المتصفح');
        return;
      }
      var id = btn.getAttribute('data-resource-id');
      var title = btn.getAttribute('data-resource-title') || '';
      var kind = btn.getAttribute('data-resource-kind') || '';
      var paid = btn.getAttribute('data-resource-paid') === '1';
      if (!id || btn.classList.contains('is-busy')) return;

      if (shelf.has(id)) {
        shelf.forget(id);
        paintSaveButtons();
        saveToast('أُزيلت المحاضرة من حسابك على هذا المتصفح');
        return;
      }

      if (kind === 'pending') {
        saveToast('الحفظ يظهر بعد اكتمال تحويل المحاضرة');
        return;
      }
      if (kind === 'hls' && !paid) {
        saveToast('حفظ المحاضرة داخل الحساب متاح بعد تسديد الرسوم');
        return;
      }
      document.dispatchEvent(new CustomEvent('fma-hls-shelf-progress', {
        detail: { phase: 'start', id: id, title: title, done: 0, total: 1 }
      }));
      if (kind === 'youtube' || kind === 'link') {
        shelf.bookmark({ resourceId: id, title: title, kind: 'youtube', quality: 'online' }).then(function () {
          paintSaveButtons();
          saveToast('أُضيفت إلى التنزيلات — التشغيل من المنصة');
        });
        return;
      }
      if (!window.caches) {
        saveToast('هذا المتصفح لا يدعم الحفظ داخل المنصة');
        return;
      }

      btn.classList.add('is-busy');
      btn.textContent = 'جاري الحفظ…';
      var startUrl = '{{ url('student/videos') }}/' + encodeURIComponent(id) + '/start';
      fetch(startUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': studentMediaOpts.csrfToken },
      }).then(function (res) {
        if (!res.ok) throw new Error('تعذّر بدء الحفظ');
        return res.json();
      }).then(function (session) {
        if (!session || session.kind !== 'hls' || !session.can_save) {
          throw new Error('الحفظ يحتاج اكتمال تحويل الجودة أولاً');
        }
        return shelf.save({
          resourceId: id,
          title: title,
          quality: preferredSaveQuality(),
          session: session,
        });
      }).then(function () {
        saveToast('حُفظت المحاضرة على حسابك في هذا المتصفح');
      }).catch(function (err) {
        saveToast((err && err.message) || 'تعذّر الحفظ');
      }).then(function () {
        btn.classList.remove('is-busy');
        paintSaveButtons();
      });
    }

    document.addEventListener('fma-hls-shelf-changed', paintSaveButtons);
    paintSaveButtons();

    var playId = new URLSearchParams(window.location.search).get('play');
    if (playId) {
      var saved = window.StudentHlsShelf && StudentHlsShelf.get(playId);
      openProtectedMedia(playId, saved && saved.title ? saved.title : '');
    }
  </script>
@endpush
