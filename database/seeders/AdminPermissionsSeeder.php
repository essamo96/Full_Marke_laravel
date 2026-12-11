<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\PermissionsGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;

class AdminPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Explicitly define and insert Permissions Groups
        // (the "admin.dashboard.view" permission is generated below via generateCrudPermissions()
        // so it's created with the correct group_id — do not pre-create it here without a group_id,
        // firstOrCreate() would leave it permanently orphaned since it won't backfill group_id later)
        $groups = [
            [
                'name' => 'dashboard',
                'name_ar' => 'الرئيسية',
                'name_en' => 'Dashboard',
                'color' => 'dark',
                'icon' => 'bi-house-fill',
                'sort' => 1,
                'status' => 1,
                'children' => []
            ],
            [
                'name' => 'site_settings',
                'name_ar' => 'إعدادات الموقع',
                'name_en' => 'Site Settings',
                'color' => 'dark',
                'icon' => 'bi-gear-fill',
                'sort' => 1,
                'status' => 1,
                'children' => []
            ],
            [
                'name' => 'outside_settings',
                'name_ar' => 'التحكم بالموقع الخارجي',
                'name_en' => 'Control Out Wibsite',
                'color' => 'dark',
                'icon' => 'bi-wrench',
                'sort' => 29,
                'status' => 1,
                'children' => [
                    [
                        'name' => 'socials',
                        'name_ar' => 'منصات التواصل',
                        'name_en' => 'Socials',
                        'color' => 'dark',
                        'icon' => 'bi-pie-chart',
                        'sort' => 1,
                        'status' => 1,
                    ],
                    [
                        'name' => 'sliders',
                        'name_ar' => 'السلايدر',
                        'name_en' => 'Sliders',
                        'color' => 'dark',
                        'icon' => 'bi-record-fill',
                        'sort' => 2,
                        'status' => 1,
                    ],
                    [
                        'name' => 'testimonials',
                        'name_ar' => 'قالوا عنا',
                        'name_en' => 'Testimonials',
                        'color' => 'dark',
                        'icon' => 'bi-chat-quote-fill',
                        'sort' => 3,
                        'status' => 1,
                    ],
                    [
                        'name' => 'teams',
                        'name_ar' => 'الفريق',
                        'name_en' => 'Teams',
                        'color' => 'dark',
                        'icon' => 'bi-people-fill',
                        'sort' => 4,
                        'status' => 1,
                    ],
                    [
                        'name' => 'faqs',
                        'name_ar' => 'الأسئلة الشائعة',
                        'name_en' => 'FAQs',
                        'color' => 'dark',
                        'icon' => 'bi-question-circle-fill',
                        'sort' => 5,
                        'status' => 1,
                    ],
                    [
                        'name' => 'news',
                        'name_ar' => 'الأخبار',
                        'name_en' => 'News',
                        'color' => 'dark',
                        'icon' => 'bi-newspaper',
                        'sort' => 6,
                        'status' => 1,
                    ],
                    [
                        'name' => 'contacts',
                        'name_ar' => 'إدارة جهات الاتصال',
                        'name_en' => 'Contacts',
                        'color' => 'dark',
                        'icon' => 'bi-envelope-fill',
                        'sort' => 7,
                        'status' => 1,
                    ],
                    [
                        'name' => 'pages',
                        'name_ar' => 'الصفحات الثابتة',
                        'name_en' => 'Static Pages',
                        'color' => 'dark',
                        'icon' => 'bi-file-earmark-text-fill',
                        'sort' => 8,
                        'status' => 1,
                    ]
                ]
            ],
            [
                'name' => 'dashboard_settings',
                'name_ar' => 'اعدادات الموقع',
                'name_en' => 'Dashboard Settings',
                'color' => 'dark',
                'icon' => 'bi-tools',
                'sort' => 30,
                'status' => 1,
                'children' => [
                    [
                        'name' => 'users',
                        'name_ar' => 'المستخدمين',
                        'name_en' => 'Users',
                        'color' => null,
                        'icon' => 'ki-duotone ki-user',
                        'sort' => 1,
                        'status' => 1,
                    ],
                    [
                        'name' => 'permissions_group',
                        'name_ar' => 'القائمة الجانبية',
                        'name_en' => 'Permissions group',
                        'color' => null,
                        'icon' => 'ki-duotone ki-burger-menu-2',
                        'sort' => 2,
                        'status' => 1,
                    ],
                    [
                        'name' => 'permissions',
                        'name_ar' => 'الصلاحيات',
                        'name_en' => 'Permissions',
                        'color' => null,
                        'icon' => 'ki-duotone ki-shield-tick',
                        'sort' => 3,
                        'status' => 1,
                    ],
                    [
                        'name' => 'role',
                        'name_ar' => 'الادوار',
                        'name_en' => 'Role',
                        'color' => null,
                        'icon' => 'ki-duotone ki-key',
                        'sort' => 4,
                        'status' => 1,
                    ],
                ]
            ],
            [
                'name' => 'notifications',
                'name_ar' => 'الاشعارات',
                'name_en' => 'Notifications',
                'color' => 'dark',
                'icon' => 'bi-bell-fill',
                'sort' => 2,
                'status' => 1,
                'children' => [
                    [
                        'name' => 'pending_requests',
                        'name_ar' => 'الطلبات العالقة',
                        'name_en' => 'Pending Requests',
                        'color' => 'dark',
                        'icon' => 'bi-clock-fill',
                        'sort' => 1,
                        'status' => 1,
                    ]
                ]
            ],
            [
                'name' => 'academy_management',
                'name_ar' => 'ادارة الاكاديمية',
                'name_en' => 'Academy Management',
                'color' => 'dark',
                'icon' => 'bi-buildings',
                'sort' => 4,
                'status' => 1,
                'children' => [

                    [
                        'name' => 'regions',
                        'name_ar' => 'المناطق',
                        'name_en' => 'Regions',
                        'color' => 'dark',
                        'icon' => 'bi-geo-alt-fill',
                        'sort' => 2,
                        'status' => 1,
                    ],
                    [
                        'name' => 'branches',
                        'name_ar' => 'الفروع الدراسية',
                        'name_en' => 'Branches',
                        'color' => 'dark',
                        'icon' => 'bi-diagram-3-fill',
                        'sort' => 3,
                        'status' => 1,
                    ],
                    [
                        'name' => 'teachers',
                        'name_ar' => 'المعلمين',
                        'name_en' => 'Teachers',
                        'color' => 'dark',
                        'icon' => 'bi-person-badge-fill',
                        'sort' => 4,
                        'status' => 1,
                    ],
                    [
                        'name' => 'programs',
                        'name_ar' => 'البرامج الأكاديمية',
                        'name_en' => 'Programs',
                        'color' => 'dark',
                        'icon' => 'bi-journal-bookmark-fill',
                        'sort' => 5,
                        'status' => 1,
                    ],
                    [
                        'name' => 'subjects',
                        'name_ar' => 'المواد الدراسية',
                        'name_en' => 'Subjects',
                        'color' => 'dark',
                        'icon' => 'bi-book-fill',
                        'sort' => 6,
                        'status' => 1,
                    ],
                    [
                        'name' => 'groups',
                        'name_ar' => 'المجموعات',
                        'name_en' => 'Groups',
                        'color' => 'dark',
                        'icon' => 'bi-people-fill',
                        'sort' => 7,
                        'status' => 1,
                    ],
                    [
                        'name' => 'students',
                        'name_ar' => 'الطلاب',
                        'name_en' => 'Students',
                        'color' => 'dark',
                        'icon' => 'bi-mortarboard-fill',
                        'sort' => 8,
                        'status' => 1,
                    ],
                    [
                        'name' => 'students_active_devices',
                        'name_ar' => 'الطلاب المتصلون الآن',
                        'name_en' => 'Active Devices',
                        'color' => 'warning',
                        'icon' => 'bi-wifi',
                        'sort' => 9,
                        'status' => 1,
                        'actions' => ['view', 'edit'],
                    ],
                    [
                        'name' => 'students_telegram_security',
                        'name_ar' => 'مراقبة تيليجرام',
                        'name_en' => 'Telegram Security',
                        'color' => 'danger',
                        'icon' => 'bi-shield-exclamation',
                        'sort' => 10,
                        'status' => 1,
                        'actions' => ['view', 'edit'],
                    ],
                    [
                        'name' => 'students_access_denials',
                        'name_ar' => 'حالات رفض الوصول',
                        'name_en' => 'Access Denials',
                        'color' => 'warning',
                        'icon' => 'bi-slash-circle',
                        'sort' => 11,
                        'status' => 1,
                        'actions' => ['view'],
                    ],
                    [
                        'name' => 'students_video_logs',
                        'name_ar' => 'مشاهدات الفيديو',
                        'name_en' => 'Video Views',
                        'color' => 'primary',
                        'icon' => 'bi-play-btn',
                        'sort' => 12,
                        'status' => 1,
                        'actions' => ['view'],
                    ],
                    [
                        'name' => 'students_deleted',
                        'name_ar' => 'الطلاب المحذوفون',
                        'name_en' => 'Deleted Students',
                        'color' => 'dark',
                        'icon' => 'bi-archive',
                        'sort' => 13,
                        'status' => 1,
                        'actions' => ['view'],
                    ],
                    [
                        'name' => 'students_results',
                        'name_ar' => 'نتائج الطلاب',
                        'name_en' => 'Student Results',
                        'color' => 'dark',
                        'icon' => 'bi-clipboard-data',
                        'sort' => 14,
                        'status' => 1,
                        'actions' => ['view'],
                    ],
                    [
                        'name' => 'students_profile_updates',
                        'name_ar' => 'طلبات تحديث البيانات',
                        'name_en' => 'Profile Update Requests',
                        'color' => 'info',
                        'icon' => 'bi-pencil-square',
                        'sort' => 15,
                        'status' => 1,
                        'actions' => ['view'],
                    ],
                ]
            ],
            [
                'name' => 'financial_management',
                'name_ar' => 'الإدارة المالية',
                'name_en' => 'Financial Management',
                'color' => 'dark',
                'icon' => 'bi-cash-coin',
                'sort' => 5,
                'status' => 1,
                'children' => [
                    [
                        'name' => 'registrations',
                        'name_ar' => 'التسجيلات',
                        'name_en' => 'Registrations',
                        'color' => 'dark',
                        'icon' => 'bi-clipboard-check-fill',
                        'sort' => 1,
                        'status' => 1,
                    ],
                    [
                        'name' => 'payments',
                        'name_ar' => 'المدفوعات',
                        'name_en' => 'Payments',
                        'color' => 'dark',
                        'icon' => 'bi-wallet-fill',
                        'sort' => 2,
                        'status' => 1,
                    ],
                    [
                        'name' => 'payment_methods',
                        'name_ar' => 'طرق الدفع',
                        'name_en' => 'Payment Methods',
                        'color' => 'dark',
                        'icon' => 'bi-credit-card-fill',
                        'sort' => 3,
                        'status' => 1,
                    ],
                    [
                        'name' => 'financial_reports',
                        'name_ar' => 'التقارير المالية',
                        'name_en' => 'Financial Reports',
                        'color' => 'dark',
                        'icon' => 'bi-graph-up-arrow',
                        'sort' => 4,
                        'status' => 1,
                    ],
                    [
                        'name' => 'approvals',
                        'name_ar' => 'طلبات الدفع',
                        'name_en' => 'Payment Approvals',
                        'color' => 'dark',
                        'icon' => 'bi-check2-circle',
                        'sort' => 5,
                        'status' => 1,
                    ]
                ]
            ]
        ];

        foreach ($groups as $groupData) {
            $children = $groupData['children'] ?? [];
            unset($groupData['children']);
            $groupData['parent_id'] = 0;

            $parentGroup = PermissionsGroup::updateOrCreate(
                ['name' => $groupData['name']],
                $groupData
            );

            // Generate view permission for parent
            if ($groupData['name'] === 'site_settings') {
                $parentGroup->generateCrudPermissions(['view', 'edit']);
            } else {
                $parentGroup->generateCrudPermissions(['view']);
            }

            foreach ($children as $childData) {
                $actions = $childData['actions'] ?? ['view', 'add', 'edit', 'delete', 'status', 'import', 'export'];
                unset($childData['actions']);
                $childData['parent_id'] = $parentGroup->id;
                $childGroup = PermissionsGroup::updateOrCreate(
                    ['name' => $childData['name']],
                    $childData
                );

                $childGroup->generateCrudPermissions($actions);
            }
        }

        // 3. Sync all permissions to Super Admin role
        $superAdmin = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'admin']);
        $superAdmin->syncPermissions(Permission::where('guard_name', 'admin')->get());

        // 4. Assign Super Admin role to the main admin user (essam@hotmail.com)
        $admin = Admin::updateOrCreate(
            ['email' => 'essam@hotmail.com'],
            ['name' => 'Essam', 'password' => Hash::make('123456789'), 'status' => 1]
        );
        
        if (!$admin->hasRole('Super Admin')) {
            $admin->syncRoles([$superAdmin->name]);
        }

        Cache::forget('spatie.permission.cache');
    }
}
