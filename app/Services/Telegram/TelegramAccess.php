<?php

namespace App\Services\Telegram;

use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Registration;
use App\Models\Student;
use App\Models\SubjectResource;
use App\Services\StudentContentGate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

class TelegramAccess
{
    /** Registrations that count as paid/active for the bot (stricter than portal listing). */
    public const PAID_STATUSES = ['partially_paid', 'fully_paid'];

    public function __construct(private readonly StudentContentGate $gate) {}

    public function findStudentByIdentifier(string $identifier): ?Student
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        $query = Student::query()->where(function ($q) use ($identifier) {
            $q->where('email', $identifier)
                ->orWhere('phone', $identifier)
                ->orWhere('national_id', $identifier);
        });

        return $query->first();
    }

    public function credentialsMatch(Student $student, string $password): bool
    {
        return Hash::check($password, (string) $student->getAuthPassword());
    }

    public function accountIsUsable(Student $student): ?string
    {
        if ($student->device_blocked_at) {
            return 'هذا الحساب موقوف بسبب محاولات دخول من أجهزة أخرى. تواصل مع الإدارة.';
        }

        if (! $student->status) {
            return 'حسابك موقوف حالياً. تواصل مع الإدارة.';
        }

        if (! $student->isEmailVerified()) {
            return 'يرجى تفعيل البريد الإلكتروني من بوابة الطالب أولاً.';
        }

        return null;
    }

    /**
     * Paid + assigned to at least one non-suspended group.
     */
    public function hasPaidAccess(Student $student): bool
    {
        return $this->paidRegistrations($student)->isNotEmpty();
    }

    public function unpaidMessage(Student $student): string
    {
        $due = (float) $student->total_due;
        $formatted = number_format($due, 2);

        return 'لم يتم تفعيل اشتراكك بعد. يرجى تسديد الرسوم المستحقة'
            .($due > 0 ? ' (المتبقي '.$formatted.')' : '')
            .' ثم أعد المحاولة عبر /start.';
    }

    /**
     * @return Collection<int, Registration>
     */
    public function paidRegistrations(Student $student): Collection
    {
        return $student->registrations()
            ->with(['group.subject'])
            ->whereIn('status', self::PAID_STATUSES)
            ->where(function ($q) {
                $q->whereNull('group_status')
                    ->orWhere('group_status', Registration::GROUP_STATUS_ACTIVE);
            })
            ->whereNotNull('group_id')
            ->get()
            ->filter(fn (Registration $registration) => $registration->group && $registration->group->is_active)
            ->values();
    }

    /**
     * @return Collection<int, Group>
     */
    public function eligibleGroups(Student $student): Collection
    {
        return $this->paidRegistrations($student)
            ->map(fn (Registration $registration) => $registration->group)
            ->filter()
            ->unique('id')
            ->values();
    }

    public function registrationForGroup(Student $student, Group $group): ?Registration
    {
        return $this->paidRegistrations($student)
            ->first(fn (Registration $registration) => (int) $registration->group_id === (int) $group->id);
    }

    /**
     * @return Collection<int, EducationalUnit>
     */
    public function unitsForGroup(Student $student, Group $group): Collection
    {
        $subject = $group->subject;
        if (! $subject) {
            return collect();
        }

        $tree = $this->gate->tree((int) $student->id, $subject, [(int) $group->id]);

        return $tree['units'];
    }

    /**
     * Flattened attachments/lessons inside a unit (lesson resources + direct unit files).
     *
     * @return Collection<int, array{resource: SubjectResource, label: string}>
     */
    public function materialsForUnit(Student $student, Group $group, EducationalUnit $unit): Collection
    {
        $units = $this->unitsForGroup($student, $group);
        $match = $units->first(fn (EducationalUnit $candidate) => (int) $candidate->id === (int) $unit->id);
        if (! $match) {
            return collect();
        }

        $rows = collect();

        foreach ($match->lessons as $lesson) {
            foreach ($lesson->resources as $resource) {
                $rows->push([
                    'resource' => $resource,
                    'label' => $lesson->name.' — '.$resource->title,
                ]);
            }
        }

        foreach ($match->directResources as $resource) {
            $rows->push([
                'resource' => $resource,
                'label' => $resource->title,
            ]);
        }

        return $rows->unique(fn (array $row) => $row['resource']->id)->values();
    }

    public function canAccessResource(Student $student, SubjectResource $resource): bool
    {
        return $this->hasPaidAccess($student)
            && $this->gate->canAccess($resource, (int) $student->id);
    }

    public function watermarkLabel(Student $student): string
    {
        $parts = array_filter([
            $student->full_name_ar ?: $student->full_name_en,
            $student->id ? '#'.$student->id : null,
            $student->phone,
        ]);

        return implode(' · ', $parts);
    }
}
