<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\Group;
use App\Models\Registration;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StudentGroupTransferService
{
    public function __construct(private StudentContentGrantService $grantService)
    {
    }

    /**
     * Move a student registration to another group of the same subject.
     *
     * Payments stay on the same registration, so they follow the new group
     * automatically. Grades and exam submissions for the previous group are
     * reassigned to the destination group. Published exams/content from the
     * previous group remain visible to the student via personal grants.
     */
    public function transfer(Registration $registration, Group $destination): Registration
    {
        if ((int) $destination->subject_id !== (int) $registration->subject_id) {
            throw new InvalidArgumentException('المجموعة المختارة لا تتبع نفس المادة.');
        }

        if ($registration->group_id && (int) $registration->group_id === (int) $destination->id) {
            throw new InvalidArgumentException('الطالب مسجل بالفعل في هذه المجموعة.');
        }

        $oldGroupId = $registration->group_id ? (int) $registration->group_id : null;
        $studentId = (int) $registration->student_id;
        $subjectId = (int) $registration->subject_id;

        return DB::transaction(function () use ($registration, $destination, $oldGroupId, $studentId, $subjectId) {
            if ($oldGroupId) {
                $this->grantService->grantPreviousGroupContentOnTransfer(
                    $studentId,
                    $subjectId,
                    $oldGroupId,
                    (int) $destination->id
                );

                Grade::query()
                    ->where('student_id', $studentId)
                    ->where('group_id', $oldGroupId)
                    ->update(['group_id' => $destination->id]);

                Group::query()
                    ->where('id', $oldGroupId)
                    ->where('current_count', '>', 0)
                    ->decrement('current_count');
            }

            $registration->update(['group_id' => $destination->id]);
            $destination->increment('current_count');

            return $registration->refresh();
        });
    }

    /** Registration statuses that occupy a seat (PaymentService increments current_count on them). */
    private const SEAT_STATUSES = ['partially_paid', 'fully_paid'];

    /**
     * Take a student out of a group without touching the registration itself:
     * payments, amount paid and status stay as they are; the registration just
     * no longer belongs to a group until it is assigned again. Grades keep their
     * group as historical reference. The group's seat counter is released only
     * when this registration actually held a seat.
     */
    public function removeFromGroup(Registration $registration, Group $group): Registration
    {
        if ((int) $registration->group_id !== (int) $group->id) {
            throw new InvalidArgumentException('الطالب غير مسجل في هذه المجموعة.');
        }

        return DB::transaction(function () use ($registration, $group) {
            $locked = Registration::query()->lockForUpdate()->findOrFail($registration->id);
            if ((int) $locked->group_id !== (int) $group->id) {
                throw new InvalidArgumentException('الطالب غير مسجل في هذه المجموعة.');
            }

            $locked->update([
                'group_id' => null,
                // A suspension/deferral was about this group; a later assignment starts clean.
                'group_status' => Registration::GROUP_STATUS_ACTIVE,
            ]);

            if (in_array($locked->status, self::SEAT_STATUSES, true)) {
                Group::query()
                    ->whereKey($group->id)
                    ->where('current_count', '>', 0)
                    ->decrement('current_count');
            }

            return $locked->refresh();
        });
    }
}
