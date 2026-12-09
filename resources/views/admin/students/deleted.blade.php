@extends('admin.layout.mainLayouts.master')
@section('title')
    الطلاب المحذوفون
@stop

@section('breadcrumb')
    <li class="breadcrumb-item text-muted">
        <a href="{{ route('students.view') }}" class="text-muted text-hover-primary">@lang('app.students')</a>
    </li>
    <li class="breadcrumb-item">
        <span class="bullet bg-gray-400 w-5px h-2px"></span>
    </li>
    <li class="breadcrumb-item text-muted">الطلاب المحذوفون</li>
@endsection

@section('page-content')
    @section('toolbar-actions')
        <a href="{{ route('students.view') }}" class="btn btn-flex btn-light-primary h-40px fs-7 fw-bold">
            <i class="bi bi-people"></i> قائمة الطلاب
        </a>
    @endsection
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">
                <div class="alert alert-dismissible bg-light-warning border border-warning border-dashed d-flex flex-column flex-sm-row align-items-sm-center p-5 mb-6">
                    <i class="bi bi-archive fs-2hx text-warning me-4 mb-3 mb-sm-0"></i>
                    <div class="d-flex flex-column">
                        <h5 class="mb-1">طلاب مؤرشفون — بياناتهم محفوظة</h5>
                        <span class="text-gray-700 fs-7">
                            الطالب المحذوف لا يستطيع تسجيل الدخول ولا يظهر في المجموعات، لكن تسجيلاته ومدفوعاته وعلاماته محفوظة.
                            «استرجاع» يعيده كما كان. «حذف نهائي» يمسح الطالب وكل سجلاته المالية والأكاديمية ولا يمكن التراجع عنه.
                        </span>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title w-100 mb-0 row g-3 align-items-end">
                            <div class="col-lg-6 col-md-8 col-12">
                                <label class="form-label fs-6 fw-bold" for="deletedSearch">بحث (بالاسم، الجوال، الايميل، رقم الهوية)</label>
                                <div class="d-flex align-items-center position-relative">
                                    <i class="bi bi-search fs-4 position-absolute ms-5"></i>
                                    <input type="text" id="deletedSearch" class="form-control form-control-solid ps-13" placeholder="ابحث هنا..." autocomplete="off" />
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-4 col-12">
                                <button type="button" class="btn btn-light-danger h-40px fs-7 fw-bold w-100" id="deletedClear">
                                    <i class="bi bi-eraser fs-3"></i> @lang('app.clear')
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body py-4">
                            <table id="deletedStudents" class="table table-striped table-row-bordered align-middle gy-4 gs-7 w-100 dt-responsive" data-stack="false">
                                <thead>
                                    <tr class="fw-semibold fs-6 text-gray-800 fw-bold text-start">
                                        <th>#</th>
                                        <th>@lang('app.name')</th>
                                        <th>الفرع</th>
                                        <th>السجلات المحفوظة</th>
                                        <th>تاريخ الحذف</th>
                                        <th>@lang('app.actions')</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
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
        var csrf = '{{ csrf_token() }}';
        var deletedColumns = [
            { data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-start' },
            { data: 'student', orderable: false, className: 'text-start' },
            { data: 'branch', orderable: false, className: 'text-start' },
            { data: 'history', orderable: false, className: 'text-start' },
            { data: 'deleted_at', orderable: false, className: 'text-start' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-start', responsivePriority: 1 }
        ];
        if (window.fmaAdminTables) {
            deletedColumns = window.fmaAdminTables.prioritizeColumns(deletedColumns);
        }

        var deletedOptions = {
            processing: true,
            serverSide: true,
            ordering: false,
            searching: false,
            ajax: {
                url: '{{ route('students.deleted.list') }}',
                data: function (d) { d.name = $('#deletedSearch').val(); }
            },
            language: { url: "{{ route('datatables.lang', ['locale' => app()->getLocale()]) }}" },
            columns: deletedColumns
        };

        if (window.fmaAdminTables) {
            deletedOptions = $.extend(true, {}, window.fmaAdminTables.dataTableDefaults(), deletedOptions);
        } else {
            deletedOptions.responsive = true;
            deletedOptions.autoWidth = false;
            deletedOptions.scrollX = false;
        }

        var table = $('#deletedStudents').DataTable(deletedOptions);
        table.on('init.dt draw.dt', function () {
            if (window.fmaAdminTables) {
                window.fmaAdminTables.recalc();
            }
        });

        var searchTimer = null;
        $('#deletedSearch').on('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { table.ajax.reload(); }, 300);
        });
        $('#deletedClear').on('click', function () {
            $('#deletedSearch').val('');
            table.ajax.reload();
        });

        function post(url, id) {
            return $.ajax({ url: url, type: 'POST', data: { _token: csrf, id: id } });
        }

        function done(response) {
            toastr[response.success ? 'success' : 'error'](response.message || '');
            table.ajax.reload(null, false);
        }

        function failed(xhr) {
            toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'حدث خطأ أثناء التنفيذ.');
        }

        $(document).on('click', '.restore-student-btn', function () {
            var btn = $(this);
            Swal.fire({
                title: 'استرجاع الطالب',
                text: 'سيعود «' + btn.data('name') + '» إلى قائمة الطلاب ويستطيع تسجيل الدخول مجدداً.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'نعم، استرجاع',
                cancelButtonText: 'إلغاء'
            }).then(function (r) {
                if (!r.isConfirmed) return;
                btn.prop('disabled', true);
                post('{{ route('students.restore') }}', btn.data('id')).done(done).fail(failed).always(function () { btn.prop('disabled', false); });
            });
        });

        $(document).on('click', '.force-delete-student-btn', function () {
            var btn = $(this);
            var name = String(btn.data('name') || '');
            Swal.fire({
                title: 'حذف نهائي',
                html: '<div class="text-start fs-6">' +
                      'سيتم حذف <b class="text-danger"></b> نهائياً مع <b>' + Number(btn.data('registrations')) + '</b> تسجيل و<b>' + Number(btn.data('payments')) + '</b> دفعة وكل العلامات والحضور.<br>' +
                      '<span class="text-danger fw-bold">لا يمكن التراجع عن هذه العملية.</span><br><br>' +
                      'للتأكيد اكتب: <b>حذف نهائي</b></div>',
                icon: 'warning',
                input: 'text',
                inputPlaceholder: 'حذف نهائي',
                showCancelButton: true,
                confirmButtonText: 'احذف نهائياً',
                cancelButtonText: 'إلغاء',
                confirmButtonColor: '#d33',
                didOpen: function (popup) { popup.querySelector('b.text-danger').textContent = name; },
                preConfirm: function (value) {
                    if ((value || '').trim() !== 'حذف نهائي') {
                        Swal.showValidationMessage('اكتب «حذف نهائي» للتأكيد');
                        return false;
                    }
                    return true;
                }
            }).then(function (r) {
                if (!r.isConfirmed) return;
                btn.prop('disabled', true);
                post('{{ route('students.force-delete') }}', btn.data('id')).done(done).fail(failed).always(function () { btn.prop('disabled', false); });
            });
        });
    })();
</script>
@stop
