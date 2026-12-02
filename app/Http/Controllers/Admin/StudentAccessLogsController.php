<?php

namespace App\Http\Controllers\Admin;

use App\Models\StudentAccessDenial;
use App\Models\VideoAccessLog;
use App\Support\StudentAccessError;
use Illuminate\Http\Request;

class StudentAccessLogsController extends AdminController
{
    public function denials(Request $request)
    {
        $query = StudentAccessDenial::query()
            ->with(['student:id,full_name_ar,full_name_en,email', 'resource:id,title,subject_id'])
            ->latest('id');

        if ($request->filled('code')) {
            $query->where('code', $request->string('code'));
        }
        if ($request->filled('student')) {
            $term = '%'.trim((string) $request->input('student')).'%';
            $query->whereHas('student', function ($q) use ($term) {
                $q->where('full_name_ar', 'like', $term)
                    ->orWhere('full_name_en', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }
        if ($request->filled('resource')) {
            $term = '%'.trim((string) $request->input('resource')).'%';
            $query->whereHas('resource', fn ($q) => $q->where('title', 'like', $term));
        }

        $denials = $query->paginate(30)->withQueryString();
        $codes = StudentAccessError::labels();

        return view('admin.students.access_denials', self::$data + [
            'active_menu' => 'students_access_denials',
            'denials' => $denials,
            'codes' => $codes,
        ]);
    }

    public function videoLogs(Request $request)
    {
        $query = VideoAccessLog::query()
            ->with(['student:id,full_name_ar,full_name_en,email', 'resource:id,title,subject_id'])
            ->latest('id');

        if ($request->filled('student')) {
            $term = '%'.trim((string) $request->input('student')).'%';
            $query->whereHas('student', function ($q) use ($term) {
                $q->where('full_name_ar', 'like', $term)
                    ->orWhere('full_name_en', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }
        if ($request->filled('resource')) {
            $term = '%'.trim((string) $request->input('resource')).'%';
            $query->whereHas('resource', fn ($q) => $q->where('title', 'like', $term));
        }

        $logs = $query->paginate(30)->withQueryString();

        return view('admin.students.video_access_logs', self::$data + [
            'active_menu' => 'students_video_logs',
            'logs' => $logs,
        ]);
    }
}
