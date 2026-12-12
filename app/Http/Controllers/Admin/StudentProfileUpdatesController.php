<?php

namespace App\Http\Controllers\Admin;

use App\Models\StudentProfileChange;
use App\Notifications\StudentProfileChangeReviewedNotification;
use App\Notifications\StudentProfileUpdatedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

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

        $status = (string) $request->input('status', StudentProfileChange::STATUS_PENDING);
        $allowed = [
            StudentProfileChange::STATUS_PENDING,
            StudentProfileChange::STATUS_APPROVED,
            StudentProfileChange::STATUS_REJECTED,
            'all',
        ];
        if (! in_array($status, $allowed, true)) {
            $status = StudentProfileChange::STATUS_PENDING;
        }

        $query = StudentProfileChange::query()
            ->with(StudentProfileChange::hasReviewColumns() ? ['student', 'reviewer'] : ['student'])
            ->latest();

        if (StudentProfileChange::hasReviewColumns() && $status !== 'all') {
            $query->where('status', $status);
        }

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
            'status' => $status,
            'pendingCount' => StudentProfileChange::pendingCount(),
        ]);
    }

    public function approve(StudentProfileChange $change): RedirectResponse
    {
        try {
            $change->approve(auth('admin')->user());
        } catch (RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }

        $this->notifyStudent($change->fresh());

        return back()->with('success', __('app.profile_update_approved'));
    }

    public function reject(Request $request, StudentProfileChange $change): RedirectResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'rejection_reason.required' => 'سبب الرفض مطلوب.',
            'rejection_reason.min' => 'سبب الرفض مطلوب.',
        ]);

        try {
            $change->reject(auth('admin')->user(), $data['rejection_reason']);
        } catch (RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }

        $this->notifyStudent($change->fresh());

        return back()->with('success', __('app.profile_update_rejected'));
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
            'unread' => StudentProfileChange::pendingCount(),
            'notifications_unread' => $unreadQuery->count(),
            'latest_id' => (int) StudentProfileChange::query()->max('id'),
            'items' => $items,
        ]);
    }

    private function notifyStudent(StudentProfileChange $change): void
    {
        $student = $change->student;
        if (! $student) {
            return;
        }

        try {
            $student->notify(new StudentProfileChangeReviewedNotification($change));
        } catch (\Throwable $e) {
            logger()->error('Profile review notify failed: '.$e->getMessage());
        }
    }
}
