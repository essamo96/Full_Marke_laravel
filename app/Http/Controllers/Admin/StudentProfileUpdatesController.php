<?php

namespace App\Http\Controllers\Admin;

use App\Models\StudentProfileChange;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentProfileUpdatesController extends AdminController
{
    public function index(Request $request): View
    {
        self::$data['active_menu'] = 'students_profile_updates';

        $query = StudentProfileChange::query()
            ->with('student')
            ->latest();

        $term = trim((string) $request->input('student'));
        if ($term !== '') {
            $query->whereHas('student', function ($q) use ($term) {
                $q->where('full_name_ar', 'like', '%'.$term.'%')
                    ->orWhere('full_name_en', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%')
                    ->orWhere('phone', 'like', '%'.$term.'%');
            });
        }

        $changes = $query->paginate(20)->withQueryString();

        return view('admin.students.profile_updates', self::$data + [
            'changes' => $changes,
        ]);
    }
}
