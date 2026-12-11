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
                    <i class="bi bi-pencil-square fs-2tx text-info me-4"></i>
                    <div>
                        <h4 class="text-gray-900 fw-bold mb-2">سجل تحديثات بيانات الطلاب</h4>
                        <div class="fs-6 text-gray-700">
                            كل صف هنا طلب/تحديث نفّذه الطالب من بوابة الطالب. يظهر الاسم القديم (أو القيمة السابقة)، ما الذي تغيّر فعلاً، وتاريخ التعديل.
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2 class="fw-bold">طلبات تحديث البيانات</h2>
                        </div>
                        <div class="card-toolbar">
                            <form method="get" class="d-flex flex-wrap gap-2">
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
                                <th>القيمة القديمة</th>
                                <th>ما الذي تغيّر</th>
                                <th>تاريخ التعديل</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($changes as $change)
                                <tr>
                                    <td data-label="الطالب">
                                        <div class="fw-semibold text-gray-800">{{ $change->student?->displayName() ?: '—' }}</div>
                                        <div class="text-muted fs-8">{{ $change->student?->email }}</div>
                                    </td>
                                    <td data-label="القيمة القديمة">
                                        @foreach(($change->old_values ?? []) as $field => $value)
                                            <div class="fs-8 mb-1">
                                                <span class="text-muted">{{ \App\Models\StudentProfileChange::fieldLabel($field) }}:</span>
                                                <span class="text-gray-800">{{ $field === 'image' ? basename((string) $value) : ($value !== '' ? $value : '—') }}</span>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td data-label="ما الذي تغيّر">
                                        @foreach(($change->changed_fields ?? []) as $field)
                                            <div class="mb-2">
                                                <span class="badge badge-light-primary">{{ \App\Models\StudentProfileChange::fieldLabel($field) }}</span>
                                                <div class="fs-8 text-gray-700 mt-1">
                                                    {{ $field === 'image' ? basename((string) ($change->new_values[$field] ?? '')) : ($change->new_values[$field] ?? '—') }}
                                                </div>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td data-label="تاريخ التعديل">
                                        <div class="fs-7" dir="ltr">{{ $change->created_at?->format('Y-m-d H:i') }}</div>
                                        <div class="text-muted fs-8">{{ $change->created_at?->diffForHumans() }}</div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-10">لا توجد تحديثات بعد.</td>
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
