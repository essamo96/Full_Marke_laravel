<?php

namespace App\Http\Requests\Admin;

use App\Services\TeacherSchedulePlanner;
use App\Services\WeeklySchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Validator;

class GroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // The "not started yet" switch wins over a date left in the (disabled) field.
        if ($this->boolean('not_started')) {
            $this->merge(['start_date' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'subject_id' => 'required|exists:subjects,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'name' => 'required|string|max:255',
            'image' => 'nullable|string|max:255',
            'days' => 'required|array|min:1',
            'days.*' => 'in:sat,sun,mon,tue,wed,thu,fri',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'max_capacity' => 'required|integer|min:1',
            // Empty start date = the group has not started yet (لم تبدأ بعد): students can
            // already be placed in it and the date is set once it is known.
            'start_date' => 'nullable|date',
            'end_date' => array_filter(['nullable', 'date', $this->filled('start_date') ? 'after_or_equal:start_date' : null]),
            'zoom_link' => 'nullable|url|max:500',
            'is_active' => 'nullable|boolean',
        ];
    }

    /**
     * A teacher cannot give two lectures at once: refuse a time that overlaps
     * another active group of the same teacher on a shared day.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('teacher_id') || ! $this->boolean('is_active', true)) {
                return;
            }

            $start = TeacherSchedulePlanner::toMinutes($this->input('start_time'));
            $end = TeacherSchedulePlanner::toMinutes($this->input('end_time'));
            $days = (array) $this->input('days', []);

            $clash = TeacherSchedulePlanner::occupyingGroups([(int) $this->input('teacher_id')], $this->editedGroupId())
                ->first(fn ($group) => $group->start_time && $group->end_time
                    && array_intersect($days, $group->days ?? [])
                    && $start < TeacherSchedulePlanner::toMinutes($group->end_time)
                    && $end > TeacherSchedulePlanner::toMinutes($group->start_time));

            if ($clash) {
                $shared = collect(array_intersect(TeacherSchedulePlanner::DAYS, $days, $clash->days))
                    ->map(fn ($d) => WeeklySchedule::DAY_LABELS_AR[$d])->implode('، ');

                $validator->errors()->add('start_time', sprintf(
                    'المعلم مشغول في هذا الوقت: محاضرة مجموعة «%s» يوم %s من %s إلى %s. اختر وقتاً متاحاً من لوحة الأوقات المتاحة.',
                    $clash->name,
                    $shared,
                    TeacherSchedulePlanner::label($clash->start_time),
                    TeacherSchedulePlanner::label($clash->end_time),
                ));
            }
        }];
    }

    private function editedGroupId(): ?int
    {
        $id = $this->route('id');
        if (! $id) {
            return null;
        }

        try {
            return (int) Crypt::decrypt($id);
        } catch (\Throwable) {
            return null;
        }
    }
}
