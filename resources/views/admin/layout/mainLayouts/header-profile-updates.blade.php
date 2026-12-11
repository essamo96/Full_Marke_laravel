@can('admin.students_profile_updates.view')
@php
    $profileUpdateNotes = auth('admin')->check()
        ? auth('admin')->user()->notifications()
            ->where('type', \App\Notifications\StudentProfileUpdatedNotification::class)
            ->latest()
            ->limit(5)
            ->get()
        : collect();
    $profileUpdatesUnread = auth('admin')->check()
        ? auth('admin')->user()->unreadNotifications
            ->where('type', \App\Notifications\StudentProfileUpdatedNotification::class)
            ->count()
        : 0;
@endphp
<div class="app-navbar-item ms-2 ms-lg-4" id="kt_header_profile_updates">
    <div class="btn btn-icon btn-custom btn-color-gray-600 btn-active-color-primary w-35px h-35px w-md-40px h-md-40px position-relative" data-kt-menu-trigger="{default: 'click', lg: 'hover'}" data-kt-menu-attach="parent" data-kt-menu-placement="bottom-end" data-bs-toggle="tooltip" title="@lang('app.students_profile_updates')">
        <i class="ki-outline ki-pencil fs-1"></i>
        <span class="position-absolute top-0 start-100 translate-middle badge badge-circle badge-danger w-15px h-15px ms-n4 mt-3 {{ $profileUpdatesUnread > 0 ? '' : 'd-none' }}" id="header_profile_updates_badge">{{ $profileUpdatesUnread }}</span>
    </div>
    <div class="menu menu-sub menu-sub-dropdown menu-column w-350px w-lg-375px" data-kt-menu="true" id="kt_menu_profile_updates">
        <div class="d-flex flex-column flex-center rounded-top px-9 py-8 bg-light-info">
            <h3 class="fw-semibold mb-2 text-gray-900">@lang('app.students_profile_updates')</h3>
            <span class="badge badge-info py-2 px-3" id="header_profile_updates_text">{{ $profileUpdatesUnread }} @lang('app.new')</span>
        </div>
        <div class="scroll-y mh-325px my-5 px-8" id="header_profile_updates_list">
            @forelse ($profileUpdateNotes as $note)
                <a href="{{ $note->data['url'] ?? route('students.profile-updates') }}" class="d-flex flex-stack py-4 text-gray-800 text-hover-primary">
                    <div class="d-flex align-items-center">
                        <div class="symbol symbol-35px me-4">
                            <img src="{{ $note->data['student_image'] ?? asset('assets/admin/media/avatars/blank.png') }}" alt="" class="rounded-circle" style="width:35px;height:35px;object-fit:cover">
                        </div>
                        <div>
                            <div class="fs-6 fw-bold">{{ $note->data['student_name'] ?? __('app.new_profile_update') }}</div>
                            <div class="text-gray-500 fs-7">{{ $note->data['message'] ?? '' }}</div>
                        </div>
                    </div>
                    <span class="badge badge-light fs-8">{{ $note->created_at?->diffForHumans() }}</span>
                </a>
            @empty
                <div class="text-center px-4 py-8" id="header_profile_updates_empty">
                    <div class="fs-6 text-muted">لا توجد طلبات تحديث جديدة</div>
                </div>
            @endforelse
        </div>
        <div class="py-3 text-center border-top">
            <a href="{{ route('students.profile-updates') }}" class="btn btn-color-gray-600 btn-active-color-primary">
                @lang('app.students_profile_updates')
                <i class="ki-outline ki-arrow-{{ app()->getLocale() === 'ar' ? 'left' : 'right' }} fs-5"></i>
            </a>
        </div>
    </div>
</div>
@endcan
