<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Services\TeacherSchedulePlanner as Planner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * "My available times" (أوقاتي المتاحة): the teacher marks every half hour of the
 * academy day (10:00 - 18:30) as available or busy; the admin scheduling panel
 * reads it to offer conflict-free 2-hour lecture slots.
 */
class AvailabilityController extends Controller
{
    public function index()
    {
        $teacher = Auth::guard('teacher')->user();

        $plan = Planner::planWeek(
            $teacher->availabilities()->get(),
            Planner::occupyingGroups([$teacher->id])
        );

        return view('teacher.availability.index', [
            'grid' => Planner::gridFromRows($teacher->availabilities()->get()),
            'plan' => $plan,
            'times' => Planner::cellTimes(),
            'days' => Planner::DAYS,
            'updatedAt' => $teacher->availabilities()->max('updated_at'),
        ]);
    }

    public function update(Request $request, Planner $planner)
    {
        $data = $request->validate([
            'grid' => 'required|json',
        ]);

        $grid = json_decode($data['grid'], true);
        $count = Planner::cellCount();

        // day => exactly one true/false per cell; unknown days are rejected,
        // days left out stay "not filled in".
        if (! is_array($grid) || array_diff(array_keys($grid), Planner::DAYS)) {
            throw ValidationException::withMessages(['grid' => 'بيانات الجدول غير صالحة.']);
        }
        foreach ($grid as $cells) {
            if (! is_array($cells) || count($cells) !== $count || array_filter($cells, fn ($c) => ! is_bool($c))) {
                throw ValidationException::withMessages(['grid' => 'بيانات الجدول غير صالحة.']);
            }
        }

        $planner->saveGrid(Auth::guard('teacher')->user(), $grid);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'تم حفظ أوقاتك بنجاح.']);
        }

        return redirect()->route('teacher.availability.index')->with('success', 'تم حفظ أوقاتك بنجاح.');
    }
}
