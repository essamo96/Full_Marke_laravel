<?php

namespace App\Notifications;

use App\Models\StudentProfileChange;
use App\Support\StudentIdentity;
use Illuminate\Broadcasting\Channel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class StudentProfileUpdatedNotification extends Notification implements ShouldBroadcastNow
{
    use Queueable;

    public function __construct(public StudentProfileChange $change)
    {
        $this->change->loadMissing('student');
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload();
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->payload());
    }

    public function broadcastAs(): string
    {
        return 'StudentProfileUpdatedEvent';
    }

    public function broadcastOn(): Channel
    {
        return new Channel('admin-notifications');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $student = $this->change->student;
        $name = $student ? StudentIdentity::displayName($student) : 'طالب';
        $fields = collect($this->change->changed_fields ?? [])
            ->map(fn ($field) => StudentProfileChange::fieldLabel((string) $field))
            ->filter()
            ->values()
            ->all();

        $image = $student && $student->image
            ? asset('storage/'.$student->image)
            : asset('assets/admin/media/avatars/blank.png');

        return [
            'change_id' => $this->change->id,
            'student_id' => $this->change->student_id,
            'student_name' => $name,
            'student_image' => $image,
            'fields' => $fields,
            'message' => $name.' أرسل طلب تحديث: '.(implode('، ', $fields) ?: 'بيانات الملف الشخصي'),
            'url' => route('students.profile-updates'),
        ];
    }
}
