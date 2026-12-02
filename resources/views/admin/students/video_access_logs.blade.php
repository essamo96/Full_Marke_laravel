@extends('admin.layout.mainLayouts.master')
@section('title')
    مشاهدات الفيديو
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">مشاهدات الفيديو</li>
@endsection

@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">
                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2 class="fw-bold">مشاهدات الفيديو</h2>
                        </div>
                        <div class="card-toolbar">
                            <a href="{{ route('students.access-denials') }}" class="btn btn-sm btn-light-danger">حالات الرفض</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="get" class="row g-3 mb-6">
                            <div class="col-md-4">
                                <input type="text" name="student" value="{{ request('student') }}" class="form-control" placeholder="طالب (اسم أو إيميل)">
                            </div>
                            <div class="col-md-4">
                                <input type="text" name="resource" value="{{ request('resource') }}" class="form-control" placeholder="المورد">
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-primary" type="submit">تصفية</button>
                                <a href="{{ route('students.video-access-logs') }}" class="btn btn-light">إعادة</a>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-row-bordered gy-4 gs-4">
                                <thead>
                                <tr class="fw-bold text-gray-700 text-start">
                                    <th>بدء الجلسة</th>
                                    <th>الطالب</th>
                                    <th>المورد</th>
                                    <th>آخر ظهور</th>
                                    <th>تنتهي</th>
                                    <th>الحالة</th>
                                    <th>IP</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($logs as $row)
                                    <tr>
                                        <td class="text-nowrap">{{ $row->created_at?->format('Y-m-d H:i') }}</td>
                                        <td>
                                            {{ $row->student->full_name_ar ?? $row->student->full_name_en ?? '—' }}
                                            <div class="text-muted fs-8">{{ $row->student->email ?? '' }}</div>
                                        </td>
                                        <td>{{ $row->resource->title ?? '—' }}</td>
                                        <td class="text-nowrap">{{ $row->last_seen_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                        <td class="text-nowrap">{{ $row->expires_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                        <td>
                                            @if($row->ended_at)
                                                <span class="badge badge-light-dark">مغلقة</span>
                                            @elseif($row->isExpired())
                                                <span class="badge badge-light-warning">منتهية</span>
                                            @else
                                                <span class="badge badge-light-success">مفتوحة</span>
                                            @endif
                                        </td>
                                        <td class="text-muted fs-8">{{ $row->ip_address }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted py-10">لا توجد مشاهدات بعد.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        {{ $logs->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop
