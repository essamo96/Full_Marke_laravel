<?php

namespace App\Services;

use App\Models\Group;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Weekly availability maths for teachers, shared by the teacher's "my available
 * times" screen and the admin scheduling panel.
 *
 * The academy day (10:00 - 18:30) is cut into 30-minute cells. Every cell of a
 * teacher's week ends up in exactly one state:
 *
 *   available — the teacher marked it free and no group meets then   (green)
 *   lecture   — one of the teacher's running groups meets then       (red)
 *   busy      — the teacher marked it busy                           (red, hatched)
 *   unset     — the teacher never filled in this day                 (grey)
 *
 * A lecture lasts exactly 2 hours, so a valid slot is 4 consecutive available
 * cells:  free slots = (teacher's available time) − (active group schedules).
 */
class TeacherSchedulePlanner
{
    public const DAY_START = '10:00';

    public const DAY_END = '18:30';

    public const STEP_MINUTES = 30;

    public const LECTURE_MINUTES = 120;

    /** Week order used across the academy (groups.days keys), starting Saturday. */
    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    public const AVAILABLE = 'available';

    public const LECTURE = 'lecture';

    public const BUSY = 'busy';

    public const UNSET = 'unset';

    /** Start time of every cell of the day: 10:00, 10:30, ... 18:00. */
    public static function cellTimes(): array
    {
        $times = [];
        for ($m = self::toMinutes(self::DAY_START); $m < self::toMinutes(self::DAY_END); $m += self::STEP_MINUTES) {
            $times[] = self::toTime($m);
        }

        return $times;
    }

    public static function cellCount(): int
    {
        return intdiv(self::toMinutes(self::DAY_END) - self::toMinutes(self::DAY_START), self::STEP_MINUTES);
    }

    /** Cells one lecture occupies (2h / 30min = 4). */
    public static function lectureCells(): int
    {
        return intdiv(self::LECTURE_MINUTES, self::STEP_MINUTES);
    }

    /** "10:30" / "10:30:00" => 630 */
    public static function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', array_pad(explode(':', $time), 2, 0));

        return $h * 60 + $m;
    }

    /** 630 => "10:30" */
    public static function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** "16:30" => "4:30 م" */
    public static function label(string $time): string
    {
        $minutes = self::toMinutes($time);
        $h = intdiv($minutes, 60);
        $suffix = $h >= 12 ? 'م' : 'ص';
        $h12 = $h % 12 ?: 12;

        return sprintf('%d:%02d %s', $h12, $minutes % 60, $suffix);
    }

    // ------------------------------------------------------------------ storage

    /**
     * Turn the teacher's grid (day => list of booleans, one per cell) into the
     * contiguous runs stored in teacher_availabilities. A day that is missing
     * from the grid stays "unset" and gets no rows.
     *
     * @param  array<string, array<int, bool>>  $grid
     * @return array<int, array{day_of_week: string, start_time: string, end_time: string, is_available: bool}>
     */
    public static function runsFromGrid(array $grid): array
    {
        $runs = [];
        $count = self::cellCount();
        $dayStart = self::toMinutes(self::DAY_START);

        foreach (self::DAYS as $day) {
            if (! array_key_exists($day, $grid)) {
                continue;
            }

            $cells = array_values($grid[$day]);
            if (count($cells) !== $count) {
                throw new InvalidArgumentException("Day {$day} must have exactly {$count} cells.");
            }

            $runStart = 0;
            for ($i = 1; $i <= $count; $i++) {
                if ($i === $count || (bool) $cells[$i] !== (bool) $cells[$runStart]) {
                    $runs[] = [
                        'day_of_week' => $day,
                        'start_time' => self::toTime($dayStart + $runStart * self::STEP_MINUTES),
                        'end_time' => self::toTime($dayStart + $i * self::STEP_MINUTES),
                        'is_available' => (bool) $cells[$runStart],
                    ];
                    $runStart = $i;
                }
            }
        }

        return $runs;
    }

    /** Replace the teacher's whole week with the given grid. */
    public function saveGrid(Teacher $teacher, array $grid): void
    {
        $runs = self::runsFromGrid($grid);

        $teacher->getConnection()->transaction(function () use ($teacher, $runs) {
            $teacher->availabilities()->delete();
            foreach ($runs as $run) {
                $teacher->availabilities()->create($run);
            }
        });
    }

    /**
     * The teacher's own marks, cell by cell: day => [true|false|null, ...]
     * (null = the day was never filled in).
     *
     * @param  Collection<int, TeacherAvailability>  $rows
     */
    public static function gridFromRows(Collection $rows): array
    {
        $count = self::cellCount();
        $dayStart = self::toMinutes(self::DAY_START);
        $grid = array_fill_keys(self::DAYS, array_fill(0, $count, null));

        foreach ($rows as $row) {
            if (! isset($grid[$row->day_of_week])) {
                continue;
            }
            [$from, $to] = self::cellRange(self::toMinutes($row->start_time), self::toMinutes($row->end_time));
            for ($i = $from; $i < $to; $i++) {
                $grid[$row->day_of_week][$i] = (bool) $row->is_available;
            }
        }

        return $grid;
    }

    // ------------------------------------------------------------------ groups

    /**
     * Groups that hold a teacher's time: active and not finished yet. Groups that
     * have not started (no start date yet) are included — their slot is already
     * promised to the students placed in them.
     */
    public static function occupyingGroups(array $teacherIds, ?int $ignoreGroupId = null): Collection
    {
        if (empty($teacherIds)) {
            return collect();
        }

        return Group::query()
            ->with('subject:id,name_ar,name_en')
            ->whereIn('teacher_id', $teacherIds)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString()))
            ->when($ignoreGroupId, fn ($q) => $q->where('id', '!=', $ignoreGroupId))
            ->get(['id', 'subject_id', 'teacher_id', 'name', 'days', 'start_time', 'end_time', 'start_date', 'end_date']);
    }

    // ------------------------------------------------------------------ planning

    /**
     * Full week plan for one teacher.
     *
     * @param  Collection<int, TeacherAvailability>  $availability  the teacher's rows
     * @param  Collection<int, Group>  $groups  the teacher's occupying groups
     * @param  bool  $assumeUnsetAvailable  treat days the teacher never filled in as free
     */
    public static function planWeek(Collection $availability, Collection $groups, bool $assumeUnsetAvailable = false): array
    {
        $grid = self::gridFromRows($availability);
        $times = self::cellTimes();
        $count = self::cellCount();
        $dayStart = self::toMinutes(self::DAY_START);
        $week = [];

        foreach (self::DAYS as $day) {
            $cells = [];
            foreach ($times as $i => $time) {
                $mark = $grid[$day][$i];
                $cells[$i] = [
                    'time' => $time,
                    'state' => $mark === null ? self::UNSET : ($mark ? self::AVAILABLE : self::BUSY),
                    'group' => null,
                ];
            }

            // Subtract the lectures already running on this day.
            $lectures = [];
            foreach ($groups as $group) {
                if (! in_array($day, $group->days ?? [], true) || ! $group->start_time || ! $group->end_time) {
                    continue;
                }

                $start = self::toMinutes($group->start_time);
                $end = self::toMinutes($group->end_time);
                [$from, $to] = self::cellRange($start, $end);

                // A lecture outside the teacher's free time is a clash worth flagging.
                $clash = false;
                for ($i = $from; $i < $to; $i++) {
                    if ($cells[$i]['state'] === self::BUSY || $cells[$i]['state'] === self::LECTURE) {
                        $clash = true;
                    }
                    $cells[$i]['state'] = self::LECTURE;
                    $cells[$i]['group'] = $group->name;
                }

                $lectures[] = [
                    'group_id' => $group->id,
                    'name' => $group->name,
                    'subject' => $group->subject?->name,
                    'start' => self::toTime($start),
                    'end' => self::toTime($end),
                    'label' => self::label(self::toTime($start)).' - '.self::label(self::toTime($end)),
                    'not_started' => $group->start_date === null,
                    'clash' => $clash,
                ];
            }

            $free = array_map(
                fn ($c) => $c['state'] === self::AVAILABLE || ($assumeUnsetAvailable && $c['state'] === self::UNSET),
                $cells
            );

            usort($lectures, fn ($a, $b) => strcmp($a['start'], $b['start']));

            $week[$day] = [
                'day' => $day,
                'label' => WeeklySchedule::DAY_LABELS_AR[$day],
                'cells' => array_values($cells),
                'lectures' => $lectures,
                'slots' => self::validSlots($free, $dayStart),
                'suggested' => self::suggestedSlots($free, $dayStart),
                'free_minutes' => count(array_filter($free)) * self::STEP_MINUTES,
                'is_set' => in_array(true, array_map(fn ($m) => $m !== null, $grid[$day]), true),
            ];
        }

        return $week;
    }

    /**
     * Every 2-hour window (on the 30-minute grid) that fits entirely in free cells:
     * the start times an admin can pick for a new group on that day.
     *
     * @param  array<int, bool>  $free
     */
    public static function validSlots(array $free, ?int $dayStart = null): array
    {
        $dayStart ??= self::toMinutes(self::DAY_START);
        $need = self::lectureCells();
        $slots = [];
        $streak = 0;

        foreach ($free as $i => $isFree) {
            $streak = $isFree ? $streak + 1 : 0;
            if ($streak >= $need) {
                $slots[] = self::slot($dayStart, $i - $need + 1);
            }
        }

        return $slots;
    }

    /**
     * A non-overlapping packing of 2-hour lectures into each free stretch, packed
     * from the start of the stretch — the most lectures the day can still take,
     * leaving any remainder at the end of the stretch.
     *
     * @param  array<int, bool>  $free
     */
    public static function suggestedSlots(array $free, ?int $dayStart = null): array
    {
        $dayStart ??= self::toMinutes(self::DAY_START);
        $need = self::lectureCells();
        $slots = [];
        $i = 0;
        $count = count($free);

        while ($i <= $count - $need) {
            if (count(array_filter(array_slice($free, $i, $need))) === $need) {
                $slots[] = self::slot($dayStart, $i);
                $i += $need;
            } else {
                $i++;
            }
        }

        return $slots;
    }

    private static function slot(int $dayStart, int $cellIndex): array
    {
        $start = self::toTime($dayStart + $cellIndex * self::STEP_MINUTES);
        $end = self::toTime($dayStart + $cellIndex * self::STEP_MINUTES + self::LECTURE_MINUTES);

        return [
            'start' => $start,
            'end' => $end,
            'cell' => $cellIndex,
            'label' => self::label($start).' - '.self::label($end),
        ];
    }

    /**
     * Cell indexes [from, to) touched by a time range, clipped to the working day.
     * Any overlap counts: a lecture 10:15-12:15 occupies the 10:00 and 12:00 cells.
     */
    private static function cellRange(int $start, int $end): array
    {
        $dayStart = self::toMinutes(self::DAY_START);
        $count = self::cellCount();

        $from = (int) floor(($start - $dayStart) / self::STEP_MINUTES);
        $to = (int) ceil(($end - $dayStart) / self::STEP_MINUTES);

        return [max(0, min($count, $from)), max(0, min($count, $to))];
    }
}
