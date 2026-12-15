<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StudentRequest;
use App\Mail\AccountStatusMail;
use App\Models\Student;
use App\Models\Branch;
use App\Models\Region;
use App\Models\Guardian;
use App\Models\Group;
use App\Models\Registration;
use App\Models\SiteSetting;
use App\Models\VideoAccessLog;
use App\Notifications\StudentFeeDuesNotification;
use App\Notifications\StudentForceLogoutNotification;
use App\Services\StudentDeviceGuard;
use App\Support\StudentDeviceLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Yajra\DataTables\Facades\DataTables;

class StudentsController extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        self::$data['active_menu'] = 'students';
    }

    public function getIndex()
    {
        $branches = Branch::where('status', 1)->get();
        $regions = Region::where('status', 1)->get();

        return view('admin.students.view', self::$data + compact('branches', 'regions'));
    }

    public function getList(Request $request)
    {
        $query = Student::with(['branch', 'registrations.subject'])->withCount('registrations');

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }
        if ($request->filled('region_id')) {
            $query->where('region_id', $request->region_id);
        }
        if ($request->filled('gender')) {
            $query->where('gender', $request->gender);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('is_child')) {
            $query->where('is_child', $request->is_child);
        }
        if ($request->filled('name')) {
            $search = $request->name;
            $query->where(function($q) use ($search) {
                $q->where('full_name_ar', 'like', "%{$search}%")
                  ->orWhere('full_name_en', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('national_id', 'like', "%{$search}%");
            });
        }

        $datatable = DataTables::of($query);

        $datatable->addColumn('name', function ($row) {
            return $row->displayName();
        });

        $datatable->addColumn('branch', function ($row) {
            return $row->branch ? (app()->getLocale() == 'ar' ? $row->branch->name_ar : $row->branch->name_en) : '-';
        });

        $datatable->editColumn('status', function ($row) {
            return view('admin.students.parts.status', ['student' => $row])->render();
        });

        $datatable->editColumn('registrations_count', function ($row) {
            $count = $row->registrations_count;
            if ($count == 0) return '<span class="badge badge-light-danger">0 تسجيلات</span>';
            
            $subjects = $row->registrations->map(function($reg) {
                return '<span class="badge badge-light-primary mb-1">'.($reg->subject->name ?? '-').'</span>';
            })->implode(' ');

            return '<div class="d-flex flex-column"><span class="fw-bold fs-6 mb-1">' . $count . ' مادة/مجموعة</span><div class="d-flex flex-wrap gap-1">' . $subjects . '</div></div>';
        });

        $datatable->addColumn('actions', function ($row) {
            return view('admin.students.parts.actions', ['student' => $row])->render();
        });

        $datatable->rawColumns(['status', 'actions', 'registrations_count']);
        return $datatable->addIndexColumn()->make(true);
    }

    public function getAdd()
    {
        $branches = Branch::where('status', 1)->get();
        $regions = Region::where('status', 1)->get();
        $guardians = Guardian::where('is_active', 1)->get();

        return view('admin.students.add', self::$data + [
            'info' => null,
            'branches' => $branches,
            'regions' => $regions,
            'guardians' => $guardians,
        ]);
    }

    public function postAdd(StudentRequest $request)
    {
        $data = $request->safe()->except(['image', 'password']) + [
            'password' => Hash::make($request->password),
            'status' => $request->boolean('status', true)
        ];

        $data['image'] = $request->get('image');

        $student = Student::create($data);

        return redirect()->route('students.view')->with('success', __('app.insert_success'));
    }

    public function getEdit(Request $request, $id)
    {
        try {
            $student = Student::findOrFail(Crypt::decrypt($id));
        } catch (\Exception $e) {
            return redirect()->route('students.view')->with('danger', __('app.not_found'));
        }

        $branches = Branch::where('status', 1)->get();
        $regions = Region::where('status', 1)->get();
        $guardians = Guardian::where('is_active', 1)->get();

        return view('admin.students.add', self::$data + [
            'info' => $student,
            'branches' => $branches,
            'regions' => $regions,
            'guardians' => $guardians,
        ]);
    }

    public function postEdit(StudentRequest $request, $id)
    {
        try {
            $student = Student::findOrFail(Crypt::decrypt($id));
        } catch (\Exception $e) {
            return redirect()->route('students.view')->with('danger', __('app.not_found'));
        }

        $data = $request->safe()->except(['image', 'password']) + [
            'status' => $request->boolean('status', true)
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $data['image'] = $request->filled('image') ? $request->get('image') : $student->image;

        $student->update($data);

        return redirect()->route('students.view')->with('success', __('app.update_success'));
    }

    public function postChangePassword(Request $request)
    {
        $request->validate([
            'id' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        try {
            $student = Student::findOrFail(Crypt::decrypt($request->id));
            $student->update([
                'password' => Hash::make($request->password),
            ]);

            return response()->json(['success' => true, 'message' => __('app.update_success')]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => __('app.execution_error')], 422);
        }
    }

    public function getView(Request $request, $id)
    {
        try {
            $student = Student::with(['branch', 'guardian', 'registrations.subject', 'payments'])
                ->findOrFail(Crypt::decrypt($id));
        } catch (\Exception $e) {
            return redirect()->route('students.view')->with('danger', __('app.not_found'));
        }

        return view('admin.students.show', self::$data + ['student' => $student]);
    }

    public function postStatus(Request $request)
    {
        try {
            $student = Student::with('registrations')->findOrFail(Crypt::decrypt($request->id));
            $wasVerified = $student->isEmailVerified();
            $newStatus = ! $student->status;
            $student->update(['status' => $newStatus]);

            // Only notify for verified accounts being suspended/reactivated for fees —
            // a freshly-registered, never-verified account toggling status isn't a fees event.
            if ($wasVerified && $student->email) {
                $totalDue = $student->total_due;
                Mail::to($student->email)->send(new AccountStatusMail($student, ! $newStatus, $totalDue));

                $message = __($newStatus ? 'app.notification_account_reactivated' : 'app.notification_account_suspended', [
                    'amount' => number_format($totalDue, 2),
                ]);
                Notification::send($student, new StudentFeeDuesNotification($student->id, $message));
            }

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['success' => false], 422);
        }
    }

    /**
     * "Delete" archives the student (soft delete): they can no longer sign in
     * and disappear from rosters, while registrations, payments, grades and
     * attendance stay untouched. Restore or permanently delete from the
     * deleted-students list.
     */
    public function postDelete(Request $request)
    {
        try {
            $student = Student::findOrFail(Crypt::decrypt($request->id));
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => __('app.not_found')], 404);
        }

        DB::transaction(function () use ($student) {
            // Close any open stream and sign out an open session on its next request.
            VideoAccessLog::where('student_id', $student->id)
                ->whereNull('ended_at')
                ->update(['ended_at' => now()]);

            $student->forceFill(['force_logout_after' => now()])->saveQuietly();
            $student->delete();
        });

        return response()->json(['success' => true, 'message' => 'تم نقل الطالب إلى قائمة الطلاب المحذوفين، ويمكن استرجاعه في أي وقت.']);
    }

    public function getDeleted()
    {
        return view('admin.students.deleted', self::$data + ['active_menu' => 'students_deleted']);
    }

    public function getDeletedList(Request $request)
    {
        $query = Student::onlyTrashed()
            ->with('branch')
            ->withCount(['registrations', 'payments']);

        if ($request->filled('name')) {
            $search = $request->name;
            $query->where(function ($q) use ($search) {
                $q->where('full_name_ar', 'like', "%{$search}%")
                    ->orWhere('full_name_en', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('national_id', 'like', "%{$search}%");
            });
        }

        return DataTables::of($query)
            ->addColumn('student', fn ($row) => view('admin.students.parts.deleted_name', ['student' => $row])->render())
            ->addColumn('branch', fn ($row) => $row->branch
                ? (app()->getLocale() == 'ar' ? $row->branch->name_ar : $row->branch->name_en)
                : '-')
            ->addColumn('history', fn ($row) => '<span class="badge badge-light-primary me-1">'.$row->registrations_count.' تسجيل</span>'
                .'<span class="badge badge-light-info">'.$row->payments_count.' دفعة</span>')
            ->editColumn('deleted_at', fn ($row) => '<span class="text-muted fs-7" title="'.e($row->deleted_at?->format('Y-m-d H:i')).'">'
                .e($row->deleted_at?->diffForHumans()).'</span>')
            ->addColumn('actions', fn ($row) => view('admin.students.parts.deleted_actions', ['student' => $row])->render())
            ->rawColumns(['student', 'history', 'deleted_at', 'actions'])
            ->addIndexColumn()
            ->make(true);
    }

    public function postRestore(Request $request)
    {
        try {
            $student = Student::onlyTrashed()->findOrFail(Crypt::decrypt($request->id));
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => __('app.not_found')], 404);
        }

        $student->restore();

        return response()->json(['success' => true, 'message' => 'تم استرجاع الطالب، ويمكنه تسجيل الدخول مجدداً.']);
    }

    /**
     * Permanent delete: only for an archived student, inside one transaction.
     * The database cascades registrations, payments, grades, attendance and
     * access logs; seats the student held are released from their groups, and
     * polymorphic rows (notifications, cart) that have no foreign key are
     * removed explicitly. The photo is deleted only after the commit.
     */
    public function postForceDelete(Request $request)
    {
        try {
            $student = Student::onlyTrashed()->findOrFail(Crypt::decrypt($request->id));
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => __('app.not_found')], 404);
        }

        $image = $student->image;

        DB::transaction(function () use ($student) {
            // A paid registration holds a seat (PaymentService increments current_count).
            Registration::where('student_id', $student->id)
                ->whereNotNull('group_id')
                ->whereIn('status', ['partially_paid', 'fully_paid'])
                ->pluck('group_id')
                ->each(fn ($groupId) => Group::whereKey($groupId)->where('current_count', '>', 0)->decrement('current_count'));

            DB::table('notifications')
                ->where('notifiable_type', $student->getMorphClass())
                ->where('notifiable_id', $student->id)
                ->delete();

            DB::table('cart_items')
                ->where('user_type', 'student')
                ->where('user_id', $student->id)
                ->delete();

            $student->forceDelete();
        });

        if ($image && ! str_starts_with($image, 'http')) {
            Storage::disk('public')->delete($image);
        }

        return response()->json(['success' => true, 'message' => 'تم حذف الطالب وجميع بياناته نهائياً.']);
    }

    public function exportExcel()
    {
        $students = Student::with('branch')->get();
        $fileName = 'students_' . date('Y_m_d_H_i_s') . '.xls';
        
        $headers = array(
            "Content-type"        => "application/vnd.ms-excel; charset=utf-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        );
        
        $callback = function() use($students) {
            echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
            echo '<head><meta http-equiv="content-type" content="application/vnd.ms-excel; charset=UTF-8"></head>';
            echo '<body dir="rtl">';
            echo '<table border="1" style="font-family: \'Segoe UI\', Tahoma, Arial, sans-serif; text-align: center; vertical-align: middle; border-collapse: collapse;">';
            echo '<thead>';
            echo '<tr style="height: 45px;">';
            echo '<th style="background-color: #000000; color: #ffffff; font-weight: bold; font-size: 14px; width: 100px; text-align: center; vertical-align: middle;">المسلسل</th>';
            echo '<th style="background-color: #000000; color: #ffffff; font-weight: bold; font-size: 14px; width: 350px; text-align: center; vertical-align: middle;">اسم الطالب كامل</th>';
            echo '<th style="background-color: #000000; color: #ffffff; font-weight: bold; font-size: 14px; width: 200px; text-align: center; vertical-align: middle;">رقم الجوال</th>';
            echo '<th style="background-color: #000000; color: #ffffff; font-weight: bold; font-size: 14px; width: 250px; text-align: center; vertical-align: middle;">الايميل</th>';
            echo '<th style="background-color: #000000; color: #ffffff; font-weight: bold; font-size: 14px; width: 250px; text-align: center; vertical-align: middle;">اسم الفرع</th>';
            echo '</tr>';
            echo '</thead>';
            echo '<tbody>';
            
            $i = 1;
            foreach ($students as $student) {
                echo '<tr style="height: 35px;">';
                echo '<td style="font-size: 13px; text-align: center; vertical-align: middle;">' . $i++ . '</td>';
                echo '<td style="font-size: 13px; text-align: center; vertical-align: middle;">' . e($student->displayName()) . '</td>';
                // Force phone number to be text by styling
                echo '<td style="font-size: 13px; text-align: center; vertical-align: middle; mso-number-format:\'@\';">' . $student->phone . '</td>';
                echo '<td style="font-size: 13px; text-align: center; vertical-align: middle;">' . $student->email . '</td>';
                $branchName = $student->branch ? $student->branch->name_ar : '';
                echo '<td style="font-size: 13px; text-align: center; vertical-align: middle;">' . $branchName . '</td>';
                echo '</tr>';
            }
            
            echo '</tbody>';
            echo '</table>';
            echo '</body>';
            echo '</html>';
        };
        
        return response()->stream($callback, 200, $headers);
    }

    public function getInvoices($id)
    {
        $student = Student::with(['registrations.subject', 'registrations.group'])->findOrFail(Crypt::decrypt($id));
        return view('admin.students.parts.invoices_modal', compact('student'));
    }

    public function getResults($id)
    {
        $student = Student::findOrFail(Crypt::decrypt($id));
        
        $grades = \App\Models\Grade::with(['exam', 'group.subject'])
            ->where('student_id', $student->id)
            ->orderBy('created_at', 'desc')
            ->get();
            
        return view('admin.students.results', self::$data + compact('student', 'grades'));
    }

    /**
     * Live/periodic panel of students who currently have their account open
     * (a heartbeat within the last 5 minutes — see EnforceStudentDeviceLock)
     * plus the device each one is locked to (a persistent per-browser cookie,
     * not the IP — see StudentDeviceLock). locked_ip is shown only as extra
     * info (last known network), it no longer gates login.
     */
    public function getActiveDevices()
    {
        // This page bakes the admin's current CSRF token into the HTML; if a
        // host-level page cache (e.g. LiteSpeed cache, common on shared
        // hosting) ever served that cached copy to a different admin/session,
        // every write on it would fail with a CSRF mismatch. no-store keeps
        // this admin-only, session-specific page out of any such cache.
        return response()
            ->view('admin.students.active_devices', array_merge(self::$data, ['active_menu' => 'students_active_devices']))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function getActiveDevicesList(Request $request)
    {
        $query = Student::whereNotNull('last_seen_at')
            ->orderByDesc('last_seen_at');

        if ($request->boolean('online_only', true)) {
            $query->where('last_seen_at', '>=', now()->subMinutes(5));
        }

        $students = $query
            ->with(['trustedDevices' => function ($q) {
                $q->where('is_active', true)->orderByDesc('id');
            }])
            ->get(['id', 'full_name_ar', 'full_name_en', 'email', 'image', 'locked_ip', 'locked_device_id', 'locked_device_id_set_at', 'last_seen_at', 'max_devices', 'device_replacements_reset_at', 'device_lock', 'device_blocked_at']);

        $guard = app(StudentDeviceGuard::class);
        $data = $students->map(function ($student) use ($guard) {
            $deviceCount = count($student->locked_device_ids);
            $telegramDevice = $student->trustedDevices->first();

            return [
                'id' => Crypt::encrypt($student->id),
                'name' => $student->displayName(),
                'email' => $student->email,
                'image' => $student->image ? asset('storage/' . $student->image) : asset('assets/admin/media/avatars/blank.png'),
                'locked_ip' => $student->locked_ip,
                'is_locked' => $deviceCount > 0 || (bool) $telegramDevice || (bool) $student->device_blocked_at,
                'device_count' => $deviceCount,
                'max_devices' => $student->max_devices,
                'replacements_used' => $guard->replacementsUsed($student),
                'replacements_limit' => (int) config('student_devices.replacements_per_window', 1),
                'locked_device_id_set_at' => $student->locked_device_id_set_at?->format('Y-m-d H:i'),
                'last_seen_at' => $student->last_seen_at?->diffForHumans(),
                'is_online' => $student->is_online,
                'lock_mode' => $student->device_lock === null ? 'inherit' : ($student->device_lock ? 'on' : 'off'),
                'lock_active' => StudentDeviceLock::enabledFor($student),
                'telegram_device' => $telegramDevice?->device_name,
                'device_blocked' => (bool) $student->device_blocked_at,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'lock_enabled' => StudentDeviceLock::globallyEnabled(),
            'online_count' => Student::where('last_seen_at', '>=', now()->subMinutes(5))->count(),
        ]);
    }

    /**
     * "Delete device" — clears the device lock so the student's next login is
     * accepted from whatever device they use (a new phone, browser, etc.),
     * and force-signs-out any session still open on the old device.
     */
    public function postClearIp(Request $request, StudentDeviceGuard $devices)
    {
        $id = $request->input('id', $request->route('id'));

        if (! is_numeric($id)) {
            try {
                $id = Crypt::decrypt($id);
            } catch (\Exception $e) {
                return response()->json([
                    'success' => false,
                    'message' => __('app.execution_error'),
                    'data' => null,
                    'error_code' => 'INVALID_ID',
                ]);
            }
        }

        $student = Student::find($id);
        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => __('app.not_found'),
                'data' => null,
                'error_code' => 'NOT_FOUND',
            ]);
        }

        $devices->closeStreams($student, $student->locked_device_ids);
        app(\App\Services\Telegram\TelegramDeviceService::class)->reset($student, $request, auth('admin')->id());

        $student->update([
            'locked_device_id' => null,
            'locked_device_id_set_at' => null,
            'force_logout_after' => now(),
            'device_blocked_at' => null,
        ]);

        // Instant kick if their tab is open and connected (push); the
        // force_logout_after timestamp above is the guaranteed fallback that
        // catches it on their very next request either way.
        Notification::send($student, new StudentForceLogoutNotification($student->id));

        return response()->json([
            'success' => true,
            'message' => 'تم حذف الجهاز المرتبط بالحساب، يمكن للطالب الآن الدخول من جهاز جديد.',
            'data' => ['student_id' => $student->id],
            'error_code' => null,
        ]);
    }

    /**
     * Raises/lowers how many distinct devices a student may keep locked at
     * once (e.g. 2 for "phone + laptop"). Lowering it below the number of
     * devices already locked does NOT kick any of them out retroactively —
     * it only blocks new devices beyond the existing ones until the admin
     * also clears the device list.
     */
    public function postUpdateMaxDevices(Request $request)
    {
        $request->validate([
            'id' => 'required|string',
            'max_devices' => 'required|integer|min:1|max:5',
        ]);

        try {
            $id = Crypt::decrypt($request->input('id'));
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => __('app.execution_error')]);
        }

        $student = Student::find($id);
        if (!$student) {
            return response()->json(['success' => false, 'message' => __('app.not_found')]);
        }

        $student->update(['max_devices' => $request->integer('max_devices')]);

        return response()->json(['success' => true, 'message' => 'تم تحديث الحد الأقصى لعدد الأجهزة المسموح بها لهذا الطالب.']);
    }

    /** Global device-lock switch (stored in site settings, other options untouched). */
    public function postDeviceLockSetting(Request $request)
    {
        $request->validate(['enabled' => 'required|boolean']);

        $settings = SiteSetting::find(1) ?? new SiteSetting(['id' => 1]);
        $settings->options = array_merge((array) ($settings->options ?? []), [
            StudentDeviceLock::SETTING_KEY => $request->boolean('enabled'),
        ]);
        $settings->save();

        return response()->json([
            'success' => true,
            'message' => $request->boolean('enabled')
                ? 'تم تفعيل قفل الأجهزة: كل طالب يدخل من الأجهزة المعتمدة له فقط.'
                : 'تم إيقاف قفل الأجهزة: يمكن للطلاب الدخول من أي جهاز (الأجهزة المسجلة محفوظة).',
        ]);
    }

    /** Per-student override: inherit the global switch, or force it on / off. */
    public function postStudentDeviceLock(Request $request)
    {
        $request->validate([
            'id' => 'required|string',
            'mode' => 'required|in:inherit,on,off',
        ]);

        try {
            $student = Student::findOrFail(Crypt::decrypt($request->input('id')));
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => __('app.not_found')], 404);
        }

        $student->update([
            'device_lock' => ['inherit' => null, 'on' => true, 'off' => false][$request->input('mode')],
        ]);

        return response()->json(['success' => true, 'message' => 'تم تحديث إعداد قفل الأجهزة لهذا الطالب.']);
    }

    public function postResetReplacements(Request $request, StudentDeviceGuard $devices)
    {
        try {
            $id = Crypt::decrypt($request->input('id'));
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => __('app.execution_error')]);
        }

        $student = Student::find($id);
        if (! $student) {
            return response()->json(['success' => false, 'message' => __('app.not_found')]);
        }

        $devices->resetReplacements($student, $request);

        return response()->json(['success' => true, 'message' => 'تم تصفير عداد استبدال الأجهزة. يمكن للطالب اعتماد جهازاً جديداً ضمن الحد.']);
    }
}
