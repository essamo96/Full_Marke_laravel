@extends('admin.layout.mainLayouts.master')
@section('title')
    حالات رفض الوصول
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">حالات رفض وصول الطلاب</li>
@endsection

@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">
                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2 class="fw-bold">حالات رفض الوصول</h2>
                        </div>
                        <div class="card-toolbar">
                            <a href="{{ route('students.video-access-logs') }}" class="btn btn-sm btn-light-primary">مشاهدات الفيديو</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="get" class="row g-3 mb-6">
                            <div class="col-md-3">
                                <input type="text" name="student" value="{{ request('student') }}" class="form-control" placeholder="طالب (اسم أو إيميل)">
                            </div>
                            <div class="col-md-3">
                                <input type="text" name="resource" value="{{ request('resource') }}" class="form-control" placeholder="المورد">
                            </div>
                            <div class="col-md-3">
                                <select name="code" class="form-select">
                                    <option value="">كل الأكواد</option>
                                    @foreach($codes as $code => $label)
                                        <option value="{{ $code }}" @selected(request('code') === $code)>{{ $code }} — {{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button class="btn btn-primary" type="submit">تصفية</button>
                                <a href="{{ route('students.access-denials') }}" class="btn btn-light">إعادة</a>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-row-bordered gy-4 gs-4">
                                <thead>
                                <tr class="fw-bold text-gray-700 text-start">
                                    <th>الوقت</th>
                                    <th>الكود</th>
                                    <th>الطالب</th>
                                    <th>المورد</th>
                                    <th>الرسالة</th>
                                    <th>المسار</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($denials as $row)
                                    <tr>
                                        <td class="text-nowrap">{{ $row->created_at?->format('Y-m-d H:i') }}</td>
                                        <td><span class="badge badge-light-danger">{{ $row->code }}</span></td>
                                        <td>
                                            {{ $row->student->full_name_ar ?? $row->student->full_name_en ?? '—' }}
                                            <div class="text-muted fs-8">{{ $row->student->email ?? '' }}</div>
                                        </td>
                                        <td>{{ $row->resource->title ?? '—' }}</td>
                                        <td>{{ $row->message }}</td>
                                        <td class="text-muted fs-8">{{ $row->path }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-10">لا توجد حالات رفض بعد.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        {{ $denials->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop
