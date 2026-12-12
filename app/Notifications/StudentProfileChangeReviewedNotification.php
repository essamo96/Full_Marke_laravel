<?php

namespace App\Notifications;

use App\Models\StudentProfileChange;
use Illuminate\Broadcasting\Channel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class StudentProfileChangeReviewedNotification extends Notification implements ShouldBroadcastNow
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
        return (new BroadcastMessage($this->payload()))->onConnection('sync');
    }

    public function broadcastAs(): string
    {
        return 'ProfileChangeReviewedEvent';
    }

    public function broadcastOn(): Channel
    {
        return new Channel('student-notifications.'.$this->change->student_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $approved = $this->change->status === StudentProfileChange::STATUS_APPROVED;
        $reason = trim((string) $this->change->rejection_reason);

        if ($approved) {
            $message = 'قبلت الإدارة تحديث بياناتك وأصبحت ظاهرة في ملفك.';
        } else {
            $message = 'رفضت الإدارة تحديث بياناتك.';
            if ($reason !== '') {
                $message .= ' السبب: '.$reason;
            }
        }

        return [
            'change_id' => $this->change->id,
            'approved' => $approved,
            'reason' => $reason !== '' ? $reason : null,
            'message' => $message,
            'url' => route('student.profile'),
        ];
    }
}
