@extends('admin.layout.mainLayouts.master')
@section('title')
    طلبات تحديث البيانات
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">طلبات تحديث البيانات</li>
@endsection

@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">
                <div class="notice d-flex bg-light-info rounded border-info border border-dashed p-6 mb-6">
                    <i class="bi bi-shield-check fs-2tx text-info me-4"></i>
                    <div>
                        <h4 class="text-gray-900 fw-bold mb-2">مراجعة طلبات تحديث البيانات</h4>
                        <div class="fs-6 text-gray-700">
                            التغيير لا يُطبَّق على ملف الطالب إلا بعد قبولك. عند الرفض يُشترط ذكر السبب ويصل إشعار فوري للطالب.
                        </div>
                    </div>
                </div>

                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if(session('danger'))
                    <div class="alert alert-danger">{{ session('danger') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2 class="fw-bold">طلبات تحديث البيانات</h2>
                            @if($pendingCount > 0)
                                <span class="badge badge-danger ms-3">{{ $pendingCount }} بانتظار المراجعة</span>
                            @endif
                        </div>
                        <div class="card-toolbar">
                            <form method="get" class="d-flex flex-wrap gap-2">
                                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="pending" @selected($status === 'pending')>بانتظار المراجعة</option>
                                    <option value="approved" @selected($status === 'approved')>مقبول</option>
                                    <option value="rejected" @selected($status === 'rejected')>مرفوض</option>
                                    <option value="all" @selected($status === 'all')>الكل</option>
                                </select>
                                <input type="text" name="student" value="{{ request('student') }}" class="form-control form-control-sm" placeholder="طالب (اسم أو إيميل أو جوال)">
                                <button class="btn btn-sm btn-primary" type="submit">تصفية</button>
                                <a href="{{ route('students.profile-updates') }}" class="btn btn-sm btn-light">إعادة</a>
                            </form>
                        </div>
                    </div>
                    <div class="card-body">
                        <table class="table table-row-bordered gy-4 gs-4 fma-stack-table">
                            <thead>
                            <tr class="fw-bold text-gray-700 text-start">
                                <th>الطالب</th>
                                <th>القيمة الحالية</th>
                                <th>المطلوب</th>
                                <th>الحالة</th>
                                <th>تاريخ الطلب</th>
                                <th>إجراء</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($changes as $change)
                                <tr>
                                    <td data-label="الطالب">
                                        <div class="fw-semibold text-gray-800">{{ $change->student?->displayName() ?: '—' }}</div>
                                        <div class="text-muted fs-8">{{ $change->student?->email }}</div>
                                    </td>
                                    <td data-label="القيمة الحالية">
                                        @foreach(($change->old_values ?? []) as $field => $value)
                                            <div class="fs-8 mb-1">
                                                <span class="text-muted">{{ \App\Models\StudentProfileChange::fieldLabel($field) }}:</span>
                                                <span class="text-gray-800">{{ $field === 'image' ? basename((string) $value) : ($value !== '' ? $value : '—') }}</span>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td data-label="المطلوب">
                                        @foreach(($change->changed_fields ?? []) as $field)
                                            <div class="mb-2">
                                                <span class="badge badge-light-primary">{{ \App\Models\StudentProfileChange::fieldLabel($field) }}</span>
                                                <div class="fs-8 text-gray-700 mt-1">
                                                    {{ $field === 'image' ? basename((string) ($change->new_values[$field] ?? '')) : ($change->new_values[$field] ?? '—') }}
                                                </div>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td data-label="الحالة">
                                        @if($change->status === 'pending')
                                            <span class="badge badge-light-warning">بانتظار المراجعة</span>
                                        @elseif($change->status === 'approved')
                                            <span class="badge badge-light-success">مقبول</span>
                                        @else
                                            <span class="badge badge-light-danger">مرفوض</span>
                                            @if($change->rejection_reason)
                                                <div class="fs-8 text-gray-600 mt-1">{{ $change->rejection_reason }}</div>
                                            @endif
                                        @endif
                                        @if($change->reviewer)
                                            <div class="text-muted fs-8 mt-1">{{ $change->reviewer->name }}</div>
                                        @endif
                                    </td>
                                    <td data-label="تاريخ الطلب">
                                        <div class="fs-7" dir="ltr">{{ $change->created_at?->format('Y-m-d H:i') }}</div>
                                        <div class="text-muted fs-8">{{ $change->created_at?->diffForHumans() }}</div>
                                    </td>
                                    <td data-label="إجراء">
                                        @if($change->isPending())
                                            <form method="post" action="{{ route('students.profile-updates.approve', $change) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-light-success mb-1">@lang('app.approve_request')</button>
                                            </form>
                                            <button type="button" class="btn btn-sm btn-light-danger mb-1" data-bs-toggle="modal" data-bs-target="#rejectProfileChange{{ $change->id }}">@lang('app.reject_request')</button>
                                            <div class="modal fade" id="rejectProfileChange{{ $change->id }}" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <form method="post" action="{{ route('students.profile-updates.reject', $change) }}" class="modal-content">
                                                        @csrf
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">رفض الطلب</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <label class="form-label">@lang('app.rejection_reason')</label>
                                                            <textarea name="rejection_reason" class="form-control" rows="3" required minlength="3" placeholder="اكتب سبب الرفض ليصل للطالب"></textarea>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                                                            <button type="submit" class="btn btn-danger">تأكيد الرفض</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-muted fs-8">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-10">لا توجد طلبات في هذا التصفية.</td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                        <div class="mt-6">{{ $changes->links() }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
