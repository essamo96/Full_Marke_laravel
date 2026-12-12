<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Student;
use App\Models\StudentProfileChange;
use App\Notifications\StudentProfileChangeReviewedNotification;
use App\Notifications\StudentProfileUpdatedNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StudentProfileUpdateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_profile_update_strips_phone_spaces_and_records_the_change(): void
    {
        $student = $this->verifiedStudent([
            'full_name_ar' => 'عاصم ناصر غبن',
            'full_name_en' => 'Asem Naser Ghaben',
            'phone' => '0597000001',
            'email' => 'asem-profile-'.uniqid().'@example.test',
        ]);

        $this->actingAs($student, 'student')
            ->from(route('student.profile'))
            ->post(route('student.profile.update'), [
                'full_name_ar' => 'عاصم ناصر القاضي',
                'full_name_en' => 'Asem Naser Alqadi',
                'email' => $student->email,
                'phone' => '059 700 0002',
                'address' => 'Gaza',
            ])
            ->assertRedirect(route('student.profile'))
            ->assertSessionHas('success', __('app.profile_update_submitted'));

        $student->refresh();
        $this->assertSame('0597000001', $student->phone);
        $this->assertSame('عاصم ناصر غبن', $student->full_name_ar);

        $change = StudentProfileChange::query()->where('student_id', $student->id)->latest('id')->first();
        $this->assertNotNull($change);
        $this->assertTrue($change->isPending());
        $this->assertEqualsCanonicalizing(['full_name_ar', 'full_name_en', 'phone', 'address'], $change->changed_fields);
        $this->assertSame('عاصم ناصر غبن', $change->old_values['full_name_ar']);
        $this->assertSame('عاصم ناصر القاضي', $change->new_values['full_name_ar']);
        $this->assertSame('0597000001', $change->old_values['phone']);
        $this->assertSame('0597000002', $change->new_values['phone']);

        $this->actingAs($student, 'student')
            ->get(route('student.profile'))
            ->assertOk()
            ->assertSee(__('app.profile_change_pending_notice'), false)
            ->assertSee('عاصم ناصر القاضي', false);
    }

    public function test_profile_update_rejects_a_phone_already_used_by_another_student(): void
    {
        $other = $this->verifiedStudent(['phone' => '0597111222']);
        $student = $this->verifiedStudent(['phone' => '0597333444']);

        $this->actingAs($student, 'student')
            ->from(route('student.profile'))
            ->post(route('student.profile.update'), [
                'full_name_ar' => $student->full_name_ar,
                'full_name_en' => $student->full_name_en,
                'email' => $student->email,
                'phone' => '0597 111 222',
                'address' => $student->address,
            ])
            ->assertRedirect(route('student.profile'))
            ->assertSessionHasErrors('phone');

        $this->assertSame('0597333444', $student->fresh()->phone);
        $this->assertSame(0, StudentProfileChange::query()->where('student_id', $student->id)->count());
        $this->assertSame('0597111222', $other->fresh()->phone);
    }

    public function test_profile_update_rejects_an_email_already_used_by_another_student(): void
    {
        $other = $this->verifiedStudent(['email' => 'taken-'.uniqid().'@example.test']);
        $student = $this->verifiedStudent();

        $this->actingAs($student, 'student')
            ->from(route('student.profile'))
            ->post(route('student.profile.update'), [
                'full_name_ar' => $student->full_name_ar,
                'full_name_en' => $student->full_name_en,
                'email' => strtoupper($other->email),
                'phone' => $student->phone,
                'address' => $student->address,
            ])
            ->assertRedirect(route('student.profile'))
            ->assertSessionHasErrors('email');

        $this->assertSame($student->email, $student->fresh()->email);
    }

    public function test_check_unique_endpoint_flags_taken_phone_and_email_before_submit(): void
    {
        $other = $this->verifiedStudent([
            'phone' => '0597555666',
            'email' => 'unique-check-'.uniqid().'@example.test',
        ]);
        $student = $this->verifiedStudent();

        $this->actingAs($student, 'student')
            ->postJson(route('student.profile.check-unique'), [
                'phone' => '0597 555 666',
                'email' => $other->email,
            ])
            ->assertOk()
            ->assertJsonPath('phone.available', false)
            ->assertJsonPath('email.available', false);

        $this->actingAs($student, 'student')
            ->postJson(route('student.profile.check-unique'), [
                'phone' => $student->phone,
                'email' => $student->email,
            ])
            ->assertOk()
            ->assertJsonPath('phone.available', true)
            ->assertJsonPath('email.available', true);
    }

    public function test_profile_update_rejects_dash_and_two_part_names(): void
    {
        $student = $this->verifiedStudent([
            'full_name_ar' => 'عاصم ناصر غبن',
            'full_name_en' => 'Asem Naser Ghaben',
        ]);

        $this->actingAs($student, 'student')
            ->from(route('student.profile'))
            ->post(route('student.profile.update'), [
                'full_name_ar' => '-',
                'full_name_en' => 'Asem Alqadi',
                'email' => $student->email,
                'phone' => $student->phone,
                'address' => $student->address,
            ])
            ->assertRedirect(route('student.profile'))
            ->assertSessionHasErrors(['full_name_ar', 'full_name_en']);

        $this->assertSame('عاصم ناصر غبن', $student->fresh()->full_name_ar);
        $this->assertSame(0, StudentProfileChange::query()->where('student_id', $student->id)->count());
    }

    public function test_admin_profile_updates_screen_requires_permission_and_shows_old_and_new_values(): void
    {
        $student = $this->verifiedStudent([
            'full_name_ar' => 'قديم',
            'full_name_en' => 'Old',
        ]);
        StudentProfileChange::record($student, [
            'full_name_ar' => 'قديم',
            'full_name_en' => 'Old',
            'email' => $student->email,
            'phone' => $student->phone,
            'address' => '',
            'image' => '',
        ], [
            'full_name_ar' => 'جديد',
            'full_name_en' => 'New',
            'email' => $student->email,
            'phone' => $student->phone,
            'address' => '',
            'image' => '',
        ]);

        $admin = Admin::create([
            'name' => 'Profile Admin',
            'email' => 'profile-admin-'.uniqid().'@example.test',
            'password' => 'secret-pass-123',
            'status' => 1,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('students.profile-updates'))
            ->assertForbidden();

        $admin->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.students_profile_updates.view',
            'guard_name' => 'admin',
        ]));

        $this->actingAs($admin, 'admin')
            ->get(route('students.profile-updates'))
            ->assertOk()
            ->assertSee('قديم', false)
            ->assertSee('جديد', false)
            ->assertSee('الاسم بالعربية', false)
            ->assertSee('بانتظار المراجعة', false)
            ->assertSee('قبول', false)
            ->assertSee('رفض', false);
    }

    public function test_profile_update_notifies_admins_and_pulse_returns_unread_count(): void
    {
        $admin = Admin::create([
            'name' => 'Pulse Admin',
            'email' => 'pulse-admin-'.uniqid().'@example.test',
            'password' => 'secret-pass-123',
            'status' => 1,
        ]);
        $admin->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.students_profile_updates.view',
            'guard_name' => 'admin',
        ]));

        $student = $this->verifiedStudent([
            'full_name_ar' => 'عاصم ناصر غبن',
            'full_name_en' => 'Asem Naser Ghaben',
            'phone' => '0597000099',
        ]);

        $this->actingAs($student, 'student')
            ->post(route('student.profile.update'), [
                'full_name_ar' => 'عاصم ناصر القاضي',
                'full_name_en' => 'Asem Naser Alqadi',
                'email' => $student->email,
                'phone' => $student->phone,
                'address' => 'Gaza',
            ])
            ->assertRedirect();

        $this->assertSame(1, $admin->fresh()->unreadNotifications()
            ->where('type', StudentProfileUpdatedNotification::class)
            ->count());

        $pendingAfterSubmit = StudentProfileChange::pendingCount();
        $this->assertGreaterThanOrEqual(1, $pendingAfterSubmit);

        $this->actingAs($admin, 'admin')
            ->getJson(route('students.profile-updates.pulse'))
            ->assertOk()
            ->assertJsonPath('unread', $pendingAfterSubmit);

        $html = $this->actingAs($admin, 'admin')
            ->get(route('students.profile-updates'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('sidebar_profile_updates_link', $html);
        $this->assertStringContainsString('sidebar_profile_updates_badge', $html);
        $this->assertStringContainsString('header_profile_updates_badge', $html);
        $this->assertStringNotContainsString('app-sidebar-tray', $html);
        $this->assertSame(0, $admin->fresh()->unreadNotifications()
            ->where('type', StudentProfileUpdatedNotification::class)
            ->count());

        $this->actingAs($admin, 'admin')
            ->getJson(route('students.profile-updates.pulse'))
            ->assertOk()
            ->assertJsonPath('unread', $pendingAfterSubmit);
    }

    public function test_admin_approve_applies_changes_and_notifies_the_student(): void
    {
        $admin = $this->profileAdmin();
        $student = $this->verifiedStudent([
            'full_name_ar' => 'عاصم ناصر غبن',
            'full_name_en' => 'Asem Naser Ghaben',
            'phone' => '0597000088',
        ]);

        $change = StudentProfileChange::submit($student, array_merge($student->only(StudentProfileChange::TRACKED), [
            'full_name_ar' => 'عاصم ناصر القاضي',
            'full_name_en' => 'Asem Naser Alqadi',
        ]));
        $this->assertNotNull($change);

        Notification::fake();
        $pendingBeforeApprove = StudentProfileChange::pendingCount();

        $this->actingAs($admin, 'admin')
            ->from(route('students.profile-updates'))
            ->post(route('students.profile-updates.approve', $change))
            ->assertRedirect(route('students.profile-updates'))
            ->assertSessionHas('success');

        $student->refresh();
        $this->assertSame('عاصم ناصر القاضي', $student->full_name_ar);
        $this->assertSame('Asem Naser Alqadi', $student->full_name_en);
        $this->assertSame(StudentProfileChange::STATUS_APPROVED, $change->fresh()->status);

        Notification::assertSentTo($student, StudentProfileChangeReviewedNotification::class, function (StudentProfileChangeReviewedNotification $notification) use ($student) {
            $data = $notification->toArray($student);

            return $data['approved'] === true && $data['reason'] === null;
        });

        $this->assertSame($pendingBeforeApprove - 1, StudentProfileChange::pendingCount());
        $this->actingAs($admin, 'admin')
            ->getJson(route('students.profile-updates.pulse'))
            ->assertOk()
            ->assertJsonPath('unread', $pendingBeforeApprove - 1);

        $this->actingAs($student, 'student')
            ->get(route('student.profile'))
            ->assertOk()
            ->assertDontSee(__('app.profile_change_pending_notice'), false);
    }

    public function test_admin_reject_requires_a_reason_and_notifies_the_student(): void
    {
        $admin = $this->profileAdmin();
        $student = $this->verifiedStudent([
            'full_name_ar' => 'عاصم ناصر غبن',
            'full_name_en' => 'Asem Naser Ghaben',
            'phone' => '0597000077',
        ]);

        $change = StudentProfileChange::submit($student, array_merge($student->only(StudentProfileChange::TRACKED), [
            'full_name_ar' => 'عاصم ناصر القاضي',
        ]));
        $this->assertNotNull($change);

        $this->actingAs($admin, 'admin')
            ->from(route('students.profile-updates'))
            ->post(route('students.profile-updates.reject', $change), [])
            ->assertRedirect(route('students.profile-updates'))
            ->assertSessionHasErrors('rejection_reason');

        $this->assertTrue($change->fresh()->isPending());
        $this->assertSame('عاصم ناصر غبن', $student->fresh()->full_name_ar);

        Notification::fake();

        $this->actingAs($admin, 'admin')
            ->from(route('students.profile-updates'))
            ->post(route('students.profile-updates.reject', $change), [
                'rejection_reason' => 'الاسم غير مطابق للهوية',
            ])
            ->assertRedirect(route('students.profile-updates'))
            ->assertSessionHas('success');

        $this->assertSame(StudentProfileChange::STATUS_REJECTED, $change->fresh()->status);
        $this->assertSame('الاسم غير مطابق للهوية', $change->fresh()->rejection_reason);
        $this->assertSame('عاصم ناصر غبن', $student->fresh()->full_name_ar);

        Notification::assertSentTo($student, StudentProfileChangeReviewedNotification::class, function (StudentProfileChangeReviewedNotification $notification) use ($student) {
            $data = $notification->toArray($student);

            return $data['approved'] === false
                && $data['reason'] === 'الاسم غير مطابق للهوية'
                && str_contains((string) $data['message'], 'الاسم غير مطابق للهوية');
        });
    }

    public function test_admin_cannot_approve_without_permission(): void
    {
        $student = $this->verifiedStudent();
        $change = StudentProfileChange::submit($student, array_merge($student->only(StudentProfileChange::TRACKED), [
            'address' => 'New Address '.uniqid(),
        ]));
        $this->assertNotNull($change);

        $admin = Admin::create([
            'name' => 'No Permission Admin',
            'email' => 'no-profile-perm-'.uniqid().'@example.test',
            'password' => 'secret-pass-123',
            'status' => 1,
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('students.profile-updates.approve', $change))
            ->assertForbidden();

        $this->assertTrue($change->fresh()->isPending());
    }

    public function test_profile_update_rejects_a_phone_reserved_in_another_pending_request(): void
    {
        $first = $this->verifiedStudent(['phone' => '0597222001']);
        $second = $this->verifiedStudent(['phone' => '0597222002']);

        $this->actingAs($first, 'student')
            ->post(route('student.profile.update'), [
                'full_name_ar' => $first->full_name_ar,
                'full_name_en' => $first->full_name_en,
                'email' => $first->email,
                'phone' => '0597222999',
                'address' => $first->address,
            ])
            ->assertRedirect();

        $this->actingAs($second, 'student')
            ->from(route('student.profile'))
            ->post(route('student.profile.update'), [
                'full_name_ar' => $second->full_name_ar,
                'full_name_en' => $second->full_name_en,
                'email' => $second->email,
                'phone' => '0597 222 999',
                'address' => $second->address,
            ])
            ->assertRedirect(route('student.profile'))
            ->assertSessionHasErrors('phone');

        $this->assertSame('0597222002', $second->fresh()->phone);
        $this->assertSame(0, StudentProfileChange::query()->where('student_id', $second->id)->count());
    }

    private function profileAdmin(): Admin
    {
        $admin = Admin::create([
            'name' => 'Profile Admin',
            'email' => 'profile-admin-'.uniqid().'@example.test',
            'password' => 'secret-pass-123',
            'status' => 1,
        ]);
        $admin->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.students_profile_updates.view',
            'guard_name' => 'admin',
        ]));

        return $admin;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function verifiedStudent(array $attributes = []): Student
    {
        return Student::factory()->create(array_merge([
            'email_verified_at' => now(),
            'status' => 1,
        ], $attributes));
    }
}
