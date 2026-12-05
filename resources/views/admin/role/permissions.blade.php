@extends('admin.layout.mainLayouts.master')
@section('title')
    {{ $current_route->{'name_' . app()->getLocale()} }}
@stop

@section('page-content')
    <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
        <div id="kt_app_content" class="app-content flex-column-fluid">
            <div id="kt_app_content_container" class="app-container container-xxl">

                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h2>{{ $current_route->{'name_' . app()->getLocale()} }} — {{ $info->name }}</h2>
                        </div>
                    </div>

                    <div class="card-body py-4">
                        @include('admin.layout.masterLayouts.error')

                        <div class="notice d-flex bg-light-primary rounded border-primary border border-dashed p-5 mb-8">
                            <i class="bi bi-info-circle fs-2 text-primary me-4"></i>
                            <div class="fs-7 text-gray-700">
                                حفظ هذا النموذج يحدّث الدور نفسه لكل المستخدمين المرتبطين به، وليس مستخدماً واحداً.
                                <b>عرض القائمة</b> يظهر العنصر في الشريط الجانبي.
                                صلاحيات الإضافة والتعديل والحذف وتغيير الحالة والاستيراد/التصدير تتحكم بأزرار الشاشة.
                            </div>
                        </div>

                        <form id="kt_modal_add_user_form" class="form" action="" method="POST">
                            {{ csrf_field() }}
                            <input type="hidden" name="permissions_payload" id="permissions_payload" value="">

                            <div class="d-flex align-items-center mb-6">
                                <div class="form-check form-check-custom form-check-primary form-check-solid me-3">
                                    <input class="form-check-input" type="checkbox" id="select_all_permissions">
                                </div>
                                <label class="form-check-label fw-bold" for="select_all_permissions">تحديد كل الصلاحيات</label>
                            </div>

                            <div class="accordion" id="permissionAccordion">
                                @forelse (($permission_tree ?? []) as $group)
                                    @include('admin.role.parts.permission_group', [
                                        'group' => $group,
                                        'rolePermissionIds' => $role_permission_ids ?? [],
                                        'depth' => 0,
                                    ])
                                @empty
                                    @foreach ($permission_group as $group)
                                        @include('admin.role.parts.permission_group', [
                                            'group' => $group,
                                            'rolePermissionIds' => $role_permission_ids ?? array_map('intval', array_column($role_permissions, 'permission_id')),
                                            'depth' => 0,
                                        ])
                                    @endforeach
                                @endforelse
                            </div>

                            <div class="text-center pt-10">
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <span class="indicator-label">@lang('حفظ')</span>
                                </button>
                                <a href="{{ route($active_menu . '.view') }}" class="btn btn-sm btn-light me-3">
                                    @lang('إلغاء الأمر')
                                </a>
                            </div>

                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>
@stop

@section('js')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('kt_modal_add_user_form');
        const payload = document.getElementById('permissions_payload');
        const selectAll = document.getElementById('select_all_permissions');

        function permissionBoxes() {
            return Array.from(document.querySelectorAll('.js-role-permission'));
        }

        document.querySelectorAll('.group-select-all').forEach(function(master) {
            master.addEventListener('change', function() {
                const groupId = this.dataset.group;
                const checked = this.checked;
                document.querySelectorAll('.group-perm-' + groupId).forEach(function(cb) {
                    cb.checked = checked;
                });
            });
        });

        permissionBoxes().forEach(function(cb) {
            cb.addEventListener('change', function() {
                const groupId = this.dataset.group;
                const all = Array.from(document.querySelectorAll('.group-perm-' + groupId));
                const master = document.querySelector('#group_all_' + groupId);
                if (!master) return;
                master.checked = all.length > 0 && all.every(i => i.checked);
            });
        });

        document.querySelectorAll('.group-select-all').forEach(function(master) {
            const groupId = master.dataset.group;
            const all = Array.from(document.querySelectorAll('.group-perm-' + groupId));
            master.checked = all.length > 0 && all.every(i => i.checked);
        });

        if (selectAll) {
            selectAll.addEventListener('change', function() {
                const checked = this.checked;
                permissionBoxes().forEach(function(cb) { cb.checked = checked; });
                document.querySelectorAll('.group-select-all').forEach(function(master) { master.checked = checked; });
            });
        }

        form.addEventListener('submit', function() {
            payload.value = JSON.stringify(permissionBoxes().filter(cb => cb.checked).map(cb => Number(cb.value)));
        });
    });
</script>
@stop
