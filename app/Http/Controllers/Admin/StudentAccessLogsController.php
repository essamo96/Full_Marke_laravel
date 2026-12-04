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

        $denials = (clone $query)->paginate(30)->withQueryString();
        $grouped = (clone $query)
            ->reorder()
            ->selectRaw('code, COUNT(*) as c')
            ->groupBy('code')
            ->pluck('c', 'code');
        $codes = StudentAccessError::labels();
        $stats = [
            'total' => (int) $grouped->sum(),
            'gate' => (int) $grouped->filter(fn ($_, $code) => str_starts_with((string) $code, 'E-GATE-'))->sum(),
            'device' => (int) $grouped->filter(fn ($_, $code) => str_starts_with((string) $code, 'E-DEV-'))->sum(),
            'play' => (int) $grouped->filter(fn ($_, $code) => str_starts_with((string) $code, 'E-SES-')
                || str_starts_with((string) $code, 'E-REF-')
                || str_starts_with((string) $code, 'E-DL-'))->sum(),
        ];

        return view('admin.students.access_denials', self::$data + [
            'active_menu' => 'students_access_denials',
            'denials' => $denials,
            'codes' => $codes,
            'stats' => $stats,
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
