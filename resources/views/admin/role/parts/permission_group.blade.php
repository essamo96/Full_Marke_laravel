@php
    $lang = app()->getLocale();
    $title = $group->{'name_'.$lang} ?? $group->name;
    $rolePermissionIds = $rolePermissionIds ?? [];
    $children = $group->mychild ?? collect();
    $depth = $depth ?? 0;
    $actionLabels = [
        'view' => 'عرض القائمة',
        'add' => 'إضافة',
        'edit' => 'تعديل',
        'delete' => 'حذف',
        'status' => 'تغيير الحالة',
        'import' => 'استيراد Excel',
        'export' => 'تصدير Excel',
        'permissions' => 'الصلاحيات',
        'manage' => 'إدارة',
        'change_password' => 'تغيير كلمة المرور',
    ];
@endphp

<div class="{{ $depth === 0 ? 'accordion-item mb-4' : 'border border-dashed rounded p-4 mb-4 bg-light' }}" data-permission-group="{{ $group->id }}">
    @if ($depth === 0)
        <h2 class="accordion-header" id="heading_{{ $group->id }}">
            <button class="accordion-button fs-4 fw-bold px-5 py-4 collapsed" type="button"
                data-bs-toggle="collapse" data-bs-target="#collapse_{{ $group->id }}"
                aria-expanded="false" aria-controls="collapse_{{ $group->id }}">
                <i class="{{ $group->icon ?? 'bi bi-diagram-3' }} fs-2 text-{{ $group->color ?? 'dark' }} me-3"></i>
                {{ $title }}
            </button>
        </h2>
        <div id="collapse_{{ $group->id }}" class="accordion-collapse collapse" aria-labelledby="heading_{{ $group->id }}">
            <div class="accordion-body p-5">
    @else
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="fw-bold fs-6">
                <i class="{{ $group->icon ?? 'bi-circle' }} text-{{ $group->color ?? 'dark' }} me-2"></i>
                {{ $title }}
            </div>
        </div>
    @endif

                <div class="d-flex align-items-center mb-4">
                    <div class="form-check form-check-custom form-check-{{ $group->color ?? 'warning' }} form-check-solid me-3">
                        <input class="form-check-input group-select-all" type="checkbox"
                            id="group_all_{{ $group->id }}" data-group="{{ $group->id }}">
                    </div>
                    <label class="form-check-label fw-bold" for="group_all_{{ $group->id }}">
                        تحديد الكل ({{ $group->permissions->count() }} صلاحية)
                    </label>
                </div>

                <div class="row">
                    @foreach ($group->permissions as $perm)
                        @php
                            $action = last(explode('.', $perm->name));
                            $isView = $action === 'view';
                        @endphp
                        <div class="col-md-4 col-sm-6 mb-3">
                            <div class="form-check form-check-custom form-check-{{ $isView ? 'primary' : ($group->color ?? 'dark') }} form-check-solid">
                                <input class="form-check-input group-perm-{{ $group->id }} js-role-permission"
                                    type="checkbox" name="permissions[]"
                                    id="perm_{{ $perm->id }}"
                                    value="{{ $perm->id }}"
                                    data-group="{{ $group->id }}"
                                    {{ in_array((int) $perm->id, $rolePermissionIds, true) ? 'checked' : '' }}>
                                <label class="form-check-label" for="perm_{{ $perm->id }}">
                                    {{ $title }}
                                    — {{ $actionLabels[$action] ?? $action }}
                                    @if ($isView)
                                        <span class="badge badge-light-primary ms-1">القائمة الجانبية</span>
                                    @endif
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>

                @foreach ($children as $child)
                    @include('admin.role.parts.permission_group', [
                        'group' => $child,
                        'rolePermissionIds' => $rolePermissionIds,
                        'depth' => $depth + 1,
                    ])
                @endforeach

    @if ($depth === 0)
            </div>
        </div>
    @endif
</div>
