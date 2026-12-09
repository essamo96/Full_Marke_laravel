(function (window, $) {
    'use strict';

    function prioritizeColumns(columns) {
        if (!Array.isArray(columns)) {
            return columns;
        }

        return columns.map(function (col, index) {
            if (col.responsivePriority != null) {
                return col;
            }

            var data = String(col.data || col.name || '');
            var next = Object.assign({}, col);

            if (data === 'actions' || data === 'action' || index === 1 || data === 'name' || data === 'student' || data === 'title') {
                next.responsivePriority = 1;
                next.className = ((next.className || '') + ' all').trim();
            } else if (data === 'status') {
                next.responsivePriority = 3;
            } else if (index === 0 || data === 'DT_RowIndex') {
                next.responsivePriority = 50;
            } else {
                next.responsivePriority = 10 + index;
            }

            return next;
        });
    }

    function dataTableDefaults() {
        return {
            responsive: {
                details: {
                    type: 'inline',
                    target: 0
                }
            },
            autoWidth: false,
            scrollX: false,
            stateSaveParams: function (settings, data) {
                if (data.columns) {
                    data.columns.forEach(function (col) {
                        delete col.visible;
                    });
                }
            },
            dom:
                "<'row align-items-center g-3 mb-3'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6'f>>" +
                "<'d-block'tr>" +
                "<'row align-items-center g-3 mt-2'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>"
        };
    }

    function recalcTables() {
        if (!window.jQuery || !$.fn.dataTable) {
            return;
        }

        $($.fn.dataTable.tables()).each(function () {
            var api = $(this).DataTable();
            api.columns.adjust();
            if (api.responsive && typeof api.responsive.recalc === 'function') {
                api.responsive.recalc();
            }
        });
    }

    function labelStackTables(root) {
        var scope = root || document;
        scope.querySelectorAll('table.fma-stack-table').forEach(function (table) {
            var labels = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
                return (th.textContent || '').trim();
            });

            table.querySelectorAll('tbody tr').forEach(function (tr) {
                Array.prototype.forEach.call(tr.children, function (td, index) {
                    if (td.tagName !== 'TD') {
                        return;
                    }
                    if (!td.getAttribute('data-label') && labels[index]) {
                        td.setAttribute('data-label', labels[index]);
                    }
                });
            });
        });
    }

    var resizeTimer = null;
    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(recalcTables, 180);
    });
    window.addEventListener('orientationchange', function () {
        setTimeout(recalcTables, 280);
    });

    function isAjaxDataTable(table) {
        if (table.classList.contains('dataTable') || table.closest('.dataTables_wrapper')) {
            return true;
        }
        var tbody = table.tBodies[0];
        return !!(tbody && tbody.rows.length === 0);
    }

    function bootStackTables() {
        document.querySelectorAll(
            '.card-body table.table, .table-responsive > table.table, table.ad-table, table.ad-denial-table'
        ).forEach(function (table) {
            if (isAjaxDataTable(table) || table.getAttribute('data-stack') === 'false') {
                return;
            }
            table.classList.add('fma-stack-table');
        });
        labelStackTables(document);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootStackTables);
    } else {
        bootStackTables();
    }

    window.fmaAdminTables = {
        prioritizeColumns: prioritizeColumns,
        dataTableDefaults: dataTableDefaults,
        recalc: recalcTables,
        labelStackTables: labelStackTables
    };
})(window, window.jQuery);
