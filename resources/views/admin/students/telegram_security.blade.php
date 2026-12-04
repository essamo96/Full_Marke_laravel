@extends('admin.layout.mainLayouts.master')
@section('title')
    مراقبة حسابات تيليجرام
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">مراقبة مشاركة حسابات تيليجرام</li>
@endsection

@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">
                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2 class="fw-bold">تنبيهات سلوك حساب تيليجرام</h2>
                        </div>
                        <div class="card-toolbar">
                            <form method="get" class="d-flex gap-2">
                                <select name="level" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="">كل المستويات</option>
                                    <option value="high" @selected(request('level') === 'high')>مرتفع</option>
                                    <option value="medium" @selected(request('level') === 'medium')>متوسط</option>
                                    <option value="low" @selected(request('level') === 'low')>منخفض</option>
                                </select>
                            </form>
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="text-muted fs-7">لا يُحظر الطالب تلقائياً. الدرجة تعتمد على هوية تيليجرام وسلوك الجلسات خلال نافذة قصيرة، وليست على كاش المتصفح.</p>
                        <div class="table-responsive">
                            <table class="table table-row-bordered gy-4 gs-4">
                                <thead>
                                <tr class="fw-bold text-gray-700 text-start">
                                    <th>الطالب</th>
                                    <th>telegram_user_id</th>
                                    <th>الدرجة</th>
                                    <th>المستوى</th>
                                    <th>الأسباب</th>
                                    <th>آخر تعليم</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($accounts as $account)
                                    <tr>
                                        <td>
                                            {{ $account->student?->full_name_ar ?: $account->student?->full_name_en ?: '—' }}
                                            <div class="text-muted fs-8">{{ $account->student?->email }}</div>
                                        </td>
                                        <td dir="ltr">{{ $account->telegram_user_id }}</td>
                                        <td>{{ $account->security_score }}</td>
                                        <td>
                                            @if($account->security_level === 'high')
                                                <span class="badge badge-light-danger">يحتاج مراجعة</span>
                                            @elseif($account->security_level === 'medium')
                                                <span class="badge badge-light-warning">متوسط</span>
                                            @else
                                                <span class="badge badge-light-success">منخفض</span>
                                            @endif
                                            @if($account->security_reviewed_at)
                                                <div class="fs-8 text-muted mt-1">رُوجع {{ $account->security_reviewed_at->diffForHumans() }}</div>
                                            @endif
                                        </td>
                                        <td class="fs-8">{{ implode('، ', $account->security_reasons ?? []) }}</td>
                                        <td class="fs-8">{{ $account->security_flagged_at?->format('Y-m-d H:i') ?: '—' }}</td>
                                        <td>
                                            @if($account->student_id)
                                                <a class="btn btn-sm btn-light-primary" href="{{ route('students.telegram-security.show', Crypt::encrypt($account->student_id)) }}">التفاصيل</a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted py-10">لا توجد تنبيهات حالياً</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        {{ $accounts->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
