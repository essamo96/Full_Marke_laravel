@php
    $hasStatusColumn = false;

    if (!empty($columns) && is_array($columns)) {
        foreach ($columns as $col) {
            if ((isset($col['data']) && $col['data'] === 'status') ||
                (isset($col['name']) && $col['name'] === 'status')) {
                $hasStatusColumn = true;
                break;
            }
        }
    }
@endphp

$(document).ready(function() {
    const dataTableLanguageUrl = "{{ route('datatables.lang', ['locale' => app()->getLocale()]) }}";

    var tableSelector = (typeof tableId !== 'undefined' && tableId) ? '#' + tableId : '#kt_table';

    // تهيئة الفلاتر إذا موجودة
    if (typeof filterFields !== 'undefined' && filterFields.length > 0) {
        filterFields.forEach(function(field) {
            if ($(field).is("input[type='date'], .datepicker")) {
                $(field).flatpickr();
            }
        });
    }

    if (window.fmaAdminTables) {
        columns = window.fmaAdminTables.prioritizeColumns(columns);
        $(tableSelector).addClass('dt-responsive');
    }

    var dtOptions = {
        ordering: false,
        processing: true,
        pageLength: 10,
        bLengthChange: true,
        bFilter: false,
        serverSide: true,
        stateSave: true,
        ajax: {
            url: '{{ route($active_menu . '.list') }}',
            data: function(d) {
                if (typeof filterFields !== 'undefined') {
                    filterFields.forEach(function(field) {
                        let key = $(field).attr('name') || $(field).attr('id');
                        d[key] = $(field).val();
                    });
                }
                d.name = $('#generalSearch').val();
                d.companies = $('#companies').val();
            }
        },
        columns: columns,
        language: { url: dataTableLanguageUrl },
        createdRow: function(row) {
            $(row).find('td:eq(1)').addClass('align-middle');
        }
    };

    if (window.fmaAdminTables) {
        dtOptions = $.extend(true, {}, window.fmaAdminTables.dataTableDefaults(), dtOptions);
    } else {
        dtOptions.responsive = true;
        dtOptions.autoWidth = false;
        dtOptions.scrollX = false;
        dtOptions.dom =
            "<'row align-items-center g-3 mb-3'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6'f>>" +
            "<'d-block'tr>" +
            "<'row align-items-center g-3 mt-2'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>";
    }

    table = $(tableSelector).DataTable(dtOptions);

    table.on('init.dt draw.dt', function () {
        if (window.fmaAdminTables) {
            window.fmaAdminTables.recalc();
        }
    });

    if (typeof filterFields !== 'undefined') {
        $(filterFields.join(',')).on('change keyup', function() {
            table.draw();
        });
    }
    $('#generalSearch, #companies').on('input change', function () {
         table.ajax.reload(null, false);
    });

    $(document).on('click', '.reset-filters-btn', function(e) {
        e.preventDefault();
        
        if (typeof filterFields !== 'undefined') {
            filterFields.forEach(function(field) {
                let $el = $(field);
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.val(null).trigger('change.select2');
                } else if ($el.is(':checkbox') || $el.is(':radio')) {
                    $el.prop('checked', false);
                } else {
                    $el.val('');
                }
            });
        }
        $('#generalSearch').val('');
        $('#companies').val('');
        
        table.search('').columns().search('').draw();
        table.ajax.reload(null, false);
    });
    var hasStatusColumn = columns.some(col => col.data === 'status');

    @include('admin.layout.masterLayouts.delete')

        if (hasStatusColumn) {
            @include('admin.layout.masterLayouts.status')
        }

    @include('admin.layout.masterLayouts.delete-status-simple')
});
