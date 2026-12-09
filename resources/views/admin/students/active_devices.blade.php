@extends('admin.layout.mainLayouts.master')
@section('title')
    الطلاب المتصلون الآن
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">الطلاب المتصلون الآن</li>
@endsection

@section('page-content')
    <style>
        .ad-stat { border: 1px dashed var(--bs-gray-300); border-radius: .85rem; padding: 1rem 1.15rem; height: 100%; }
        .ad-stat .ad-stat-value { font-size: 1.6rem; font-weight: 700; line-height: 1.1; }
        .ad-dot { width: .55rem; height: .55rem; border-radius: 50%; display: inline-block; flex: 0 0 auto; }
        .ad-table th, .ad-table td { vertical-align: middle; }
        .ad-table td.ad-student { min-width: 0; }
        .ad-table .ad-name { max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: block; }
        .ad-table .form-select-sm { min-width: 7.5rem; }
        .ad-actions { display: flex; gap: .35rem; flex-wrap: wrap; }
        @media (max-width: 575.98px) {
            .ad-toolbar > * { width: 100%; }
        }
    </style>

    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">

                {{-- Summary --}}
                <div class="row g-4 mb-6">
                    <div class="col-12 col-sm-6 col-xl-4">
                        <div class="ad-stat bg-body">
                            <div class="d-flex align-items-center gap-2 text-gray-600 fs-7 fw-semibold mb-2">
                                <span class="ad-dot bg-success"></span> متصلون الآن (آخر 5 دقائق)
                            </div>
                            <div class="ad-stat-value text-gray-900" id="statOnline">—</div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-xl-4">
                        <div class="ad-stat bg-body">
                            <div class="d-flex align-items-center gap-2 text-gray-600 fs-7 fw-semibold mb-2">
                                <i class="bi bi-list-ul"></i> المعروضون في القائمة
                            </div>
                            <div class="ad-stat-value text-gray-900" id="statShown">—</div>
                        </div>
                    </div>
                    <div class="col-12 col-xl-4">
                        <div class="ad-stat bg-body">
                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <div class="min-w-0">
                                    <div class="d-flex align-items-center gap-2 text-gray-600 fs-7 fw-semibold mb-2">
                                        <i class="bi bi-shield-lock"></i> قفل الأجهزة (إعداد عام)
                                    </div>
                                    <div class="fw-bold" id="lockStateText">—</div>
                                </div>
                                <div class="form-check form-switch form-check-custom form-check-solid mb-0">
                                    <input class="form-check-input h-30px w-50px" type="checkbox" id="globalLockToggle" disabled
                                           aria-label="تفعيل قفل الأجهزة لكل الطلاب">
                                </div>
                            </div>
                            <div class="text-muted fs-8 mt-2">يمكن تجاوزه لكل طالب من عمود «قفل الأجهزة».</div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title w-100 mb-0 d-flex flex-wrap justify-content-between align-items-center gap-3 ad-toolbar">
                            <div class="d-flex align-items-center position-relative flex-grow-1" style="max-width: 420px;">
                                <i class="bi bi-search fs-5 position-absolute ms-4 text-gray-500"></i>
                                <input type="search" id="adSearch" class="form-control form-control-solid ps-12"
                                       placeholder="ابحث بالاسم أو الإيميل..." autocomplete="off">
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-4">
                                <div class="form-check form-switch form-check-custom form-check-solid mb-0">
                                    <input class="form-check-input" type="checkbox" id="onlineOnlyToggle" checked>
                                    <label class="form-check-label text-gray-700" for="onlineOnlyToggle">المتصلون الآن فقط</label>
                                </div>
                                <span class="text-muted fs-8" id="lastRefreshedAt" aria-live="polite"></span>
                            </div>
                        </div>
                    </div>
                    <div class="card-body py-4">
                            <table class="table table-striped table-row-bordered align-middle gy-4 gs-5 ad-table fma-stack-table mb-0">
                                <thead>
                                    <tr class="fw-bold fs-7 text-gray-800 text-start">
                                        <th>الطالب</th>
                                        <th>الحالة</th>
                                        <th>الأجهزة المرتبطة</th>
                                        <th>الحد الأقصى</th>
                                        <th>قفل الأجهزة</th>
                                        <th>آخر شبكة (IP)</th>
                                        <th>تاريخ آخر ربط</th>
                                        <th>آخر ظهور</th>
                                        <th>إجراءات</th>
                                    </tr>
                                </thead>
                                <tbody id="activeDevicesBody">
                                    <tr><td colspan="9" class="text-center text-muted py-10">جارِ التحميل...</td></tr>
                                </tbody>
                            </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop

@section('js')
<script>
(function () {
    const listUrl = '{{ route('students.active-devices.list') }}';
    const clearIpUrl = '{{ route('students.active-devices.clear-ip') }}';
    const maxDevicesUrl = '{{ route('students.active-devices.max-devices') }}';
    const resetReplacementsUrl = '{{ route('students.active-devices.reset-replacements') }}';
    const lockSettingUrl = '{{ route('students.active-devices.lock-setting') }}';
    const studentLockUrl = '{{ route('students.active-devices.student-lock') }}';
    const canEdit = @json((bool) auth('admin')->user()?->can('admin.students.edit'));
    const MAX_DEVICES_CHOICES = [1, 2, 3, 4, 5];

    const body = document.getElementById('activeDevicesBody');
    const searchInput = document.getElementById('adSearch');
    const globalToggle = document.getElementById('globalLockToggle');
    let rows = [];
    let lockEnabled = true;
    let pollTimer = null;
    let busy = false; // pause re-rendering while a select is open / a request runs

    // The token baked into the page at load time goes stale if this tab is
    // left open across a session renewal (or is restored from bfcache/a
    // page cache with an older session's token). Laravel re-issues a fresh
    // XSRF-TOKEN cookie on every response, so read it right before each write.
    function currentCsrfToken() {
        const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
        if (match) return decodeURIComponent(match[1]);
        return '{{ csrf_token() }}';
    }

    // A 419 means the session itself expired: only a fresh page load fixes it.
    function handleCsrfExpired() {
        if (typeof toastr !== 'undefined') toastr.error('انتهت صلاحية الجلسة، سيتم إعادة تحميل الصفحة.');
        setTimeout(function () { window.location.reload(); }, 1200);
    }

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function notify(data) {
        if (typeof toastr === 'undefined' || !data) return;
        data.success ? toastr.success(data.message || '') : toastr.error(data.message || 'حدث خطأ أثناء التنفيذ.');
    }

    function post(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': currentCsrfToken()
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        }).then(function (res) {
            if (res.status === 419) { handleCsrfExpired(); return null; }
            return res.json().catch(function () { return { success: false }; });
        });
    }

    function renderLockState() {
        globalToggle.checked = lockEnabled;
        globalToggle.disabled = !canEdit;
        const text = document.getElementById('lockStateText');
        text.textContent = lockEnabled ? 'مفعّل — كل طالب على أجهزته المعتمدة فقط' : 'موقوف — الدخول مسموح من أي جهاز';
        text.className = 'fw-bold ' + (lockEnabled ? 'text-success' : 'text-warning');
    }

    function lockCell(row) {
        const effective = row.lock_active
            ? '<span class="badge badge-light-success"><i class="bi bi-lock-fill me-1"></i>فعّال</span>'
            : '<span class="badge badge-light-warning"><i class="bi bi-unlock-fill me-1"></i>موقوف</span>';
        const inheritLabel = 'حسب الإعداد العام (' + (lockEnabled ? 'مفعّل' : 'موقوف') + ')';
        const options = [['inherit', inheritLabel], ['on', 'مفعّل دائماً'], ['off', 'موقوف لهذا الطالب']];
        const select = '<select class="form-select form-select-sm form-select-solid student-lock-select" data-id="' + esc(row.id) + '"' +
            (canEdit ? '' : ' disabled') + ' aria-label="قفل الأجهزة لهذا الطالب">' +
            options.map(function (o) {
                return '<option value="' + o[0] + '"' + (row.lock_mode === o[0] ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
            }).join('') + '</select>';
        return '<div class="d-flex flex-column gap-2">' + effective + select + '</div>';
    }

    function renderRows() {
        const term = searchInput.value.trim().toLowerCase();
        const shown = term
            ? rows.filter(function (r) { return (String(r.name || '') + ' ' + String(r.email || '')).toLowerCase().indexOf(term) !== -1; })
            : rows;

        document.getElementById('statShown').textContent = shown.length;

        if (!shown.length) {
            body.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-10">' +
                (term ? 'لا توجد نتائج مطابقة للبحث' : 'لا يوجد طلاب حالياً') + '</td></tr>';
            return;
        }

        body.innerHTML = shown.map(function (row) {
            const status = row.is_online
                ? '<span class="badge badge-light-success d-inline-flex align-items-center gap-1"><span class="ad-dot bg-success"></span>متصل الآن</span>'
                : '<span class="badge badge-light-secondary text-gray-700 d-inline-flex align-items-center gap-1"><span class="ad-dot bg-gray-500"></span>غير متصل</span>';
            let devices = row.is_locked
                ? '<span class="badge badge-light-info">' + Number(row.device_count) + ' / ' + Number(row.max_devices) + ' جهاز</span>'
                : '<span class="text-muted fs-7">— غير مرتبط —</span>';
            if (row.telegram_device) {
                devices += '<div class="fs-8 text-gray-700 mt-1">تيليجرام: ' + esc(row.telegram_device) + '</div>';
            }
            if (row.device_blocked) {
                devices += '<div class="badge badge-light-danger mt-1">موقوف أمنياً</div>';
            }
            const max = '<select class="form-select form-select-sm form-select-solid max-devices-select" data-id="' + esc(row.id) + '"' +
                (canEdit ? '' : ' disabled') + ' aria-label="الحد الأقصى للأجهزة">' +
                MAX_DEVICES_CHOICES.map(function (n) {
                    return '<option value="' + n + '"' + (Number(row.max_devices) === n ? ' selected' : '') + '>' + n + (n === 1 ? ' جهاز' : ' أجهزة') + '</option>';
                }).join('') + '</select>';
            const ip = row.locked_ip ? '<span dir="ltr" class="font-monospace fs-7">' + esc(row.locked_ip) + '</span>' : '<span class="text-muted">-</span>';

            let actions = '';
            if (canEdit && row.is_locked) {
                actions += '<button type="button" class="btn btn-sm btn-light-danger clear-ip-btn" data-id="' + esc(row.id) + '">' +
                    '<i class="bi bi-x-circle me-1"></i>حذف الأجهزة</button>';
            }
            if (canEdit) {
                actions += '<button type="button" class="btn btn-sm btn-light-warning reset-replacements-btn" data-id="' + esc(row.id) + '">' +
                    '<i class="bi bi-arrow-counterclockwise me-1"></i>تصفير الاستبدال (' + Number(row.replacements_used || 0) + '/' + Number(row.replacements_limit || 1) + ')</button>';
            }

            return '<tr>' +
                '<td class="ad-student" data-label="الطالب"><div class="d-flex align-items-center">' +
                    '<div class="symbol symbol-circle symbol-40px overflow-hidden me-3 flex-shrink-0"><img src="' + esc(row.image) + '" alt="" class="w-100" loading="lazy"></div>' +
                    '<div class="d-flex flex-column min-w-0"><span class="fw-bold text-gray-800 ad-name" title="' + esc(row.name) + '">' + esc(row.name) + '</span>' +
                    '<span class="fs-8 text-muted ad-name" dir="ltr" style="text-align:start">' + esc(row.email) + '</span></div>' +
                '</div></td>' +
                '<td data-label="الحالة">' + status + '</td>' +
                '<td data-label="الأجهزة المرتبطة">' + devices + '</td>' +
                '<td data-label="الحد الأقصى">' + max + '</td>' +
                '<td data-label="قفل الأجهزة">' + lockCell(row) + '</td>' +
                '<td data-label="آخر شبكة (IP)">' + ip + '</td>' +
                '<td class="text-muted fs-8" data-label="تاريخ آخر ربط"><span dir="ltr">' + esc(row.locked_device_id_set_at || '-') + '</span></td>' +
                '<td class="text-muted fs-8" data-label="آخر ظهور">' + esc(row.last_seen_at || '-') + '</td>' +
                '<td data-label="إجراءات"><div class="ad-actions">' + (actions || '<span class="text-muted">-</span>') + '</div></td>' +
            '</tr>';
        }).join('');

        if (window.fmaAdminTables) {
            window.fmaAdminTables.labelStackTables(body.closest('table') || document);
        }
    }

    function loadList(force) {
        if (busy && !force) return;
        const onlineOnly = document.getElementById('onlineOnlyToggle').checked;
        fetch(listUrl + '?online_only=' + (onlineOnly ? 1 : 0), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (!data || !data.success) return;
            rows = Array.isArray(data.data) ? data.data : [];
            if (typeof data.lock_enabled === 'boolean') lockEnabled = data.lock_enabled;
            if (typeof data.online_count === 'number') document.getElementById('statOnline').textContent = data.online_count;
            renderLockState();
            renderRows();
            document.getElementById('lastRefreshedAt').textContent = 'آخر تحديث: ' + new Date().toLocaleTimeString('ar-EG');
        })
        .catch(function () {});
    }

    function afterWrite(data) {
        busy = false;
        notify(data);
        loadList(true);
    }

    document.getElementById('onlineOnlyToggle').addEventListener('change', function () { loadList(true); });

    let searchTimer = null;
    searchInput.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(renderRows, 150);
    });

    // Don't let the 15s poll redraw the table under an open dropdown.
    body.addEventListener('focusin', function (e) { if (e.target.matches('select')) busy = true; });
    body.addEventListener('focusout', function (e) { if (e.target.matches('select')) busy = false; });

    globalToggle.addEventListener('change', function () {
        const enabled = globalToggle.checked;
        const apply = function () {
            globalToggle.disabled = true;
            post(lockSettingUrl, { enabled: enabled })
                .then(function (data) {
                    if (data && data.success) lockEnabled = enabled; else globalToggle.checked = lockEnabled;
                    afterWrite(data);
                })
                .catch(function () { globalToggle.checked = lockEnabled; afterWrite(null); });
        };
        if (enabled || typeof Swal === 'undefined') { apply(); return; }
        Swal.fire({
            title: 'إيقاف قفل الأجهزة؟',
            text: 'سيتمكن كل الطلاب (عدا من فُعّل لهم القفل يدوياً) من الدخول ومشاهدة المحتوى من أي جهاز. الأجهزة المسجلة تبقى محفوظة وتعود فعّالة عند إعادة التشغيل.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'نعم، أوقف القفل',
            cancelButtonText: 'إلغاء'
        }).then(function (r) {
            if (r.isConfirmed) apply(); else globalToggle.checked = lockEnabled;
        });
    });

    body.addEventListener('change', function (e) {
        const maxSelect = e.target.closest('.max-devices-select');
        const lockSelect = e.target.closest('.student-lock-select');
        if (!maxSelect && !lockSelect) return;
        const el = maxSelect || lockSelect;
        el.disabled = true;
        busy = true;
        const req = maxSelect
            ? post(maxDevicesUrl, { id: el.dataset.id, max_devices: el.value })
            : post(studentLockUrl, { id: el.dataset.id, mode: el.value });
        req.then(afterWrite).catch(function () { afterWrite(null); });
    });

    body.addEventListener('click', function (e) {
        const resetBtn = e.target.closest('.reset-replacements-btn');
        if (resetBtn) {
            resetBtn.disabled = true;
            busy = true;
            post(resetReplacementsUrl, { id: resetBtn.dataset.id }).then(afterWrite).catch(function () { afterWrite(null); });
            return;
        }

        const btn = e.target.closest('.clear-ip-btn');
        if (!btn) return;
        Swal.fire({
            title: 'تأكيد',
            text: 'سيتم حذف كل الأجهزة المرتبطة بهذا الحساب وتسجيل خروج الطالب فوراً إن كان متصلاً، وسيتمكن من الدخول من أي جهاز جديد. هل تريد المتابعة؟',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء',
            confirmButtonColor: '#d33'
        }).then(function (result) {
            if (!result.isConfirmed) return;
            btn.disabled = true;
            busy = true;
            post(clearIpUrl, { id: btn.dataset.id }).then(afterWrite).catch(function () { afterWrite(null); });
        });
    });

    loadList(true);
    pollTimer = setInterval(loadList, 15000);
    document.addEventListener('visibilitychange', function () {
        clearInterval(pollTimer);
        if (!document.hidden) {
            loadList(true);
            pollTimer = setInterval(loadList, 15000);
        }
    });
})();
</script>
@stop
