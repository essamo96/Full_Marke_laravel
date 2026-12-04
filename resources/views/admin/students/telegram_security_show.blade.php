@extends('admin.layout.mainLayouts.master')
@section('title')
    سجل جلسات تيليجرام
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted"><a href="{{ route('students.telegram-security') }}">مراقبة تيليجرام</a></li>
    <li class="breadcrumb-item text-muted">تفاصيل الجلسات</li>
@endsection

@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">
                <div class="card mb-6">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2 class="fw-bold">{{ $account->student?->full_name_ar ?: $account->student?->full_name_en }}</h2>
                        </div>
                        <div class="card-toolbar d-flex gap-2">
                            @can('admin.students.edit')
                                <button type="button" class="btn btn-sm btn-light-success" id="markReviewedBtn">تأكيد المراجعة</button>
                                <button type="button" class="btn btn-sm btn-light-warning" id="resetRiskBtn">تصفير المؤشر</button>
                            @endcan
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            <div class="col-md-4">
                                <div class="text-muted fs-8">telegram_user_id</div>
                                <div dir="ltr">{{ $account->telegram_user_id }}</div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-muted fs-8">الدرجة / المستوى</div>
                                <div>{{ $account->security_score }} — {{ $account->security_level }}</div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-muted fs-8">الملف</div>
                                <div>{{ $account->tg_username ? '@'.$account->tg_username : '—' }} · {{ $account->tg_first_name }} {{ $account->tg_last_name }}</div>
                            </div>
                            <div class="col-12">
                                <div class="text-muted fs-8">الأسباب</div>
                                <div>{{ implode('، ', $account->security_reasons ?? []) ?: 'لا يوجد' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <h3 class="fw-bold">آخر الجلسات</h3>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-row-bordered gy-3 gs-3 fs-8">
                                <thead>
                                <tr class="fw-bold text-gray-700">
                                    <th>الوقت</th>
                                    <th>الحدث</th>
                                    <th>المصدر</th>
                                    <th>العميل</th>
                                    <th>IP</th>
                                    <th>تفاصيل</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($logs as $log)
                                    <tr>
                                        <td dir="ltr">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                        <td>{{ $log->event_type }}</td>
                                        <td>{{ $log->source }}</td>
                                        <td>{{ $log->client_type }}</td>
                                        <td dir="ltr">{{ $log->ip_address ?: '—' }}</td>
                                        <td>{{ is_array($log->meta) ? json_encode($log->meta, JSON_UNESCAPED_UNICODE) : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted">لا توجد جلسات بعد</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('js')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1];
    const id = @json(Crypt::encrypt($account->student_id));
    function post(url) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': decodeURIComponent(csrf || ''),
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
            },
            credentials: 'same-origin',
            body: JSON.stringify({ id: id })
        }).then(function (res) { return res.json(); }).then(function (data) {
            if (data && data.success) { location.reload(); }
            else if (typeof toastr !== 'undefined') { toastr.error((data && data.message) || 'تعذّر التنفيذ'); }
        });
    }
    document.getElementById('markReviewedBtn')?.addEventListener('click', function () {
        post(@json(route('students.telegram-security.mark-reviewed')));
    });
    document.getElementById('resetRiskBtn')?.addEventListener('click', function () {
        post(@json(route('students.telegram-security.reset-risk')));
    });
})();
</script>
@endsection
