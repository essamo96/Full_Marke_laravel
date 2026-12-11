<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Student;
use App\Models\StudentProfileChange;
use App\Notifications\StudentProfileUpdatedNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
            ->assertSessionHas('success');

        $student->refresh();
        $this->assertSame('0597000002', $student->phone);
        $this->assertSame('عاصم ناصر القاضي', $student->full_name_ar);

        $change = StudentProfileChange::query()->where('student_id', $student->id)->latest('id')->first();
        $this->assertNotNull($change);
        $this->assertEqualsCanonicalizing(['full_name_ar', 'full_name_en', 'phone', 'address'], $change->changed_fields);
        $this->assertSame('عاصم ناصر غبن', $change->old_values['full_name_ar']);
        $this->assertSame('عاصم ناصر القاضي', $change->new_values['full_name_ar']);
        $this->assertSame('0597000001', $change->old_values['phone']);
        $this->assertSame('0597000002', $change->new_values['phone']);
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
            ->assertSee('تاريخ التعديل', false);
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

        $this->actingAs($admin, 'admin')
            ->getJson(route('students.profile-updates.pulse'))
            ->assertOk()
            ->assertJsonPath('unread', 1);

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
