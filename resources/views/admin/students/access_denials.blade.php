@extends('admin.layout.mainLayouts.master')
@section('title')
    حالات رفض الوصول
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">حالات رفض وصول الطلاب</li>
@endsection

@section('page-content')
    <style>
        .ad-denial-stat { border: 1px dashed var(--bs-gray-300); border-radius: .85rem; padding: 1rem 1.15rem; height: 100%; }
        .ad-denial-stat .ad-stat-value { font-size: 1.55rem; font-weight: 700; line-height: 1.1; }
        .ad-denial-table th, .ad-denial-table td { vertical-align: middle; }
        .ad-denial-table td.ad-msg { max-width: 280px; }
        .ad-denial-table .ad-msg-text {
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .ad-denial-preview dt { width: 7.5rem; color: var(--bs-gray-600); font-weight: 600; font-size: .8rem; }
        .ad-denial-preview dd { font-size: .9rem; margin-bottom: .85rem; }
        .ad-denial-preview .ad-mono { direction: ltr; text-align: left; word-break: break-all; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .78rem; }
        @media (max-width: 575.98px) {
            .ad-denial-filters .btn { width: 100%; }
        }
    </style>

    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">

                <div class="notice d-flex bg-light-danger rounded border-danger border border-dashed p-6 mb-6">
                    <i class="bi bi-shield-x fs-2tx text-danger me-4"></i>
                    <div class="d-flex flex-stack flex-grow-1 flex-wrap flex-md-nowrap">
                        <div class="mb-3 mb-md-0 pe-md-6">
                            <h4 class="text-gray-900 fw-bold mb-2">سجل رفض الوصول للمحتوى المحمي</h4>
                            <div class="fs-6 text-gray-700">
                                كل صف هنا هو محاولة فتح فيديو أو ملف أو رابط رُفضت بـ 403. الشاشة لا تحظر أحداً بنفسها؛
                                هي دفتر أسباب: استثناء، مجموعة موقوفة، جهاز غير معتمد، جلسة تشغيل منتهية، أو رابط منسوخ من موقع آخر.
                                استخدمها للتفريق بين طالب ضاع منه الجهاز وبين مشاركة حساب أو رابط تشغيل.
                            </div>
                            <ul class="fs-7 text-gray-600 mt-3 mb-0 ps-5">
                                <li class="mb-1"><b>E-GATE</b> — بوابة الظهور: غير مسجّل، بانتظار مجموعة، مستثنى، أو المحتوى موقوف.</li>
                                <li class="mb-1"><b>E-DEV</b> — قفل الأجهزة: جهاز غير معرّف أو غير مسموح أو رابط مربوط بجهاز آخر.</li>
                                <li><b>E-SES / E-REF / E-DL</b> — جلسة المشغّل، Referer خارجي، أو تحميل ممنوع.</li>
                            </ul>
                        </div>
                        <button type="button" class="btn btn-light-danger text-nowrap" data-bs-toggle="modal" data-bs-target="#denialHelpModal">
                            مميزات الشاشة
                        </button>
                    </div>
                </div>

                <div class="row g-4 mb-6">
                    <div class="col-6 col-xl-3">
                        <div class="ad-denial-stat bg-body">
                            <div class="text-gray-600 fs-7 fw-semibold mb-2">كل الحالات{{ request()->hasAny(['student','resource','code']) ? ' (بعد التصفية)' : '' }}</div>
                            <div class="ad-stat-value text-gray-900">{{ number_format($stats['total']) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="ad-denial-stat bg-body">
                            <div class="text-gray-600 fs-7 fw-semibold mb-2">بوابة المحتوى</div>
                            <div class="ad-stat-value text-danger">{{ number_format($stats['gate']) }}</div>
                            <div class="text-muted fs-8 mt-1">E-GATE</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="ad-denial-stat bg-body">
                            <div class="text-gray-600 fs-7 fw-semibold mb-2">الأجهزة</div>
                            <div class="ad-stat-value text-warning">{{ number_format($stats['device']) }}</div>
                            <div class="text-muted fs-8 mt-1">E-DEV</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="ad-denial-stat bg-body">
                            <div class="text-gray-600 fs-7 fw-semibold mb-2">تشغيل / تحميل</div>
                            <div class="ad-stat-value text-primary">{{ number_format($stats['play']) }}</div>
                            <div class="text-muted fs-8 mt-1">E-SES · E-REF · E-DL</div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2 class="fw-bold">حالات رفض الوصول</h2>
                        </div>
                        <div class="card-toolbar">
                            @can('admin.students_video_logs.view')
                            <a href="{{ route('students.video-access-logs') }}" class="btn btn-sm btn-light-primary">مشاهدات الفيديو</a>
                            @endcan
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="get" class="row g-3 mb-6 ad-denial-filters align-items-end">
                            <div class="col-md-3">
                                <label class="form-label fs-8 fw-semibold text-gray-600">الطالب</label>
                                <input type="text" name="student" value="{{ request('student') }}" class="form-control form-control-solid" placeholder="اسم أو إيميل">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fs-8 fw-semibold text-gray-600">المورد</label>
                                <input type="text" name="resource" value="{{ request('resource') }}" class="form-control form-control-solid" placeholder="عنوان المورد">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fs-8 fw-semibold text-gray-600">سبب الرفض</label>
                                <select name="code" class="form-select form-select-solid">
                                    <option value="">كل الأكواد</option>
                                    @foreach($codes as $code => $label)
                                        <option value="{{ $code }}" @selected(request('code') === $code)>{{ $code }} — {{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 d-flex flex-wrap gap-2">
                                <button class="btn btn-primary" type="submit">تصفية</button>
                                <a href="{{ route('students.access-denials') }}" class="btn btn-light">إعادة</a>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-row-bordered gy-4 gs-4 ad-denial-table mb-0">
                                <thead>
                                <tr class="fw-bold text-gray-700 text-start fs-7">
                                    <th>الوقت</th>
                                    <th>السبب</th>
                                    <th>الطالب</th>
                                    <th>المورد</th>
                                    <th>الرسالة</th>
                                    <th class="text-end">معاينة</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($denials as $row)
                                    @php
                                        $payload = [
                                            'time' => $row->created_at?->format('Y-m-d H:i:s') ?: '—',
                                            'code' => $row->code,
                                            'label' => $codes[$row->code] ?? $row->code,
                                            'student' => $row->student?->full_name_ar ?: ($row->student?->full_name_en ?: '—'),
                                            'email' => $row->student?->email ?: '',
                                            'resource' => $row->resource?->title ?: '—',
                                            'message' => $row->message ?: '—',
                                            'detail' => $row->detail ?: '',
                                            'path' => $row->path ?: '—',
                                            'ip' => $row->ip_address ?: '—',
                                            'ua' => $row->user_agent ?: '—',
                                        ];
                                    @endphp
                                    <tr>
                                        <td class="text-nowrap fs-8" dir="ltr">{{ $row->created_at?->format('Y-m-d H:i') }}</td>
                                        <td>
                                            <span class="badge badge-light-danger">{{ $row->code }}</span>
                                            <div class="text-muted fs-8 mt-1">{{ $codes[$row->code] ?? '' }}</div>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-gray-800">{{ $row->student?->full_name_ar ?: ($row->student?->full_name_en ?: '—') }}</div>
                                            <div class="text-muted fs-8">{{ $row->student?->email }}</div>
                                        </td>
                                        <td class="fs-7">{{ $row->resource?->title ?: '—' }}</td>
                                        <td class="ad-msg fs-7 text-gray-700">
                                            <span class="ad-msg-text">{{ $row->message }}</span>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button type="button"
                                                    class="btn btn-sm btn-light-primary js-denial-preview"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#denialPreviewModal"
                                                    data-payload="{{ e(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) }}">
                                                معاينة
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-10">لا توجد حالات رفض بعد.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-6">{{ $denials->links() }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="denialPreviewModal" tabindex="-1" aria-hidden="true" aria-labelledby="denialPreviewTitle">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="denialPreviewTitle">تفاصيل حالة الرفض</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body ad-denial-preview">
                    <dl class="row mb-0">
                        <dt class="col-sm-3">الوقت</dt>
                        <dd class="col-sm-9" dir="ltr" id="denialTime">—</dd>
                        <dt class="col-sm-3">الكود</dt>
                        <dd class="col-sm-9"><span class="badge badge-light-danger" id="denialCode"></span> <span class="text-muted fs-7" id="denialLabel"></span></dd>
                        <dt class="col-sm-3">الطالب</dt>
                        <dd class="col-sm-9"><span id="denialStudent"></span><div class="text-muted fs-8" id="denialEmail"></div></dd>
                        <dt class="col-sm-3">المورد</dt>
                        <dd class="col-sm-9" id="denialResource">—</dd>
                        <dt class="col-sm-3">الرسالة</dt>
                        <dd class="col-sm-9" id="denialMessage">—</dd>
                        <dt class="col-sm-3">التفصيل</dt>
                        <dd class="col-sm-9 ad-mono" id="denialDetail">—</dd>
                        <dt class="col-sm-3">المسار</dt>
                        <dd class="col-sm-9 ad-mono" id="denialPath">—</dd>
                        <dt class="col-sm-3">عنوان IP</dt>
                        <dd class="col-sm-9" dir="ltr" id="denialIp">—</dd>
                        <dt class="col-sm-3">المتصفح</dt>
                        <dd class="col-sm-9 ad-mono" id="denialUa">—</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="denialHelpModal" tabindex="-1" aria-hidden="true" aria-labelledby="denialHelpTitle">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="denialHelpTitle">مميزات الشاشة وأهميتها</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body fs-6 text-gray-700">
                    <p class="fw-semibold text-gray-900">لماذا هذه الشاشة؟</p>
                    <p>رفض الوصول يُسجَّل لحظة حدوثه على المسارات المحمية (تشغيل الفيديو، الملف، الرابط، التحميل). الإدارة ترى السبب المستقر بالكود لا رسالة عامة، فتعرف إن كانت المشكلة صلاحية محتوى أم جهاز أم جلسة مشاهدة.</p>
                    <p class="fw-semibold text-gray-900 mt-6">ماذا تغطي؟</p>
                    <ul class="mb-6">
                        <li class="mb-2">تصفية بالطالب أو المورد أو كود الرفض.</li>
                        <li class="mb-2">عدادات سريعة حسب عائلة السبب (بوابة، أجهزة، تشغيل).</li>
                        <li class="mb-2">معاينة كاملة داخل مودال: المسار، IP، المتصفح، والتفصيل التقني دون كسر الجدول.</li>
                        <li>أكواد ثابتة تظهر أيضاً للطالب بجانب الرسالة العربية.</li>
                    </ul>
                    <p class="fw-semibold text-gray-900">كيف تتصرف؟</p>
                    <ul class="mb-0">
                        <li class="mb-2">تكرار <b>E-DEV</b> لنفس الطالب = غالباً مشاركة جهاز أو ضياع الكوكي؛ راجع الأجهزة النشطة.</li>
                        <li class="mb-2"><b>E-GATE-04</b> = استثناء مقصود من وحدة أو درس أو مورد.</li>
                        <li class="mb-2"><b>E-REF-01</b> = محاولة فتح الملف من خارج المنصة.</li>
                        <li>المشاهدات الناجحة ليست هنا؛ راجع شاشة مشاهدات الفيديو.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@stop

@section('js')
<script>
(function () {
    const modal = document.getElementById('denialPreviewModal');
    if (!modal) return;

    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = value || '—';
    }

    modal.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        if (!btn || !btn.getAttribute('data-payload')) return;
        let data = {};
        try { data = JSON.parse(btn.getAttribute('data-payload')); } catch (e) { data = {}; }
        setText('denialTime', data.time);
        setText('denialCode', data.code);
        setText('denialLabel', data.label);
        setText('denialStudent', data.student);
        setText('denialEmail', data.email);
        setText('denialResource', data.resource);
        setText('denialMessage', data.message);
        setText('denialDetail', data.detail);
        setText('denialPath', data.path);
        setText('denialIp', data.ip);
        setText('denialUa', data.ua);
    });
})();
</script>
@endsection
