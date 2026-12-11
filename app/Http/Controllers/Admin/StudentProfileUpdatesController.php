<?php

namespace App\Http\Controllers\Admin;

use App\Models\StudentProfileChange;
use App\Notifications\StudentProfileUpdatedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentProfileUpdatesController extends AdminController
{
    public function index(Request $request): View
    {
        self::$data['active_menu'] = 'students_profile_updates';

        if (auth('admin')->check()) {
            auth('admin')->user()->unreadNotifications
                ->where('type', StudentProfileUpdatedNotification::class)
                ->markAsRead();
        }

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

    public function pulse(): JsonResponse
    {
        $admin = auth('admin')->user();
        $unreadQuery = $admin->unreadNotifications()
            ->where('type', StudentProfileUpdatedNotification::class);

        $items = $admin->notifications()
            ->where('type', StudentProfileUpdatedNotification::class)
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn ($notification) => [
                'id' => $notification->id,
                'unread' => $notification->read_at === null,
                'student_name' => $notification->data['student_name'] ?? 'طالب',
                'student_image' => $notification->data['student_image'] ?? asset('assets/admin/media/avatars/blank.png'),
                'message' => $notification->data['message'] ?? '',
                'url' => $notification->data['url'] ?? route('students.profile-updates'),
                'time' => $notification->created_at?->diffForHumans(),
            ]);

        return response()->json([
            'unread' => $unreadQuery->count(),
            'latest_id' => (int) StudentProfileChange::query()->max('id'),
            'items' => $items,
        ]);
    }
}
