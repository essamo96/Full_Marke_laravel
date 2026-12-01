<?php

namespace App\Http\Controllers\Admin;

use App\Models\Branch;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\TeacherSchedulePlanner as Planner;
use App\Services\WeeklySchedule;
use Illuminate\Http\Request;

/**
 * Lecture scheduling panel (جدولة المحاضرات): where each teacher is free for a
 * 2-hour lecture, without clashing with the groups they already teach.
 *
 *   free 2h slots = (teacher's available time) − (active group schedules)
 *
 * The JSON endpoint also feeds the side panel of the group add/edit form.
 */
class SchedulingController extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        self::$data['active_menu'] = 'scheduling';
    }

    public function getIndex()
    {
        return view('admin.scheduling.index', self::$data + [
            'branches' => Branch::active()->orderBy('name_ar')->get(),
            'subjects' => Subject::active()->orderBy('name_ar')->get(),
            'teachers' => Teacher::active()->orderBy('name')->get(['id', 'name']),
            'todayKey' => WeeklySchedule::todayKey(),
        ]);
    }

    public function getData(Request $request)
    {
        $filters = $request->validate([
            'branch_id' => 'nullable|string',
            'subject_id' => 'nullable|integer',
            'teacher_id' => 'nullable|integer',
            'ignore_group_id' => 'nullable|integer',
            'assume_unset' => 'nullable|boolean',
        ]);

        $teachers = Teacher::query()
            ->active()
            ->with(['branches:id,name_ar,name_en', 'subjects:id,name_ar,name_en', 'availabilities'])
            ->when(($filters['branch_id'] ?? null) === 'none', fn ($q) => $q->doesntHave('branches'))
            ->when(is_numeric($filters['branch_id'] ?? null), fn ($q) => $q->whereHas('branches', fn ($b) => $b->where('branches.id', $filters['branch_id'])))
            ->when($filters['subject_id'] ?? null, fn ($q, $id) => $q->whereHas('subjects', fn ($s) => $s->where('subjects.id', $id)))
            ->when($filters['teacher_id'] ?? null, fn ($q, $id) => $q->where('id', $id))
            ->orderBy('name')
            ->get();

        $groupsByTeacher = Planner::occupyingGroups($teachers->pluck('id')->all(), $filters['ignore_group_id'] ?? null)
            ->groupBy('teacher_id');

        $assumeUnset = (bool) ($filters['assume_unset'] ?? false);

        $rows = $teachers->map(function (Teacher $teacher) use ($groupsByTeacher, $assumeUnset) {
            $week = Planner::planWeek($teacher->availabilities, $groupsByTeacher->get($teacher->id, collect()), $assumeUnset);

            return [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'photo' => $this->photoUrl($teacher),
                'branches' => $teacher->branches->map->name->values(),
                'subjects' => $teacher->subjects->map->name->values(),
                'has_availability' => $teacher->availabilities->isNotEmpty(),
                'totals' => [
                    'free_minutes' => collect($week)->sum('free_minutes'),
                    'slots' => collect($week)->sum(fn ($d) => count($d['slots'])),
                    'suggested' => collect($week)->sum(fn ($d) => count($d['suggested'])),
                    'lectures' => collect($week)->sum(fn ($d) => count($d['lectures'])),
                ],
                'week' => $week,
            ];
        })->values();

        return response()->json([
            'cells' => Planner::cellTimes(),
            'cell_labels' => array_map([Planner::class, 'label'], Planner::cellTimes()),
            'lecture_cells' => Planner::lectureCells(),
            'day_start' => Planner::DAY_START,
            'day_end' => Planner::DAY_END,
            'days' => collect(Planner::DAYS)->map(fn ($d) => ['key' => $d, 'label' => WeeklySchedule::DAY_LABELS_AR[$d]])->values(),
            'teachers' => $rows,
        ]);
    }

    private function photoUrl(Teacher $teacher): string
    {
        if (! $teacher->photo) {
            return asset('assets/admin/media/avatars/blank.png');
        }

        return str_starts_with($teacher->photo, 'site/') ? asset($teacher->photo) : asset('storage/'.$teacher->photo);
    }
}
