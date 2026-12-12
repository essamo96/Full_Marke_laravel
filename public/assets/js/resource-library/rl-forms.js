/**
 * Resource library workspace - forms: units, lessons, resources (upload once).
 *
 *   RL.Forms.unit()      create / rename a unit
 *   RL.Forms.lesson()    create / rename a lesson
 *   RL.Forms.resource()  create (file / video in chunks / link) or edit a resource
 *
 * A resource form picks WHERE it is shown (any number of lessons / units) and WHO sees it
 * (inherit from the place, every group, or chosen groups) - the file is uploaded once.
 */
(function (window, document) {
  'use strict';

  const RL = window.RL;
  const esc = RL.esc;
  const Forms = (RL.Forms = {});

  // ------------------------------------------------------------ upload monitor

  const monitor = (function () {
    let el = null;
    let total = 0;
    let lastLoaded = 0;
    let lastTime = 0;
    let rate = 0;
    let onCancel = null;
    let hideTimer = null;

    function ensure() {
      if (el) return el;
      el = RL.html(
        '<div class="rl-upload rl-theme-' + (RL.config.role === 'admin' ? 'admin' : 'teacher') + '" hidden>' +
          '<div class="d-flex justify-content-between align-items-center gap-2"><div class="rl-upload-name"></div>' +
          '<button type="button" class="rl-btn rl-btn--sm rl-btn--ghost rl-btn--icon" data-cancel title="إلغاء الرفع"><i class="bi bi-x-lg"></i></button></div>' +
          '<div class="rl-help rl-upload-state mb-0"></div>' +
          '<button type="button" class="rl-btn rl-btn--sm rl-btn--primary mt-1" data-resume hidden><i class="bi bi-arrow-repeat"></i> استئناف الرفع</button>' +
          '<div class="rl-upload-bar"><div class="rl-upload-fill"></div></div>' +
          '<div class="rl-upload-stats"><span class="rl-pct">0%</span><span class="rl-speed">—</span><span class="rl-eta">—</span><span class="rl-size">—</span></div>' +
          '<div class="rl-hls-steps rl-upload-pipe">' +
            '<span class="rl-hls-step" data-st="prep" hidden>ضغط على الجهاز</span>' +
            '<span class="rl-hls-step" data-st="up">رفع</span>' +
            '<span class="rl-hls-step" data-st="low">480p إنترنت ضعيف</span>' +
            '<span class="rl-hls-step" data-st="enc">تشفير AES</span>' +
          '</div>' +
        '</div>'
      );
      document.body.appendChild(el);
      el.querySelector('[data-cancel]').addEventListener('click', function () {
        if (onCancel) onCancel();
        onCancel = null;
        api.hide();
      });
      el.querySelector('[data-resume]').addEventListener('click', function () {
        const resume = onResume;
        onResume = null;
        this.hidden = true;
        if (resume) resume();
      });
      return el;
    }

    let onResume = null;
    let prepStarted = 0;
    const set = function (selector, text) { ensure().querySelector(selector).textContent = text; };

    function pipe(stage) {
      const host = ensure();
      ['prep', 'up', 'low', 'enc'].forEach(function (id) {
        const node = host.querySelector('[data-st="' + id + '"]');
        if (!node) return;
        node.classList.remove('is-on', 'is-done');
        if (id === 'prep') {
          if (stage === 'prep') node.classList.add('is-on');
          else if (!node.hidden) node.classList.add('is-done');
          return;
        }
        if (stage === 'up' && id === 'up') node.classList.add('is-on');
        if (stage === 'queued') {
          if (id === 'up') node.classList.add('is-done');
          if (id === 'low') node.classList.add('is-on');
        }
        if (stage === 'done') node.classList.add('is-done');
      });
    }

    function reset(name, cancel, compressed) {
      ensure();
      clearTimeout(hideTimer);
      onCancel = cancel || null;
      onResume = null;
      el.querySelector('[data-resume]').hidden = true;
      el.querySelector('[data-st="prep"]').hidden = !compressed;
      el.classList.remove('is-done', 'is-error', 'is-queued');
      el.hidden = false;
      set('.rl-upload-name', name || 'ملف');
    }

    const api = {
      /** The video is being shrunk on this device before its upload starts. */
      preparing: function (name, cancel) {
        reset(name, cancel, true);
        prepStarted = Date.now();
        set('.rl-upload-state', 'جارٍ ضغط الفيديو على جهازك ليصبح الرفع أسرع… أبقِ الصفحة مفتوحة.');
        pipe('prep');
        api.prepProgress(0, 0, 0);
      },
      prepProgress: function (ratio, sourceSize, estimate) {
        const pct = Math.min(100, Math.floor(ratio * 100));
        const elapsed = (Date.now() - prepStarted) / 1000;
        ensure().querySelector('.rl-upload-fill').style.width = pct + '%';
        set('.rl-pct', pct + '%');
        set('.rl-speed', '—');
        set('.rl-eta', ratio > 0.02 && elapsed > 2 ? RL.formatDuration(elapsed * (1 - ratio) / ratio) : '—');
        set('.rl-size', sourceSize && estimate ? '\u2066' + RL.formatBytes(sourceSize) + ' → ~' + RL.formatBytes(estimate) + '\u2069' : '—');
      },
      start: function (name, size, cancel, compressed) {
        reset(name, cancel, !!compressed);
        total = size || 0; lastLoaded = 0; lastTime = Date.now(); rate = 0;
        set('.rl-upload-state', 'جارٍ رفع الملف على أجزاء…');
        pipe('up');
        api.update(0, total);
      },
      update: function (loaded, size) {
        if (size) total = size;
        const now = Date.now();
        const elapsed = (now - lastTime) / 1000;
        if (elapsed >= 0.25) {
          const instant = (loaded - lastLoaded) / elapsed;
          rate = rate ? rate * 0.7 + instant * 0.3 : instant;
          lastLoaded = loaded; lastTime = now;
        }
        const pct = total ? Math.min(100, Math.floor(loaded / total * 100)) : 0;
        ensure().querySelector('.rl-upload-fill').style.width = pct + '%';
        set('.rl-pct', pct + '%');
        set('.rl-speed', rate > 0 ? RL.formatBytes(rate) + '/ث' : '—');
        set('.rl-eta', rate > 0 && total ? RL.formatDuration((total - loaded) / rate) : '—');
        set('.rl-size', total ? RL.formatBytes(loaded) + ' / ' + RL.formatBytes(total) : RL.formatBytes(loaded));
      },
      /** Replaces the status line only (retry / stall / waiting for the server). */
      note: function (text) { if (el && !el.hidden) set('.rl-upload-state', text); },
      finishing: function (text) { set('.rl-upload-state', text || 'اكتمل الرفع، جارٍ الحفظ…'); ensure().querySelector('.rl-upload-fill').style.width = '100%'; },
      done: function (text) {
        ensure();
        clearTimeout(hideTimer);
        el.classList.add('is-done');
        el.classList.remove('is-error', 'is-queued');
        set('.rl-upload-state', text || 'تم الرفع بنجاح — يمكنك مغادرة الصفحة');
        set('.rl-pct', '100%');
        ensure().querySelector('.rl-upload-fill').style.width = '100%';
        pipe('up');
        ensure().querySelector('[data-st="up"]').classList.add('is-done');
        hideTimer = setTimeout(function () { el.hidden = true; }, 3500);
      },
      queued: function (text) {
        api.done(text || 'تم الحفظ. التحويل إلى HLS يعمل في الخلفية — يمكنك مغادرة الصفحة');
      },
      /** `resume`: offered as a button when the upload stopped on a lost connection. */
      error: function (text, resume) {
        ensure();
        clearTimeout(hideTimer);
        el.hidden = false;
        el.classList.add('is-error');
        set('.rl-upload-state', text || 'فشل الرفع');
        onResume = resume || null;
        el.querySelector('[data-resume]').hidden = !resume;
      },
      hide: function () { if (el) el.hidden = true; },
    };

    return api;
  })();

  RL.uploadMonitor = monitor;

  /** multipart POST with upload progress (fetch cannot report it). */
  function xhrSend(method, path, formData, onProgress, onXhr) {
    return new Promise(function (resolve, reject) {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', RL.url(path));
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.setRequestHeader('X-CSRF-TOKEN', RL.config.csrf || '');
      if (method !== 'POST') formData.append('_method', method);
      if (xhr.upload && onProgress) xhr.upload.addEventListener('progress', function (e) { if (e.lengthComputable) onProgress(e.loaded, e.total); });
      if (onXhr) onXhr(xhr);

      xhr.onload = function () {
        let data = {};
        try { data = JSON.parse(xhr.responseText || '{}'); } catch (e) { /* html error page */ }
        if (xhr.status >= 200 && xhr.status < 300 && data.success !== false) return resolve(data);

        let message = data.message || 'تعذّر حفظ المورد (' + xhr.status + ').';
        if (xhr.status === 422 && data.errors) message = Object.keys(data.errors).map(function (k) { return data.errors[k][0]; }).join(' — ');
        if (xhr.status === 413) message = 'حجم الملف أكبر من المسموح.';
        reject(new RL.Error(message, xhr.status, data));
      };
      xhr.onerror = function () { reject(new RL.Error('انقطع الاتصال أثناء الرفع.', 0)); };
      xhr.onabort = function () { reject(new RL.Error('تم إلغاء الرفع.', 0, { aborted: true })); };
      xhr.send(formData);
    });
  }

  // ----------------------------------------------------------- audience field

  /**
   * Who sees new content: inherit from the place / every group / chosen groups.
   */
  function audienceField(host, options) {
    const groups = (options.groups || []).filter(function (g) { return options.isAdmin || g.mine; });
    const allLabel = options.canShareAll ? 'كل مجموعات المادة' : 'كل مجموعاتي';
    const allHelp = options.canShareAll ? 'ويظهر تلقائياً لأي مجموعة تُضاف لاحقاً.' : 'مجموعاتك الحالية فقط.';
    const id = 'aud' + Math.random().toString(36).slice(2, 8);
    let mode = options.groupTab ? 'groups' : 'inherit';
    let picker = null;

    host.innerHTML =
      '<div class="rl-card" style="margin-bottom:0">' +
        '<div class="rl-section-title"><i class="bi bi-people-fill"></i> من يرى هذا المحتوى؟</div>' +
        [
          ['inherit', 'حسب المكان (الأنسب غالباً)', 'يرث جمهور الدرس أو الوحدة المختارة.'],
          ['shared', allLabel, allHelp],
          ['groups', 'مجموعات محددة', 'اختر مجموعة أو أكثر.'],
        ].map(function (r) {
          return '<label class="rl-flex" style="align-items:flex-start;cursor:pointer;margin-bottom:.4rem"><input type="radio" name="' + id + '" value="' + r[0] + '"' + (mode === r[0] ? ' checked' : '') + ' style="margin-top:.3rem">' +
            '<span><b>' + r[1] + '</b><span class="rl-help d-block mt-0">' + r[2] + '</span></span></label>';
        }).join('') +
        '<div class="mt-2' + (mode === 'groups' ? '' : ' rl-hide') + '" data-groups></div>' +
      '</div>';

    const groupsHost = host.querySelector('[data-groups]');
    picker = RL.picker(groupsHost, {
      options: groups.map(function (g) { return { value: String(g.id), label: g.name }; }),
      selected: options.groupTab ? [String(options.groupTab)] : [],
      placeholder: 'اختر المجموعات…',
    });

    host.addEventListener('change', function (event) {
      if (event.target.name !== id) return;
      mode = event.target.value;
      groupsHost.classList.toggle('rl-hide', mode !== 'groups');
    });

    return {
      value: function () {
        const out = { audience_mode: mode };
        if (mode === 'groups') out.group_ids = picker.get().map(Number);
        return out;
      },
      valid: function () { return mode !== 'groups' || picker.get().length > 0; },
      destroy: function () { picker.destroy(); },
    };
  }

  function audienceOptions() {
    const st = RL.state || {};
    const groups = st.groups || [];
    return {
      groups: groups,
      groupTab: st.groupTab || null,
      isAdmin: !!RL.config.isAdmin,
      canShareAll: !!RL.config.isAdmin || (groups.length > 0 && groups.every(function (g) { return g.mine; })),
    };
  }

  // -------------------------------------------------------------- name modal

  function nameForm(options) {
    const editing = options.mode === 'edit';
    const modal = RL.modal({
      title: '<i class="bi ' + options.icon + ' me-2"></i>' + options.title,
      size: 'md',
      scrollable: false,
      body:
        '<div class="mb-3"><label class="rl-label">الاسم بالعربية <span class="text-danger">*</span></label><input type="text" class="rl-input" name="name_ar" maxlength="255" required></div>' +
        '<div class="mb-3"><label class="rl-label">الاسم بالإنجليزية <small class="text-muted">(اختياري)</small></label><input type="text" class="rl-input" name="name_en" maxlength="255" dir="ltr"></div>' +
        (editing ? '' : '<div data-audience></div>'),
      footer: '<button type="button" class="rl-btn rl-btn--primary" data-save><i class="bi bi-check2"></i> حفظ</button><button type="button" class="rl-btn" data-bs-dismiss="modal">إلغاء</button>',
    });

    const nameAr = modal.body.querySelector('[name="name_ar"]');
    const nameEn = modal.body.querySelector('[name="name_en"]');
    nameAr.value = (options.values && options.values.name) || '';
    nameEn.value = (options.values && options.values.name_en) || '';

    let audience = null;
    const audienceHost = modal.body.querySelector('[data-audience]');
    if (audienceHost) audience = audienceField(audienceHost, audienceOptions());

    modal.el.querySelector('[data-save]').addEventListener('click', function () {
      if (!nameAr.value.trim()) { nameAr.focus(); return RL.toast({ message: 'اكتب اسماً بالعربية.', type: 'info' }); }
      if (audience && !audience.valid()) return RL.toast({ message: 'اختر مجموعة واحدة على الأقل.', type: 'info' });

      const button = this;
      button.disabled = true;
      const payload = Object.assign({ name_ar: nameAr.value.trim(), name_en: nameEn.value.trim() || null }, audience ? audience.value() : {});

      options.submit(payload).then(function (res) {
        RL.done(res);
        modal.hide();
        if (options.onSaved) options.onSaved(res);
      }, function (err) {
        button.disabled = false;
        RL.toast({ message: err.message, type: 'error', duration: 6000 });
      });
    });

    modal.el.addEventListener('shown.bs.modal', function () { nameAr.focus(); });
    modal.el.addEventListener('hidden.bs.modal', function () { if (audience) audience.destroy(); });
    modal.show();
  }

  /** @param {{unit?: {key: string, name: string, name_en: string}}} options */
  Forms.unit = function (options) {
    const unit = (options || {}).unit;
    nameForm({
      mode: unit ? 'edit' : 'create',
      icon: 'bi-folder2-open',
      title: unit ? 'تعديل الوحدة' : 'إضافة وحدة جديدة',
      values: unit,
      submit: function (payload) {
        return unit ? RL.put('units/' + unit.key, payload) : RL.post('subjects/' + RL.state.subjectKey + '/units', payload);
      },
    });
  };

  /** @param {{unitKey?: string, lesson?: {key: string, name: string, name_en: string}}} options */
  Forms.lesson = function (options) {
    const lesson = options.lesson;
    nameForm({
      mode: lesson ? 'edit' : 'create',
      icon: 'bi-journal-text',
      title: lesson ? 'تعديل الدرس' : 'إضافة درس جديد',
      values: lesson,
      submit: function (payload) {
        return lesson ? RL.put('lessons/' + lesson.key, payload) : RL.post('units/' + options.unitKey + '/lessons', payload);
      },
    });
  };

  // ----------------------------------------------------------- resource modal

  /** Options of the "where is it shown" picker, from the loaded tree. */
  function placeOptions() {
    const tree = RL.state.tree || { units: [] };
    const options = [{ value: 'general', label: 'المرفقات العامة (بدون وحدة)', group: 'عام' }];

    tree.units.forEach(function (unit) {
      options.push({ value: 'unit:' + unit.key, label: 'الوحدة نفسها (بدون درس)', group: unit.name });
      unit.lessons.forEach(function (lesson) { options.push({ value: 'lesson:' + lesson.key, label: lesson.name, group: unit.name }); });
    });

    return options;
  }

  const TYPES = [
    ['video', 'فيديو (رفع ملف)'],
    ['document', 'ملف / PDF / مستند'],
    ['image', 'صورة'],
    ['link', 'رابط خارجي (يوتيوب، درايف…)'],
    ['zoom', 'رابط Zoom'],
  ];

  /**
   * @param {{resource?: object, places?: string[]}} options
   *   resource  edit this resource (a state from the tree)
   *   places    pre-selected placement values: 'lesson:KEY' | 'unit:KEY' | 'general'
   */
  Forms.resource = function (options) {
    options = options || {};
    const resource = options.resource || null;
    const editing = !!resource;
    let type = resource ? resource.type : 'video';

    const modal = RL.modal({
      title: '<i class="bi bi-cloud-arrow-up me-2"></i>' + (editing ? 'تعديل «' + esc(resource.title) + '»' : 'إضافة مورد (يُرفع مرة واحدة ويظهر أينما تشاء)'),
      size: 'lg',
      body:
        '<div class="row g-3">' +
          '<div class="col-md-8"><label class="rl-label">العنوان <span class="text-danger">*</span></label><input type="text" class="rl-input" name="title" maxlength="255"></div>' +
          '<div class="col-md-4"><label class="rl-label">النوع</label><select class="rl-select w-100" name="type"' + (editing ? ' disabled' : '') + '>' +
            TYPES.map(function (t) { return '<option value="' + t[0] + '"' + (t[0] === type ? ' selected' : '') + '>' + t[1] + '</option>'; }).join('') + '</select></div>' +
          '<div class="col-12" data-source></div>' +
          '<div class="col-12 d-none" data-storage-mode>' +
            '<label class="rl-label">طريقة حفظ الفيديو</label>' +
            '<div class="rl-flex flex-wrap gap-3">' +
              '<label class="rl-flex mb-0"><input type="radio" name="storage_mode" value="encrypted"> <span>مشفّر (HLS + علامة مائية)</span></label>' +
              '<label class="rl-flex mb-0"><input type="radio" name="storage_mode" value="mp4"> <span>ملف MP4 للتسليم داخل تيليجرام</span></label>' +
            '</div>' +
            '<div class="rl-help">المشفّر للمشغّل المحمي (mp4 / mov / mkv / webm). MP4 يُرسل داخل تيليجرام بشرط أن يكون ‎.mp4 وضمن حد الحجم، ولن يحذفه تنظيف الأصول.</div>' +
          '</div>' +
          '<div class="col-12"><label class="rl-label">وصف مختصر</label><textarea class="rl-textarea" name="description" rows="2" maxlength="1000"></textarea></div>' +
          '<div class="col-12 rl-flex"><label class="rl-switch"><input type="checkbox" name="allow_download"><i></i></label><span>السماح للطلاب بتحميل الملف</span></div>' +
          (editing ? '' :
            '<div class="col-12"><label class="rl-label">أين يظهر؟ <small class="text-muted">(يمكن اختيار أكثر من مكان — نفس الملف دون تكرار)</small></label><div data-places></div></div>' +
            '<div class="col-12" data-audience></div>') +
        '</div>',
      footer: '<button type="button" class="rl-btn rl-btn--primary" data-save><i class="bi bi-check2"></i> حفظ</button><button type="button" class="rl-btn" data-bs-dismiss="modal">إلغاء</button>',
    });

    const body = modal.body;
    const titleEl = body.querySelector('[name="title"]');
    const typeEl = body.querySelector('[name="type"]');
    const descEl = body.querySelector('[name="description"]');
    const dlEl = body.querySelector('[name="allow_download"]');
    const sourceHost = body.querySelector('[data-source]');
    const storageHost = body.querySelector('[data-storage-mode]');
    const saveBtn = modal.el.querySelector('[data-save]');

    titleEl.value = resource ? resource.title : '';
    descEl.value = resource ? (resource.description || '') : '';
    dlEl.checked = resource ? !!resource.allow_download : false;

    let picker = null;
    let audience = null;
    if (!editing) {
      picker = RL.picker(body.querySelector('[data-places]'), {
        options: placeOptions(),
        selected: options.places || [],
        placeholder: 'اختر درساً أو وحدة…',
      });
      audience = audienceField(body.querySelector('[data-audience]'), audienceOptions());
    }

    // ---- source (file / video / link)
    // `owned`: the parked file was uploaded by this form, so closing the form without saving deletes it.
    // An adopted upload (options.upload, from the "uploaded files" panel) is left alone.
    const upload = { path: null, name: null, size: 0, busy: false, resumable: null, file: null, owned: false, keepalive: null, prep: null, stopVideo: null };
    const adopted = options.upload || null;
    let saved = false;

    // leaving the page drops the upload in flight (its parts stay a day, picking the file again resumes)
    const leaveGuard = function (event) {
      if (!upload.busy) return;
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', leaveGuard);

    function discardParked() {
      if (upload.path && upload.owned) RL.del('upload-chunk', { path: upload.path }).catch(function () { /* the nightly cleanup gets it */ });
      upload.path = null; upload.name = null; upload.size = 0; upload.owned = false;
    }

    function stopKeepalive() {
      if (upload.keepalive) { clearInterval(upload.keepalive); upload.keepalive = null; }
    }

    function renderSource() {
      discardParked();
      upload.file = null;
      stopPrep();
      stopVideoUpload(upload.busy);
      stopKeepalive();
      upload.busy = false;
      saveBtn.disabled = false;

      let html = '';
      if (adopted && type === adopted.type) {
        upload.path = adopted.path; upload.name = adopted.name; upload.size = adopted.size || 0;
        html = '<label class="rl-label">الملف</label><div class="rl-note mb-0"><i class="bi bi-file-earmark-check"></i><div>ملف مرفوع سابقاً: <b>' + esc(adopted.name || adopted.path) + '</b>' +
          (adopted.size ? ' (' + RL.formatBytes(adopted.size) + ')' : '') + ' — سيُستعمل كما هو دون إعادة رفع.</div></div>';
      } else if (type === 'video') {
        html = '<label class="rl-label">' + (editing ? 'استبدال الفيديو (اختياري)' : 'ملف الفيديو') + '</label>' +
          '<div class="rl-flex"><input type="file" class="d-none" data-file accept="' + videoAccept() + '"><button type="button" class="rl-btn" data-browse><i class="bi bi-film"></i> اختر ملف الفيديو</button><span class="rl-help mb-0" data-fname></span></div>' +
          '<div class="rl-upload-bar d-none" data-bar><div class="rl-upload-fill"></div></div>' +
          '<div class="rl-help text-danger d-none" data-video-error role="alert"></div>' +
          '<div class="rl-help" data-video-help>' + videoLimitHelp() + '</div>';
      } else if (type === 'document' || type === 'image') {
        html = '<label class="rl-label">' + (editing ? 'استبدال الملف (اختياري)' : (type === 'image' ? 'الصورة' : 'الملف')) + '</label>' +
          '<input type="file" class="rl-input" data-file accept="' + (type === 'image' ? '.jpg,.jpeg,.png,.webp,.gif' : '.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx') + '">' +
          '<div class="rl-help">الحد الأقصى 50 ميجابايت.</div>';
      } else {
        html = '<label class="rl-label">الرابط</label><input type="url" class="rl-input" name="url" dir="ltr" placeholder="https://…" value="' + esc(resource && resource.url ? resource.url : '') + '">';
      }
      if (editing && resource.file_missing) {
        html = '<div class="rl-note rl-note--bad mb-2"><i class="bi bi-exclamation-octagon"></i><div>ملف هذا المورد غير موجود على السيرفر. ارفع الملف البديل هنا ثم احفظ' +
          (resource.is_active === false ? '، وبعدها أعد تشغيل المورد للطلاب.' : '.') + ' تبقى أماكن العرض والمجموعات والاستثناءات كما هي.</div></div>' + html;
      }
      sourceHost.innerHTML = html;
      if (storageHost) {
        storageHost.classList.toggle('d-none', type !== 'video');
        const selected = resource && resource.storage_mode === 'mp4' ? 'mp4' : 'encrypted';
        storageHost.querySelectorAll('[name="storage_mode"]').forEach(function (el) {
          el.checked = el.value === selected;
        });
      }
      wireSource();
    }

    function wireSource() {
      const fileInput = sourceHost.querySelector('[data-file]');
      if (!fileInput) return;

      if (type === 'video') {
        sourceHost.querySelector('[data-browse]').addEventListener('click', function () { fileInput.click(); });
        fileInput.addEventListener('change', function () { if (fileInput.files.length) startVideoUpload(fileInput.files[0]); });
      } else {
        fileInput.addEventListener('change', function () { upload.file = fileInput.files[0] || null; });
      }
    }

    function selectedStorageMode() {
      return (storageHost && storageHost.querySelector('[name="storage_mode"]:checked')?.value) || 'encrypted';
    }

    function videoAccept() {
      const limits = RL.config.upload || {};
      const mode = selectedStorageMode();
      const exts = mode === 'mp4' ? (limits.mp4_extensions || ['mp4']) : (limits.encrypted_extensions || ['mp4', 'mov', 'mkv', 'webm']);
      const mime = mode === 'mp4' ? 'video/mp4,' : '';
      return mime + exts.map(function (ext) { return '.' + ext; }).join(',');
    }

    function videoLimitHelp() {
      const limits = RL.config.upload || {};
      const mode = selectedStorageMode();
      if (mode === 'mp4') {
        return 'وضع MP4: ملف ‎.mp4 فقط وبحد أقصى ' + RL.formatBytes(limits.max_mp4_bytes || limits.max_video_bytes) + ' قبل الرفع.';
      }
      const exts = (limits.encrypted_extensions || ['mp4', 'mov', 'mkv', 'webm']).join(' / ');
      return 'المشفّر (' + exts + '): حد ' + RL.formatBytes(limits.max_encrypted_bytes || limits.max_video_bytes) + ' قبل التحويل.';
    }

    function showVideoError(message) {
      const box = sourceHost.querySelector('[data-video-error]');
      if (!box) return;
      if (message) {
        box.textContent = message;
        box.classList.remove('d-none');
      } else {
        box.textContent = '';
        box.classList.add('d-none');
      }
    }

    /** `ignoreSize`: the file may still be shrunk in the browser, its final size is checked then. */
    function videoUploadError(file, ignoreSize) {
      const limits = RL.config.upload || {};
      const mode = selectedStorageMode();
      const name = String(file && file.name ? file.name : '').toLowerCase();
      const ext = name.split('.').pop() || '';
      const allowed = mode === 'mp4'
        ? (limits.mp4_extensions || ['mp4'])
        : (limits.encrypted_extensions || ['mp4', 'mov', 'mkv', 'webm']);
      if (allowed.indexOf(ext) === -1) {
        return mode === 'mp4'
          ? 'وضع MP4 يقبل ملفات ‎.mp4 فقط (صيغة video/mp4).'
          : 'صيغة الفيديو غير مدعومة. الصيغ المسموحة: ' + allowed.join(', ') + '.';
      }
      const mime = String(file && file.type ? file.type : '').toLowerCase();
      const encryptedMimes = ['video/mp4', 'video/quicktime', 'video/x-matroska', 'video/webm'];
      if (mime && mime !== 'application/octet-stream') {
        if (mode === 'mp4' && mime !== 'video/mp4') {
          return 'وضع MP4 يقبل ملفات ‎.mp4 فقط (صيغة video/mp4).';
        }
        if (mode !== 'mp4' && encryptedMimes.indexOf(mime) === -1) {
          return 'صيغة الفيديو غير مدعومة. الصيغ المسموحة: ' + allowed.join(', ') + '.';
        }
      }
      const max = mode === 'mp4'
        ? (limits.max_mp4_bytes || limits.max_video_bytes)
        : (limits.max_encrypted_bytes || limits.max_video_bytes);
      if (max && file.size > max && !ignoreSize) {
        return 'حجم الفيديو (' + RL.formatBytes(file.size) + ') أكبر من الحد المسموح (' + RL.formatBytes(max) + ').';
      }
      return null;
    }

    function stopPrep() {
      if (upload.prep) { upload.prep.cancel(); upload.prep = null; }
    }

    function startVideoUpload(source) {
      if (typeof window.Resumable !== 'function') return RL.toast({ message: 'أداة الرفع المجزّأ غير محمّلة، حدّث الصفحة.', type: 'error' });

      const canShrink = !!(RL.VideoPrep && RL.VideoPrep.supported());
      const blocked = videoUploadError(source, canShrink);
      if (blocked) {
        showVideoError(blocked);
        return RL.toast({ message: blocked, type: 'error', duration: 7000 });
      }
      showVideoError(null);

      stopPrep();
      // the parts of an interrupted upload stay: picking the same file again resumes it
      stopVideoUpload(false);
      discardParked();
      upload.size = source.size;
      upload.busy = true;
      sourceHost.querySelector('[data-fname]').textContent = source.name;
      const bar = sourceHost.querySelector('[data-bar]');
      bar.classList.remove('d-none');
      const fill = bar.querySelector('.rl-upload-fill');
      fill.style.width = '0%';
      saveBtn.disabled = true;
      if (!titleEl.value.trim()) titleEl.value = source.name.replace(/\.[^/.]+$/, '');

      const abandon = function () { stopPrep(); stopKeepalive(); upload.busy = false; saveBtn.disabled = false; bar.classList.add('d-none'); };

      if (!canShrink) return sendVideo({ file: source, compressed: false, identifier: null }, source, bar, fill, abandon);

      monitor.preparing(source.name, abandon);
      const job = RL.VideoPrep.prepare(source, {
        onProgress: function (ratio, estimate) {
          fill.style.width = Math.floor(ratio * 100) + '%';
          monitor.prepProgress(ratio, source.size, estimate);
        },
      });
      upload.prep = job;
      job.promise.then(function (prepared) {
        if (upload.prep !== job) return;
        upload.prep = null;
        const tooBig = videoUploadError(prepared.file);
        if (tooBig) {
          abandon();
          showVideoError(tooBig);
          monitor.error(tooBig);
          return RL.toast({ message: tooBig, type: 'error', duration: 7000 });
        }
        sendVideo(prepared, source, bar, fill, abandon);
      }, function (err) {
        if (upload.prep !== job) return;
        upload.prep = null;
        abandon();
        if (!err || !err.cancelled) monitor.error('تعذّر تجهيز الفيديو — أعد اختيار الملف.');
      });
    }

    /** Stops the running video upload; `discard` also deletes the parts it left on the server. */
    function stopVideoUpload(discard) {
      if (upload.stopVideo) { upload.stopVideo(discard); upload.stopVideo = null; }
      upload.resumable = null;
    }

    /**
     * Chunked upload of the (possibly shrunk) file. Parts the server already holds are skipped, a
     * part that stops moving is dropped and sent again, failures back off, and what the server
     * cannot see (timeouts, stalls, giving up) is reported to its log.
     */
    function sendVideo(prepared, source, bar, fill, abandon) {
      const limits = RL.config.upload || {};
      const file = prepared.file;
      const identifier = prepared.identifier
        || (RL.VideoPrep ? RL.VideoPrep.identifierFor(file, false) : file.size + '-' + file.name.replace(/[^0-9a-zA-Z_-]/g, ''));
      const chunkBytes = limits.chunk_bytes || 5 * 1024 * 1024;
      const stallMs = (limits.stall_seconds || 45) * 1000;
      const MAX_STALLS = 4;
      const MAX_REPORTS = 15;
      upload.size = file.size;
      fill.style.width = '0%';

      let failures = 0;
      let stalls = 0;
      let reports = 0;
      let lastProgress = -1;
      let lastMove = Date.now();
      let watchdog = null;
      let retriedNoPath = false;
      let stopped = false;
      let noted = false;
      const startedAt = Date.now();

      // a retry / stall / waiting note stays until the upload moves again
      function say(text) { noted = true; monitor.note(text); }
      function moving() {
        if (!noted) return;
        noted = false;
        monitor.note('جارٍ رفع الملف على أجزاء…');
      }

      const ids = { resumableIdentifier: identifier, resumableFilename: file.name };

      function report(reason, chunk, status) {
        if (reports++ >= MAX_REPORTS) return;
        const body = Object.assign({}, ids, {
          reason: reason,
          resumableChunkNumber: chunk ? chunk.offset + 1 : 0,
          resumableTotalChunks: r.files[0] ? r.files[0].chunks.length : 0,
          resumableTotalSize: file.size,
          status: status || 0,
          attempt: chunk ? chunk.retries : failures,
          seconds: Math.round((Date.now() - startedAt) / 1000),
          compressed: prepared.compressed ? 1 : 0,
        });
        postReport(body).catch(function () { if (unsent.length < 5) unsent.push(body); });
      }

      // a report about a dropped connection usually cannot leave either: it goes with the next answered part
      const unsent = [];
      function postReport(body) {
        return fetch(RL.url('upload-chunk/report'), {
          method: 'POST',
          keepalive: true,
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': RL.config.csrf },
          body: JSON.stringify(body),
        }).then(function (res) { if (!res.ok) throw new Error(String(res.status)); });
      }
      function flushReports() {
        unsent.splice(0).forEach(function (body) { postReport(body).catch(function () { /* best effort */ }); });
      }

      // Watches every request a part makes; resumable.js hands the chunk to `headers` right after open().
      function watch(chunk) {
        const xhr = chunk && chunk.xhr;
        if (!xhr || xhr.__rlWatched) return;
        xhr.__rlWatched = true;
        // read on readystatechange: resumable.js aborts a finished probe in its own load listener, which zeroes xhr.status
        let status = 0;
        xhr.addEventListener('readystatechange', function () { if (xhr.readyState === 4) status = xhr.status; });
        xhr.addEventListener('timeout', function () { failures++; report('timeout', chunk, 0); });
        xhr.addEventListener('error', function () { failures++; report('network', chunk, 0); });
        xhr.addEventListener('load', function () {
          if (status >= 400) { failures++; report('http', chunk, status); return; }
          if (status > 0 && unsent.length) flushReports();
          if (status > 0 && failures) { failures = 0; moving(); }
        });
      }

      const options = {
        target: RL.url('upload-chunk'),
        chunkSize: chunkBytes,
        simultaneousUploads: limits.parallel || 2,
        // ask first: after a lost connection or a reload, chunks the server already holds are not sent again
        testChunks: true,
        generateUniqueIdentifier: function () { return identifier; },
        maxChunkRetries: 10,
        // a hung request (half-open connection, a proxy holding the body) never ends by itself;
        // generous enough for one part at ~16 KB/s, the stall watchdog below reacts much sooner
        xhrTimeout: Math.max(120, Math.ceil(chunkBytes / (16 * 1024))) * 1000,
        // too big / refused / rejected file: retrying the same chunk cannot help
        permanentErrors: [400, 403, 404, 413, 415, 422, 500, 501],
        // read the token on every chunk: it is renewed while the upload runs
        query: function () { return { _token: RL.config.csrf, storage_mode: selectedStorageMode() }; },
        headers: function (fileObj, chunk) {
          watch(chunk);
          return { 'X-CSRF-TOKEN': RL.config.csrf, 'Accept': 'application/json' };
        },
      };
      // read by resumable.js before every retry: 2s, 4s, 8s, 16s, then 30s, plus jitter
      Object.defineProperty(options, 'chunkRetryInterval', {
        enumerable: true,
        get: function () { return Math.min(30000, 2000 * Math.pow(2, Math.max(0, Math.min(failures, 5) - 1))) + Math.floor(Math.random() * 1000); },
      });

      const r = new window.Resumable(options);
      upload.resumable = r;

      // a long upload must not outlive the session: touch it regularly and pick up a renewed token
      function keepAlive() {
        stopKeepalive();
        upload.keepalive = setInterval(function () { RL.refreshCsrf().catch(function () { /* next tick */ }); }, (limits.keepalive_seconds || 300) * 1000);
      }

      function inFlight() {
        const f = r.files[0];
        return f ? f.chunks.filter(function (c) { return !c.pendingRetry && c.xhr && c.xhr.readyState > 0 && c.xhr.readyState < 4; }) : [];
      }

      // A part whose bytes stop moving is dropped and sent again; resumable.js alone would wait forever.
      function tick() {
        if (stopped || !r.files[0]) return;
        const progress = r.progress();
        if (progress !== lastProgress) {
          lastProgress = progress;
          lastMove = Date.now();
          if (progress < 0.999) moving();
          return;
        }
        const active = inFlight();
        if (!active.length) { lastMove = Date.now(); return; }
        const sent = active.every(function (c) { return c.loaded >= c.endByte - c.startByte; });
        if (sent) {
          say(progress > 0.97 ? 'اكتمل الإرسال، جارٍ تجميع الملف على السيرفر…' : 'أُرسل الجزء، بانتظار ردّ السيرفر…');
          return;
        }
        if (Date.now() - lastMove < stallMs) return;

        stalls++;
        lastMove = Date.now();
        active.forEach(function (c) { report('stalled', c, 0); c.abort(); });
        if (stalls > MAX_STALLS) return giveUp(r.files[0], 'توقف الإرسال عدة مرات دون تقدّم.');
        say('توقف الإرسال — إعادة إرسال الجزء تلقائياً (محاولة ' + stalls + ' من ' + MAX_STALLS + ')…');
        active.forEach(function () { r.uploadNextChunk(); });
      }

      function startWatching() {
        stopWatching();
        lastMove = Date.now();
        watchdog = setInterval(tick, 5000);
      }
      function stopWatching() {
        if (watchdog) { clearInterval(watchdog); watchdog = null; }
      }

      function discardParts(reason) {
        RL.del('upload-chunk/parts', Object.assign({ reason: reason }, ids)).catch(function () { /* stale parts are pruned within a day */ });
      }

      function finish() {
        stopWatching();
        stopKeepalive();
        upload.busy = false;
        saveBtn.disabled = false;
      }

      // nothing more comes from this attempt: keep the parts already sent and offer to carry on
      function giveUp(f, why) {
        try { f.abort(); } catch (e) { /* idle */ }
        finish();
        report('gave-up', null, 0);
        monitor.error((why ? why + ' ' : '') + 'ما رُفع محفوظ على السيرفر — اضغط «استئناف الرفع» عند عودة الاتصال، أو أعد اختيار الملف نفسه لاحقاً.', function () {
          resume(f);
        });
      }

      function resume(f) {
        upload.busy = true; saveBtn.disabled = true;
        stalls = 0; failures = 0;
        keepAlive();
        startWatching();
        monitor.start(file.name, file.size, cancel, prepared.compressed);
        RL.refreshCsrf().catch(function () { /* the chunks retry */ }).then(function () { f.retry(); });
      }

      const cancel = function () {
        stopVideoUpload(true);
        abandon();
      };
      upload.stopVideo = function (discard) {
        stopped = true;
        stopWatching();
        try { r.cancel(); } catch (e) { /* idle */ }
        if (discard) discardParts('cancelled');
      };

      const savedNote = prepared.compressed
        ? ' (ضُغط على جهازك من ' + RL.formatBytes(source.size) + ' إلى ' + RL.formatBytes(file.size) + ')'
        : '';

      r.on('fileAdded', function () {
        monitor.start(file.name, file.size, cancel, prepared.compressed);
        keepAlive();
        startWatching();
        r.upload();
      });
      r.on('fileProgress', function () {
        const ratio = r.progress();
        fill.style.width = Math.floor(ratio * 100) + '%';
        monitor.update(Math.round(ratio * file.size), file.size);
        if (ratio >= 0.999) say('اكتمل الإرسال، جارٍ تجميع الملف على السيرفر…');
      });
      // a refused / dropped part waits chunkRetryInterval: renew the token (419) meanwhile and say so
      r.on('fileRetry', function () {
        RL.refreshCsrf().catch(function () { /* the retry reports it */ });
        say('تعذّر إرسال جزء — إعادة المحاولة تلقائياً بعد لحظات…');
      });
      r.on('fileSuccess', function (f, response) {
        let data = {};
        try { data = JSON.parse(response); } catch (e) { /* ignore */ }

        // every part was answered but the merge result was not: ask again (the server remembers it)
        if (!data.path) {
          report('no-path', null, 0);
          if (!retriedNoPath) {
            retriedNoPath = true;
            say('جارٍ التحقق من اكتمال الملف على السيرفر…');
            return f.retry();
          }
          finish();
          return monitor.error('اكتمل الإرسال لكن السيرفر لم يؤكد تجميع الملف.', function () { retriedNoPath = false; resume(f); });
        }

        finish();
        upload.stopVideo = null;
        upload.path = data.path;
        upload.name = data.original_filename || file.name;
        upload.size = file.size;
        upload.owned = true;
        fill.style.width = '100%';
        if (prepared.cacheKey) RL.VideoPrep.forget(prepared.cacheKey);
        const mp4Mode = storageHost && storageHost.querySelector('[name="storage_mode"]:checked')?.value === 'mp4';
        monitor.done((mp4Mode
          ? 'تم الرفع — اضغط حفظ ليُحفظ كملف MP4 دون تحويل HLS'
          : 'تم الرفع — اضغط حفظ. التحويل إلى HLS يبدأ بعد الحفظ في الخلفية') + savedNote);
      });
      r.on('fileError', function (f, response) {
        let data = {};
        try { data = JSON.parse(response); } catch (e) { /* html error page */ }
        const reason = data.errors ? Object.keys(data.errors).map(function (k) { return data.errors[k][0]; }).join(' — ') : data.message;
        if (reason) {
          // refused for good (too big, wrong type, ...): its parts are useless
          finish();
          discardParts('refused');
          return monitor.error(reason);
        }
        giveUp(f, 'انقطع الاتصال أثناء الرفع.');
      });
      r.addFile(file);
    }

    if (storageHost) {
      storageHost.querySelectorAll('[name="storage_mode"]').forEach(function (el) {
        el.addEventListener('change', function () {
          const fileInput = sourceHost.querySelector('[data-file]');
          if (fileInput) fileInput.setAttribute('accept', videoAccept());
          const help = sourceHost.querySelector('[data-video-help]');
          if (help) help.textContent = videoLimitHelp();
          const check = upload.file || (upload.name ? { name: upload.name, size: upload.size || 0, type: '' } : null);
          if (check) {
            const err = videoUploadError(check);
            if (err) RL.toast({ message: err, type: 'error', duration: 7000 });
          }
        });
      });
    }

    typeEl.addEventListener('change', function () { type = typeEl.value; renderSource(); });
    if (adopted && !editing) { type = adopted.type; typeEl.value = adopted.type; }
    if (adopted && !titleEl.value) titleEl.value = (adopted.name || '').replace(/\.[^/.]+$/, '');
    renderSource();

    // ---- save
    saveBtn.addEventListener('click', function () {
      const title = titleEl.value.trim();
      if (!title) { titleEl.focus(); return RL.toast({ message: 'اكتب عنواناً للمورد.', type: 'info' }); }
      if (upload.busy) return RL.toast({ message: 'انتظر حتى ينتهي رفع الفيديو.', type: 'info' });
      if (type === 'video') {
        const pending = upload.file || (upload.name ? { name: upload.name, size: upload.size || (adopted && adopted.size) || 0, type: upload.file ? upload.file.type : '' } : null);
        const blocked = pending ? videoUploadError(pending) : null;
        if (blocked) {
          showVideoError(blocked);
          return RL.toast({ message: blocked, type: 'error', duration: 7000 });
        }
        showVideoError(null);
      }

      const form = new FormData();
      form.append('title', title);
      form.append('description', descEl.value.trim());
      form.append('allow_download', dlEl.checked ? 1 : 0);
      if (type === 'video' && storageHost) {
        const modeEl = storageHost.querySelector('[name="storage_mode"]:checked');
        form.append('storage_mode', modeEl ? modeEl.value : 'encrypted');
      }

      if (!editing) {
        form.append('type', type);
        picker.get().forEach(function (value, i) {
          const t = value === 'general' ? { type: 'general' } : { type: value.split(':')[0], key: value.slice(value.indexOf(':') + 1) };
          form.append('targets[' + i + '][type]', t.type);
          if (t.key) form.append('targets[' + i + '][key]', t.key);
        });
        if (!audience.valid()) return RL.toast({ message: 'اختر مجموعة واحدة على الأقل.', type: 'info' });
        const a = audience.value();
        form.append('audience_mode', a.audience_mode);
        (a.group_ids || []).forEach(function (id) { form.append('group_ids[]', id); });
      }

      const urlEl = sourceHost.querySelector('[name="url"]');
      if (urlEl) form.append('url', urlEl.value.trim());
      if (upload.path) { form.append('uploaded_path', upload.path); form.append('original_filename', upload.name || ''); }
      if (upload.file) form.append('file', upload.file);

      if (!editing && type === 'video' && !upload.path) return RL.toast({ message: 'اختر ملف الفيديو أولاً.', type: 'info' });
      if (!editing && (type === 'document' || type === 'image') && !upload.file && !upload.path) return RL.toast({ message: 'اختر الملف أولاً.', type: 'info' });
      if (!editing && (type === 'link' || type === 'zoom') && !urlEl.value.trim()) { urlEl.focus(); return RL.toast({ message: 'اكتب الرابط.', type: 'info' }); }

      const path = editing ? 'resources/' + resource.key : 'subjects/' + RL.state.subjectKey + '/resources';
      saveBtn.disabled = true;

      if (upload.file) monitor.start(upload.file.name, upload.file.size, function () { /* abort handled below */ });

      let xhrRef = null;
      xhrSend(editing ? 'PUT' : 'POST', path, form, upload.file ? monitor.update : null, function (xhr) { xhrRef = xhr; }).then(function (res) {
        saved = true;
        if (type === 'video' && (upload.path || upload.file)) {
          const mp4Mode = storageHost && storageHost.querySelector('[name="storage_mode"]:checked')?.value === 'mp4';
          monitor.done(mp4Mode
            ? 'حُفظ الفيديو كملف MP4 — جاهز للتسليم دون تحويل HLS'
            : 'تم الحفظ. التحويل إلى HLS يعمل في الخلفية — يمكنك مغادرة الصفحة');
        } else if (upload.file) {
          monitor.done();
        }
        RL.done(res);
        modal.hide();
        if (options.onSaved) options.onSaved(res);
      }, function (err) {
        saveBtn.disabled = false;
        if (upload.file) monitor.error(err.message);
        RL.toast({ message: err.message, type: 'error', duration: 7000 });
      });
      void xhrRef;
    });

    modal.el.addEventListener('shown.bs.modal', function () { titleEl.focus(); });
    modal.el.addEventListener('hidden.bs.modal', function () {
      if (picker) picker.destroy();
      if (audience) audience.destroy();
      if (upload.prep) { stopPrep(); monitor.hide(); }
      if (upload.busy && upload.stopVideo) monitor.hide();
      stopVideoUpload(upload.busy);
      upload.busy = false;
      window.removeEventListener('beforeunload', leaveGuard);
      stopKeepalive();
      if (!saved) discardParked();
    });

    modal.show();
  };

  Forms.audienceField = audienceField;

})(window, document);
