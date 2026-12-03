<?php

namespace App\Services\Telegram;

use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Student;
use App\Models\SubjectResource;
use Illuminate\Support\Collection;

class TelegramKeyboard
{
    public function __construct(private readonly TelegramAccess $access) {}

    /**
     * @param  Collection<int, Group>  $groups
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function groups(Collection $groups): array
    {
        $rows = $groups->map(function (Group $group) {
            $subject = $group->subject?->name_ar ?: $group->subject?->name_en;

            return [[
                'text' => trim($group->name.($subject ? ' — '.$subject : '')),
                'callback_data' => 'g:'.$group->id,
            ]];
        })->values()->all();

        $rows[] = [[
            'text' => 'تسجيل الخروج',
            'callback_data' => 'lo',
        ]];

        return ['inline_keyboard' => $rows];
    }

    /**
     * @param  Collection<int, EducationalUnit>  $units
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function units(Group $group, Collection $units): array
    {
        $rows = $units->map(fn (EducationalUnit $unit) => [[
            'text' => $unit->name,
            'callback_data' => 'u:'.$group->id.':'.$unit->id,
        ]])->values()->all();

        $rows[] = [[
            'text' => 'رجوع للمجموعات',
            'callback_data' => 'bg',
        ]];

        return ['inline_keyboard' => $rows];
    }

    /**
     * @param  Collection<int, array{resource: SubjectResource, label: string}>  $materials
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function materials(Student $student, int $chatId, Group $group, Collection $materials): array
    {
        $rows = $materials->map(function (array $row) use ($student, $chatId) {
            /** @var SubjectResource $resource */
            $resource = $row['resource'];
            $label = $row['label'];
            $opensPlayer = $resource->isVideo()
                || (bool) preg_match('#youtu(?:be\.com|\.be)|drive\.google\.com|docs\.google\.com#i', (string) $resource->url);

            return [[
                'text' => ($opensPlayer ? '▶ ' : '📎 ').$label,
                'web_app' => [
                    'url' => $this->signedUrl($student, $chatId, $resource, $opensPlayer),
                ],
            ]];
        })->values()->all();

        $rows[] = [[
            'text' => 'رجوع للوحدات',
            'callback_data' => 'bu:'.$group->id,
        ]];

        return ['inline_keyboard' => $rows];
    }

    public function signedUrl(Student $student, int $chatId, SubjectResource $resource, bool $video): string
    {
        $name = $video ? 'telegram.player' : 'telegram.attachment';
        $token = app(TelegramSignedToken::class)->mint(
            (int) $student->id,
            $chatId,
            $resource,
            $video ? 'player' : 'attachment',
        );

        return route($name, ['resource' => $resource, 't' => $token]);
    }
}
