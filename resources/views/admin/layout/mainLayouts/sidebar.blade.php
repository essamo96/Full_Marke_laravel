@php
    $lang = app()->getLocale();
    $sidebarTray = \App\Models\PermissionsGroup::collectTrayItems($sidebar ?? []);
    $profileUpdatesUnread = 0;
    if (auth('admin')->check() && auth('admin')->user()?->can('admin.students_profile_updates.view')) {
        $profileUpdatesUnread = auth('admin')->user()->unreadNotifications
            ->where('type', \App\Notifications\StudentProfileUpdatedNotification::class)
            ->count();
    }
@endphp
<div id="kt_app_sidebar" class="app-sidebar flex-column" data-kt-drawer="true" data-kt-drawer-name="app-sidebar" data-kt-drawer-activate="{default: true, lg: false}" data-kt-drawer-overlay="true" data-kt-drawer-width="265px" data-kt-drawer-direction="start" data-kt-drawer-toggle="#kt_app_sidebar_mobile_toggle">
    <div id="kt_app_sidebar_wrapper" class="app-sidebar-wrapper hover-scroll-y my-4 my-lg-3 flex-grow-1" data-kt-scroll="true" data-kt-scroll-activate="{default: false, lg: true}" data-kt-scroll-height="auto" data-kt-scroll-dependencies="#kt_app_header" data-kt-scroll-wrappers="#kt_app_sidebar_wrapper" data-kt-scroll-offset="5px">
        <div id="kt_app_sidebar_menu" data-kt-menu="true" data-kt-menu-expand="false" class="app-sidebar-menu-primary menu menu-column menu-rounded menu-sub-indention menu-state-bullet-primary px-5 mb-4">
            <div class="menu-item">
                <div class="menu-content pt-2 pb-1">
                    <span class="menu-heading fw-bold text-uppercase fs-8">@lang('app.sidebar_main_menu')</span>
                </div>
            </div>

            @if(isset($sidebar))
                @foreach ($sidebar as $parent_item)
                    @if ($parent_item->isSidebarTrayItem())
                        @continue
                    @endif
                    <?php
                    $parentPermission = 'admin.' . $parent_item->name . '.view';
                    $parentRoute = $parent_item->sidebarRouteName();
                    $parentTitle = $parent_item->{'name_' . $lang} ?? $parent_item->name;
                    $parentColor = $parent_item->color ? 'text-' . $parent_item->color : 'text-primary';
                    $rawIcon = $parent_item->icon ?: 'bi-circle';
                    $baseIconClass = str_starts_with($rawIcon, 'ki-') ? $rawIcon : 'bi ' . $rawIcon;
                    $parentIcon = $baseIconClass . ' fs-2 ' . $parentColor;
                    $parentActive = isset($active_menu) && $active_menu == $parent_item->name;
                    $visibleChildren = ($parent_item->mychild ?? collect())->reject(fn ($child) => $child->isSidebarTrayItem());
                    $hasChildren = $visibleChildren->isNotEmpty();
                    $canSeeParent = auth('admin')->user()?->can($parentPermission);
                    $canSeeAnyChild = $hasChildren && $visibleChildren->contains(function ($child) {
                        $admin = auth('admin')->user();
                        if ($admin?->can('admin.' . $child->name . '.view')) {
                            return true;
                        }

                        return $child->mychild && $child->mychild->contains(
                            fn ($grand) => ! $grand->isSidebarTrayItem() && $admin?->can('admin.' . $grand->name . '.view')
                        );
                    });
                    ?>

                    @if ($canSeeParent || $canSeeAnyChild)
                        @if ($hasChildren)
                            <x-admin.sidebar-menu
                                :title="$parentTitle"
                                :icon="$parentIcon"
                                :active="$parentActive">
                                @foreach ($visibleChildren as $child_item)
                                    <?php
                                    $childPermission = 'admin.' . $child_item->name . '.view';
                                    $childRoute = $child_item->sidebarRouteName();
                                    $childTitle = $child_item->{'name_' . $lang} ?? $child_item->name;
                                    $childActive = isset($active_menu) && $active_menu == $child_item->name;

                                    try {
                                        $childUrl = Route::has($childRoute) ? route($childRoute) : '#';
                                    } catch (\Exception $e) {
                                        \Log::error("Sidebar route generation failed for childRoute {$childRoute}: " . $e->getMessage());
                                        $childUrl = '#';
                                    }

                                    if ($childRoute == 'pending_requests.view') {
                                        $pendingCount = auth('admin')->check() ? auth('admin')->user()->unreadNotifications->where('type', 'App\Notifications\NewStudentRegisteredNotification')->count() : 0;
                                        if($pendingCount > 0) {
                                            $childTitle .= ' <span class="badge badge-danger ms-2" id="sidebar_pending_badge">' . $pendingCount . '</span>';
                                        } else {
                                            $childTitle .= ' <span class="badge badge-danger ms-2 d-none" id="sidebar_pending_badge">0</span>';
                                        }
                                    }

                                    if ($childRoute == 'approvals.view') {
                                        $approvalsCount = auth('admin')->check() ? auth('admin')->user()->unreadNotifications->where('type', 'App\Notifications\NewPaymentSubmittedNotification')->count() : 0;
                                        if($approvalsCount > 0) {
                                            $childTitle .= ' <span class="badge badge-danger ms-2" id="sidebar_approvals_badge">' . $approvalsCount . '</span>';
                                        } else {
                                            $childTitle .= ' <span class="badge badge-danger ms-2 d-none" id="sidebar_approvals_badge">0</span>';
                                        }
                                    }
                                    ?>
                                    @php
                                        $grandItems = ($child_item->mychild ?? collect())->filter(
                                            fn ($grand) => ! $grand->isSidebarTrayItem() && auth('admin')->user()?->can('admin.' . $grand->name . '.view')
                                        );
                                    @endphp
                                    @if ($grandItems->isNotEmpty())
                                        <x-admin.sidebar-menu
                                            :title="$childTitle"
                                            :active="$childActive">
                                            @foreach ($grandItems as $grand_item)
                                                <?php
                                                $grandRoute = $grand_item->sidebarRouteName();
                                                $grandTitle = $grand_item->{'name_' . $lang} ?? $grand_item->name;
                                                $grandActive = isset($active_menu) && $active_menu == $grand_item->name;
                                                try {
                                                    $grandUrl = Route::has($grandRoute) ? route($grandRoute) : '#';
                                                } catch (\Exception $e) {
                                                    $grandUrl = '#';
                                                }
                                                ?>
                                                <x-admin.sidebar-item
                                                    :title="$grandTitle"
                                                    :url="$grandUrl"
                                                    :active="$grandActive" />
                                            @endforeach
                                        </x-admin.sidebar-menu>
                                    @else
                                    @can($childPermission)
                                        <x-admin.sidebar-item
                                            :title="$childTitle"
                                            :url="$childUrl"
                                            :active="$childActive" />
                                    @endcan
                                    @endif
                                @endforeach
                            </x-admin.sidebar-menu>
                        @else
                            <?php
                            try {
                                $parentUrl = Route::has($parentRoute) ? route($parentRoute) : '#';
                            } catch (\Exception $e) {
                                $parentUrl = '#';
                            }
                            ?>
                            <x-admin.sidebar-item
                                :title="$parentTitle"
                                :icon="$parentIcon"
                                :url="$parentUrl"
                                :active="$parentActive" />
                        @endif
                    @endif
                @endforeach
            @endif

            @php
                $visibleTray = $sidebarTray->filter(fn ($item) => auth('admin')->user()?->can('admin.'.$item->name.'.view'));
            @endphp
            @if ($visibleTray->isNotEmpty())
                <div class="menu-item">
                    <div class="menu-content pt-6 pb-1">
                        <span class="menu-heading fw-bold text-uppercase fs-8">@lang('app.sidebar_requests')</span>
                    </div>
                </div>
                @foreach ($visibleTray as $trayItem)
                    <?php
                    $trayRoute = $trayItem->sidebarRouteName();
                    $trayTitle = $trayItem->{'name_' . $lang} ?? $trayItem->name;
                    $trayActive = isset($active_menu) && $active_menu == $trayItem->name;
                    $trayColor = $trayItem->color ? 'text-'.$trayItem->color : 'text-primary';
                    $trayIcon = $trayItem->icon ?: 'bi-bell';
                    $trayIconClass = (str_starts_with($trayIcon, 'ki-') ? $trayIcon : 'bi '.$trayIcon).' fs-2 '.$trayColor;
                    try {
                        $trayUrl = Route::has($trayRoute) ? route($trayRoute) : '#';
                    } catch (\Exception $e) {
                        $trayUrl = '#';
                    }
                    if ($trayItem->name === 'students_profile_updates') {
                        if ($profileUpdatesUnread > 0) {
                            $trayTitle .= ' <span class="badge badge-danger ms-2" id="sidebar_profile_updates_badge">'.$profileUpdatesUnread.'</span>';
                        } else {
                            $trayTitle .= ' <span class="badge badge-danger ms-2 d-none" id="sidebar_profile_updates_badge">0</span>';
                        }
                    }
                    ?>
                    <x-admin.sidebar-item
                        :title="$trayTitle"
                        :icon="$trayIconClass"
                        :url="$trayUrl"
                        :active="$trayActive"
                        :link-id="$trayItem->name === 'students_profile_updates' ? 'sidebar_profile_updates_link' : null" />
                @endforeach
            @endif
        </div>
    </div>
</div>
