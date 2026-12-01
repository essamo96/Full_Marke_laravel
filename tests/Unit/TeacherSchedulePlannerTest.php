<?php

namespace Tests\Unit;

use App\Models\Group;
use App\Models\TeacherAvailability;
use App\Services\TeacherSchedulePlanner as Planner;
use PHPUnit\Framework\TestCase;

class TeacherSchedulePlannerTest extends TestCase
{
    public function test_the_working_day_is_17_half_hours_from_10_to_18_30(): void
    {
        $times = Planner::cellTimes();

        $this->assertCount(17, $times);
        $this->assertSame('10:00', $times[0]);
        $this->assertSame('18:00', end($times));
        $this->assertSame(4, Planner::lectureCells());
    }

    public function test_a_grid_is_stored_as_contiguous_runs_and_read_back_unchanged(): void
    {
        // Sat: free 10:00-12:00, busy 12:00-13:00, free 13:00-18:30. Sun: busy all day.
        $sat = array_merge(array_fill(0, 4, true), array_fill(0, 2, false), array_fill(0, 11, true));
        $runs = Planner::runsFromGrid(['sat' => $sat, 'sun' => array_fill(0, 17, false)]);

        $this->assertSame([
            ['day_of_week' => 'sat', 'start_time' => '10:00', 'end_time' => '12:00', 'is_available' => true],
            ['day_of_week' => 'sat', 'start_time' => '12:00', 'end_time' => '13:00', 'is_available' => false],
            ['day_of_week' => 'sat', 'start_time' => '13:00', 'end_time' => '18:30', 'is_available' => true],
            ['day_of_week' => 'sun', 'start_time' => '10:00', 'end_time' => '18:30', 'is_available' => false],
        ], $runs);

        $grid = Planner::gridFromRows(collect($runs)->map(fn ($r) => new TeacherAvailability($r)));

        $this->assertSame($sat, $grid['sat']);
        $this->assertSame(array_fill(0, 17, false), $grid['sun']);
        $this->assertSame(array_fill(0, 17, null), $grid['mon'], 'days never filled in stay unset');
    }

    public function test_a_day_with_the_wrong_number_of_cells_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Planner::runsFromGrid(['sat' => [true, false]]);
    }

    public function test_valid_slots_are_every_2_hour_window_inside_free_time(): void
    {
        // Free 10:00-12:00 and 14:00-18:30.
        $free = array_merge(array_fill(0, 4, true), array_fill(0, 4, false), array_fill(0, 9, true));

        $starts = array_column(Planner::validSlots($free), 'start');
        $this->assertSame(['10:00', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30'], $starts);

        $suggested = Planner::suggestedSlots($free);
        $this->assertSame(['10:00', '14:00', '16:00'], array_column($suggested, 'start'));
        $this->assertSame(['12:00', '16:00', '18:00'], array_column($suggested, 'end'));
    }

    public function test_a_free_stretch_shorter_than_2_hours_offers_nothing(): void
    {
        $free = array_merge(array_fill(0, 3, true), [false], array_fill(0, 3, true), array_fill(0, 10, false));

        $this->assertSame([], Planner::validSlots($free));
        $this->assertSame([], Planner::suggestedSlots($free));
    }

    public function test_running_lectures_are_subtracted_from_the_teacher_availability(): void
    {
        $availability = collect([new TeacherAvailability(['day_of_week' => 'sat', 'start_time' => '10:00', 'end_time' => '18:30', 'is_available' => true])]);
        $group = $this->group(['sat', 'tue'], '12:00:00', '14:00:00');

        $week = Planner::planWeek($availability, collect([$group]));

        $this->assertSame(['10:00', '14:00', '16:00'], array_column($week['sat']['suggested'], 'start'));
        $this->assertSame(Planner::LECTURE, $week['sat']['cells'][4]['state']);
        $this->assertSame('مجموعة أ', $week['sat']['cells'][4]['group']);
        $this->assertSame(Planner::AVAILABLE, $week['sat']['cells'][3]['state']);
        $this->assertSame(390, $week['sat']['free_minutes']); // 8.5h - 2h lecture
        $this->assertCount(1, $week['sat']['lectures']);
        $this->assertFalse($week['sat']['lectures'][0]['clash']);

        // Tuesday was never filled in: the lecture shows, nothing is offered,
        // and the lecture is not reported as a clash with busy time.
        $this->assertFalse($week['tue']['is_set']);
        $this->assertSame([], $week['tue']['slots']);
        $this->assertSame(Planner::UNSET, $week['tue']['cells'][0]['state']);
    }

    public function test_unset_days_can_be_treated_as_free_except_for_lectures(): void
    {
        $group = $this->group(['mon'], '10:00:00', '12:00:00');

        $week = Planner::planWeek(collect(), collect([$group]), assumeUnsetAvailable: true);

        $this->assertSame(['12:00', '14:00', '16:00'], array_column($week['mon']['suggested'], 'start'));
        $this->assertSame(['10:00', '12:00', '14:00', '16:00'], array_column($week['sun']['suggested'], 'start'));
    }

    public function test_a_lecture_not_on_the_half_hour_grid_blocks_every_cell_it_touches(): void
    {
        $availability = collect([new TeacherAvailability(['day_of_week' => 'sun', 'start_time' => '10:00', 'end_time' => '18:30', 'is_available' => true])]);

        $week = Planner::planWeek($availability, collect([$this->group(['sun'], '10:15', '12:15')]));

        // 10:00 .. 12:30 is taken, so the first free 2 hours start at 12:30.
        $this->assertSame('12:30', $week['sun']['slots'][0]['start']);
    }

    public function test_a_lecture_inside_time_marked_busy_is_flagged_as_a_clash(): void
    {
        $availability = collect([new TeacherAvailability(['day_of_week' => 'wed', 'start_time' => '10:00', 'end_time' => '18:30', 'is_available' => false])]);

        $week = Planner::planWeek($availability, collect([$this->group(['wed'], '16:00', '18:00')]));

        $this->assertTrue($week['wed']['lectures'][0]['clash']);
        $this->assertSame([], $week['wed']['slots']);
    }

    private function group(array $days, string $start, string $end): Group
    {
        $group = new Group(['name' => 'مجموعة أ', 'days' => $days, 'start_time' => $start, 'end_time' => $end]);
        $group->id = 99;
        $group->setRelation('subject', null);

        return $group;
    }
}
