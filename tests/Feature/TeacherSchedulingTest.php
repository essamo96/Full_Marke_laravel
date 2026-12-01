<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Branch;
use App\Models\Group;
use App\Models\Registration;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\TeacherSchedulePlanner as Planner;
use App\Services\WeeklySchedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TeacherSchedulingTest extends TestCase
{
    use DatabaseTransactions;

    // ------------------------------------------------------------ teacher portal

    public function test_teacher_saves_the_weekly_availability_grid(): void
    {
        $teacher = Teacher::factory()->create();
        $sat = array_merge(array_fill(0, 4, true), array_fill(0, 13, false));

        $this->actingAs($teacher, 'teacher')
            ->postJson(route('teacher.availability.update'), ['grid' => json_encode(['sat' => $sat])])
            ->assertOk()
            ->assertJsonPath('success', true);

        $rows = $teacher->availabilities()->orderBy('start_time')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['sat', '10:00:00', '12:00:00', true], [$rows[0]->day_of_week, $rows[0]->start_time, $rows[0]->end_time, $rows[0]->is_available]);
        $this->assertSame(['12:00:00', '18:30:00', false], [$rows[1]->start_time, $rows[1]->end_time, $rows[1]->is_available]);

        // Saving again replaces the week, it does not pile rows up.
        $this->actingAs($teacher, 'teacher')
            ->postJson(route('teacher.availability.update'), ['grid' => json_encode(['sun' => array_fill(0, 17, true)])])
            ->assertOk();
        $this->assertSame(['sun'], $teacher->availabilities()->pluck('day_of_week')->all());

        $this->actingAs($teacher, 'teacher')->get(route('teacher.availability.index'))
            ->assertOk()
            ->assertSee('أوقاتي المتاحة');
    }

    public function test_teacher_availability_rejects_a_malformed_grid(): void
    {
        $teacher = Teacher::factory()->create();

        foreach ([['xyz' => array_fill(0, 17, true)], ['sat' => [true]], ['sat' => array_fill(0, 17, 'yes')]] as $grid) {
            $this->actingAs($teacher, 'teacher')
                ->postJson(route('teacher.availability.update'), ['grid' => json_encode($grid)])
                ->assertStatus(422);
        }

        $this->assertSame(0, $teacher->availabilities()->count());
    }

    // ------------------------------------------------------------ admin panel

    public function test_admin_sees_free_2_hour_slots_minus_running_lectures(): void
    {
        $teacher = $this->teacherFreeAllWeek();
        Group::factory()->create(['teacher_id' => $teacher->id, 'name' => 'مجموعة السبت', 'days' => ['sat'], 'start_time' => '12:00', 'end_time' => '14:00', 'start_date' => now()->subMonth()]);
        // Not counted: inactive, finished, or another teacher's group.
        Group::factory()->create(['teacher_id' => $teacher->id, 'days' => ['sat'], 'start_time' => '10:00', 'end_time' => '12:00', 'is_active' => false]);
        Group::factory()->create(['teacher_id' => $teacher->id, 'days' => ['sat'], 'start_time' => '16:00', 'end_time' => '18:00', 'end_date' => now()->subDay()]);
        Group::factory()->create(['days' => ['sat'], 'start_time' => '14:00', 'end_time' => '16:00']);

        $row = $this->adminData(['teacher_id' => $teacher->id])->json('teachers.0');

        $this->assertSame($teacher->id, $row['id']);
        $this->assertSame(['10:00', '14:00', '16:00'], array_column($row['week']['sat']['suggested'], 'start'));
        $this->assertSame(['10:00', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30'], array_column($row['week']['sat']['slots'], 'start'));
        $this->assertSame('مجموعة السبت', $row['week']['sat']['lectures'][0]['name']);
        $this->assertSame(['10:00', '12:00', '14:00', '16:00'], array_column($row['week']['sun']['suggested'], 'start'));
        $this->assertSame(1, $row['totals']['lectures']);
    }

    public function test_a_group_that_has_not_started_already_holds_its_slot(): void
    {
        $teacher = $this->teacherFreeAllWeek();
        Group::factory()->create(['teacher_id' => $teacher->id, 'days' => ['mon'], 'start_time' => '10:00', 'end_time' => '12:00', 'start_date' => null]);

        $mon = $this->adminData(['teacher_id' => $teacher->id])->json('teachers.0.week.mon');

        $this->assertTrue($mon['lectures'][0]['not_started']);
        $this->assertNotContains('10:00', array_column($mon['slots'], 'start'));
    }

    public function test_the_group_being_edited_does_not_block_its_own_slot(): void
    {
        $teacher = $this->teacherFreeAllWeek();
        $group = Group::factory()->create(['teacher_id' => $teacher->id, 'days' => ['tue'], 'start_time' => '10:00', 'end_time' => '12:00']);

        $tue = $this->adminData(['teacher_id' => $teacher->id, 'ignore_group_id' => $group->id])->json('teachers.0.week.tue');

        $this->assertSame([], $tue['lectures']);
        $this->assertSame('10:00', $tue['slots'][0]['start']);
    }

    public function test_branch_filter_lists_only_the_teachers_of_that_branch(): void
    {
        $branchA = Branch::create(['name_ar' => 'فرع أ', 'name_en' => 'Branch A', 'status' => 1]);
        $branchB = Branch::create(['name_ar' => 'فرع ب', 'name_en' => 'Branch B', 'status' => 1]);
        $inA = Teacher::factory()->create();
        $inB = Teacher::factory()->create();
        $nowhere = Teacher::factory()->create();
        $inA->branches()->attach($branchA);
        $inB->branches()->attach($branchB);

        $ids = fn ($branch) => collect($this->adminData(['branch_id' => $branch])->json('teachers'))->pluck('id')->all();

        $this->assertContains($inA->id, $ids($branchA->id));
        $this->assertNotContains($inB->id, $ids($branchA->id));
        $this->assertNotContains($nowhere->id, $ids($branchA->id));
        $this->assertContains($nowhere->id, $ids('none'));
        $this->assertNotContains($inA->id, $ids('none'));
    }

    public function test_scheduling_page_renders_for_the_admin(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->get(route('scheduling.view'))
            ->assertOk()
            ->assertSee('أوقات المعلمين المتاحة')
            ->assertSee('الفرع');
    }

    // ------------------------------------------------------------ groups without a start date

    public function test_group_can_be_created_without_a_start_date_and_shows_not_started(): void
    {
        $subject = Subject::factory()->create();
        $teacher = Teacher::factory()->create();

        $this->actingAs($this->admin(), 'admin')
            ->post(route('groups.add.submit', Crypt::encrypt($subject->id)), $this->groupPayload($subject, $teacher, [
                'not_started' => 1,
                'start_date' => '2026-11-01', // ignored: the switch wins
                'end_date' => '2027-01-31',   // used to fail "after_or_equal:start_date" with no start date
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $group = Group::where('subject_id', $subject->id)->sole();
        $this->assertNull($group->start_date);
        $this->assertSame('2027-01-31', $group->end_date->format('Y-m-d'));
        $this->assertTrue($group->isNotStarted());
        $this->assertSame('not_started', WeeklySchedule::status($group));

        // Students can already be placed in it.
        $registration = Registration::factory()->create(['group_id' => $group->id, 'subject_id' => $subject->id]);
        $this->assertSame($group->id, $registration->fresh()->group_id);

        $list = $this->actingAs($this->admin(), 'admin')
            ->getJson(route('groups.list', ['start_state' => 'not_started', 'subject_id' => $subject->id]))
            ->assertOk();
        $this->assertStringContainsString('لم تبدأ بعد', $list->json('data.0.start'));
    }

    public function test_setting_the_start_date_later_starts_the_group(): void
    {
        $subject = Subject::factory()->create();
        $teacher = Teacher::factory()->create();
        $group = Group::factory()->create(['subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'days' => ['sun'], 'start_time' => '10:00', 'end_time' => '12:00', 'start_date' => null]);

        $this->actingAs($this->admin(), 'admin')
            ->post(route('groups.edit.submit', [Crypt::encrypt($subject->id), Crypt::encrypt($group->id)]), $this->groupPayload($subject, $teacher, [
                'days' => ['sun'], 'start_date' => now()->subDay()->toDateString(),
            ]))
            ->assertSessionHasNoErrors();

        $this->assertFalse($group->fresh()->isNotStarted());
        $this->assertSame('active', WeeklySchedule::status($group->fresh()));
    }

    public function test_a_group_cannot_double_book_its_teacher(): void
    {
        $subject = Subject::factory()->create();
        $teacher = Teacher::factory()->create();
        Group::factory()->create(['teacher_id' => $teacher->id, 'name' => 'المجموعة القائمة', 'days' => ['sat', 'mon'], 'start_time' => '12:00', 'end_time' => '14:00']);

        $this->actingAs($this->admin(), 'admin')
            ->post(route('groups.add.submit', Crypt::encrypt($subject->id)), $this->groupPayload($subject, $teacher, [
                'days' => ['mon', 'wed'], 'start_time' => '13:00', 'end_time' => '15:00',
            ]))
            ->assertSessionHasErrors(['start_time' => 'المعلم مشغول في هذا الوقت: محاضرة مجموعة «المجموعة القائمة» يوم الاثنين من 12:00 م إلى 2:00 م. اختر وقتاً متاحاً من لوحة الأوقات المتاحة.']);

        $this->assertSame(0, Group::where('subject_id', $subject->id)->count());

        // Back-to-back is fine, and so is the same time on a day the teacher is free.
        foreach ([['days' => ['mon'], 'start_time' => '14:00', 'end_time' => '16:00'], ['days' => ['wed'], 'start_time' => '12:00', 'end_time' => '14:00']] as $ok) {
            $this->actingAs($this->admin(), 'admin')
                ->post(route('groups.add.submit', Crypt::encrypt($subject->id)), $this->groupPayload($subject, $teacher, $ok))
                ->assertSessionHasNoErrors();
        }
    }

    public function test_editing_a_group_does_not_clash_with_itself(): void
    {
        $subject = Subject::factory()->create();
        $teacher = Teacher::factory()->create();
        $group = Group::factory()->create(['subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'days' => ['thu'], 'start_time' => '10:00', 'end_time' => '12:00']);

        $this->actingAs($this->admin(), 'admin')
            ->post(route('groups.edit.submit', [Crypt::encrypt($subject->id), Crypt::encrypt($group->id)]), $this->groupPayload($subject, $teacher, [
                'days' => ['thu'], 'start_time' => '10:30', 'end_time' => '12:30',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('10:30', substr($group->fresh()->start_time, 0, 5));
    }

    // ------------------------------------------------------------ helpers

    private function teacherFreeAllWeek(): Teacher
    {
        $teacher = Teacher::factory()->create();
        app(Planner::class)->saveGrid($teacher, array_fill_keys(Planner::DAYS, array_fill(0, Planner::cellCount(), true)));

        return $teacher;
    }

    private function adminData(array $params)
    {
        return $this->actingAs($this->admin(), 'admin')
            ->getJson(route('scheduling.data', $params))
            ->assertOk();
    }

    private function groupPayload(Subject $subject, Teacher $teacher, array $overrides = []): array
    {
        return array_merge([
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'name' => 'مجموعة اختبار',
            'days' => ['sat'],
            'start_time' => '10:00',
            'end_time' => '12:00',
            'max_capacity' => 20,
            'is_active' => 1,
        ], $overrides);
    }

    private ?Admin $admin = null;

    private function admin(): Admin
    {
        if ($this->admin) {
            return $this->admin;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = Admin::create([
            'name' => 'Scheduling Admin',
            'email' => 'scheduling-admin-'.uniqid().'@example.test',
            'password' => 'secret-pass-123',
            'status' => 1,
        ]);
        $this->admin->assignRole('Super Admin');

        return $this->admin;
    }
}
