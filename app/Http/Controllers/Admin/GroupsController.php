<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\GroupRequest;
use App\Models\Group;
use App\Models\Registration;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\StudentGroupTransferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use Yajra\DataTables\Facades\DataTables;

class GroupsController extends AdminController
{
    protected $path;

    public function __construct()
    {
        parent::__construct();
        self::$data['active_menu'] = 'groups';
        $this->path = 'groups';
    }

    public function getIndex($subjectId = null)
    {
        $subject = $subjectId ? Subject::with('program')->findOrFail(Crypt::decrypt($subjectId)) : null;
        $subjects = Subject::active()->orderBy('name_ar')->get();
        $teachers = Teacher::active()->orderBy('name')->get();
        return view('admin.groups.view', self::$data + [
            'subject' => $subject,
            'program' => $subject ? $subject->program : null,
            'subjects' => $subjects,
            'teachers' => $teachers
        ]);
    }

    public function getList(Request $request, $subjectId = null)
    {
        $subject = $subjectId ? Subject::findOrFail(Crypt::decrypt($subjectId)) : null;
        $search = $request->get('name') ?? $request->get('generalSearch') ?? $request->get('search_value');

        $groups = Group::when($subject, fn($q) => $q->where('subject_id', $subject->id))
            ->when(!$subject && $request->filled('subject_id'), fn($q) => $q->where('subject_id', $request->subject_id))
            ->when($request->filled('teacher_id'), fn($q) => $q->where('teacher_id', $request->teacher_id))
            ->when($request->filled('is_active'), fn($q) => $q->where('is_active', $request->is_active))
            ->when($request->get('start_state') === 'not_started', fn($q) => $q->notStarted())
            ->when($request->get('start_state') === 'started', fn($q) => $q->whereNotNull('start_date'))
            ->with(['teacher', 'subject'])
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest();

        return DataTables::of($groups)
            ->addColumn('name', fn ($group) => view('admin.groups.parts.name', ['group' => $group])->render())
            ->addColumn('teacher', fn ($group) => view('admin.groups.parts.teacher', ['group' => $group])->render())
            ->addColumn('capacity', fn ($group) => view('admin.groups.parts.capacity', ['group' => $group])->render())
            ->addColumn('start', fn ($group) => view('admin.groups.parts.start', ['group' => $group])->render())
            ->addColumn('status', fn ($group) => view('admin.groups.parts.status', ['group' => $group])->render())
            ->addColumn('actions', fn ($group) => view('admin.groups.parts.actions', ['group' => $group, 'subject' => $subject ?? $group->subject])->render())
            ->rawColumns(['name', 'teacher', 'capacity', 'start', 'status', 'actions'])
            ->toJson();
    }

    public function getAdd($subjectId = null)
    {
        $subject = $subjectId ? Subject::with('program')->findOrFail(Crypt::decrypt($subjectId)) : null;
        $subjects = $subject ? collect([$subject]) : Subject::active()->orderBy('name_ar')->get();
        $teachers = $subject ? $subject->teachers()->active()->orderBy('name')->get() : Teacher::active()->orderBy('name')->get();

        return view('admin.groups.add', self::$data + [
            'info' => null,
            'subject' => $subject,
            'subjects' => $subjects,
            'program' => $subject ? $subject->program : null,
            'teachers' => $teachers]);
    }

    public function postAdd(GroupRequest $request, $subjectId = null)
    {
        $subId = $subjectId ? Crypt::decrypt($subjectId) : $request->input('subject_id');
        $subject = Subject::findOrFail($subId);

        $data = $request->validated();

        Group::create($data + [
            'subject_id' => $subject->id,
            'is_active' => $request->boolean('is_active', true)]);

        return redirect()->route('subjects.groups.view', Crypt::encrypt($subject->id))->with('success', __('app.insert_success'));
    }

    public function getEdit(Request $request, $subjectId, $id)
    {
        try {
            $subject = Subject::with('program')->findOrFail(Crypt::decrypt($subjectId));
            $group = Group::findOrFail(Crypt::decrypt($id));
        } catch (\Exception $e) {
            return redirect()->route('subjects.groups.view', Crypt::encrypt($subjectId))->with('danger', __('app.not_found'));
        }

        return view('admin.groups.add', self::$data + [
            'info' => $group,
            'subject' => $subject,
            'program' => $subject->program,
            'teachers' => $subject->teachers()->active()->orderBy('name')->get()]);
    }

    public function postEdit(GroupRequest $request, $subjectId, $id)
    {
        try {
            $subject = Subject::findOrFail(Crypt::decrypt($subjectId));
            $group = Group::findOrFail(Crypt::decrypt($id));
        } catch (\Exception $e) {
            return redirect()->route('subjects.groups.view', Crypt::encrypt($subject->id))->with('danger', __('app.not_found'));
        }

        $data = $request->validated();

        $group->update($data + [
            'is_active' => $request->boolean('is_active', true)]);

        return redirect()->route('subjects.groups.view', Crypt::encrypt($subject->id))->with('success', __('app.update_success'));
    }

    public function postStatus(Request $request)
    {
        try {
            $group = Group::findOrFail(Crypt::decrypt($request->id));
            $group->update(['is_active' => ! $group->is_active]);

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['success' => false], 422);
        }
    }

    public function postDelete(Request $request)
    {
        try {
            $group = Group::findOrFail(Crypt::decrypt($request->id));

            if ($group->registrations()->exists()) {
                return response()->json(['success' => false, 'message' => __('app.execution_error')], 422);
            }

            $group->delete();

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['success' => false], 422);
        }
    }

    public function getStudents($id)
    {
        $group = Group::with('subject')->findOrFail(Crypt::decrypt($id));
        return view('admin.groups.students', self::$data + ['group' => $group]);
    }

    public function getStudentsList(Request $request, $id)
    {
        $group = Group::findOrFail(Crypt::decrypt($id));
        $search = $request->get('name') ?? $request->get('generalSearch') ?? $request->get('search_value');

        $registrations = \App\Models\Registration::with('student')
            ->where('group_id', $group->id)
            ->withActiveStudent()
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            // students have no `name` column (the old filter threw an SQL error on every search)
            ->when($search, fn($q) => $q->whereHas('student', fn($sq) => $sq->where(fn ($w) => $w
                ->where('full_name_ar', 'like', "%{$search}%")
                ->orWhere('full_name_en', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('national_id', 'like', "%{$search}%")
            )))
            ->latest();

        return DataTables::of($registrations)
            ->addColumn('student', fn ($reg) => view('admin.students.parts.name', ['student' => $reg->student])->render())
            ->addColumn('phone', fn ($reg) => $reg->student->phone)
            ->addColumn('status', fn ($reg) => '<span class="badge badge-light-'.($reg->status=='active'?'success':'warning').'">'.__('app.status_'.$reg->status).'</span>')
            ->addColumn('group_status_select', function ($reg) {
                // A simple active/suspended toggle for this screen — the
                // full 3-state control (active/suspended/deferred) still
                // lives on the Registrations screen for finer-grained cases.
                $isActive = $reg->group_status !== Registration::GROUP_STATUS_SUSPENDED;
                $checked = $isActive ? 'checked' : '';
                $label = $isActive ? 'فعال' : 'موقوف';
                $labelColor = $isActive ? 'text-success' : 'text-danger';
                return '<div class="form-check form-switch d-flex align-items-center gap-2">'
                    . '<input class="form-check-input group-status-toggle" type="checkbox" role="switch" data-id="' . $reg->id . '" ' . $checked . '>'
                    . '<span class="fw-bold fs-7 group-status-toggle-label ' . $labelColor . '">' . $label . '</span>'
                    . '</div>';
            })
            ->addColumn('actions', fn ($reg) => view('admin.groups.parts.students_actions', ['registration' => $reg])->render())
            ->rawColumns(['student', 'status', 'group_status_select', 'actions'])
            ->toJson();
    }

    /**
     * Groups the student can be transferred to: every group of the same
     * subject except the one they are currently in.
     */
    public function getTransferOptions($registrationId)
    {
        $registration = Registration::with('group')->findOrFail($this->resolvePlainOrEncryptedId($registrationId));

        $groups = Group::query()
            ->with('teacher:id,name')
            ->where('subject_id', $registration->subject_id)
            ->when($registration->group_id, fn ($q) => $q->where('id', '!=', $registration->group_id))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'teacher_id', 'start_time', 'end_time', 'is_active']);

        return response()->json([
            'success' => true,
            'current_group' => $registration->group->name ?? '-',
            'groups' => $groups->map(fn (Group $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'label' => $this->transferGroupLabel($group),
            ])->values(),
        ]);
    }

    public function postTransferStudent(Request $request, StudentGroupTransferService $transferService)
    {
        $data = $request->validate([
            'registration_id' => 'required|exists:registrations,id',
            'group_id' => 'required|exists:groups,id',
        ]);

        $registration = Registration::findOrFail($data['registration_id']);
        $newGroup = Group::findOrFail($data['group_id']);

        try {
            $transferService->transfer($registration, $newGroup);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'تم نقل الطالب إلى المجموعة الجديدة بنجاح مع ربط الدفعات ونقل العلامات والامتحانات المقدمة.']);
    }

    private function resolvePlainOrEncryptedId(mixed $value): int
    {
        if (is_numeric($value)) {
            return (int) $value;
        }

        try {
            $decrypted = Crypt::decrypt($value);
            if (is_numeric($decrypted)) {
                return (int) $decrypted;
            }
        } catch (\Throwable) {
            try {
                $decrypted = Crypt::decryptString((string) $value);
                if (is_numeric($decrypted)) {
                    return (int) $decrypted;
                }
            } catch (\Throwable) {
            }
        }

        abort(404);
    }

    private function transferGroupLabel(Group $group): string
    {
        $parts = [$group->name];

        if ($group->teacher?->name) {
            $parts[] = $group->teacher->name;
        }

        $time = trim(implode(' - ', array_filter([
            $group->start_time ? substr((string) $group->start_time, 0, 5) : null,
            $group->end_time ? substr((string) $group->end_time, 0, 5) : null,
        ])));

        if ($time !== '') {
            $parts[] = $time;
        }

        $label = implode(' — ', $parts);

        return $group->is_active ? $label : $label . ' (غير فعالة)';
    }

    /**
     * Unassigns the student from this group without touching their payment
     * history — the registration (and everything already paid) stays intact,
     * it just no longer belongs to a specific group until reassigned.
     */
    public function postRemoveFromGroup(Request $request, StudentGroupTransferService $groups)
    {
        $data = $request->validate([
            'registration_id' => 'required|exists:registrations,id',
            'group_id' => 'nullable',
        ]);

        $registration = Registration::findOrFail($data['registration_id']);
        if (! $registration->group_id) {
            return response()->json(['success' => false, 'message' => 'الطالب غير مسجل في أي مجموعة.'], 422);
        }

        // The page sends its (encrypted) group id so a stale tab cannot pull a student
        // out of a different group they were moved to in the meantime.
        $groupId = filled($data['group_id'] ?? null)
            ? $this->resolvePlainOrEncryptedId($data['group_id'])
            : (int) $registration->group_id;

        try {
            $groups->removeFromGroup($registration, Group::findOrFail($groupId));
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'تم حذف الطالب من المجموعة بنجاح. سجل تسجيله ومدفوعاته محفوظ.']);
    }

    public function getDetails($id)
    {
        $group = Group::with(['teacher', 'subject.program'])->findOrFail(Crypt::decrypt($id));
        return view('admin.groups.parts.details', ['group' => $group]);
    }
    public function postGenerateCode(Request $request)
    {
        $request->validate([
            'group_id' => 'required',
            'max_uses' => 'required|integer|min:1',
            'expires_at' => 'required|date',
        ]);

        try {
            $groupId = Crypt::decrypt($request->group_id);
            $group = Group::findOrFail($groupId);

            // Generate a random unique code
            do {
                $code = strtoupper(substr(str_shuffle('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 8));
            } while (\App\Models\GroupJoinCode::where('code', $code)->exists());

            $group->joinCodes()->create([
                'code' => $code,
                'max_uses' => $request->max_uses,
                'expires_at' => \Carbon\Carbon::parse($request->expires_at)->endOfDay(),
            ]);

            return response()->json([
                'success' => true,
                'code' => $code,
                'message' => 'تم إنشاء الكود بنجاح'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء المعالجة'
            ], 500);
        }
    }
}
