<?php

namespace App\Services\Telegram;

use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Student;
use App\Models\SubjectResource;
use Illuminate\Support\Collection;

class TelegramKeyboard
{
    public const PAGE_SIZE = 7;

    public const LABEL_MAX = 36;

    /** Stay under Telegram's ~4096-byte reply_markup ceiling. */
    public const MARKUP_MAX_BYTES = 3600;

    public const CALLBACK_MAX_BYTES = 64;

    /**
     * @param  Collection<int, Group>  $groups
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function groups(Collection $groups, int $page = 1): array
    {
        [$slice, $page, $pages] = self::paginate($groups, $page);

        $rows = $slice->values()->map(function (Group $group, int $i) use ($page) {
            $n = (($page - 1) * self::PAGE_SIZE) + $i + 1;
            $subjectModel = $group->relationLoaded('subject') ? $group->subject : null;
            $subject = $subjectModel?->name_ar ?: $subjectModel?->name_en;
            $label = trim($group->name.($subject ? ' — '.$subject : ''));

            return [[
                'text' => $n.'. '.self::truncate($label),
                'callback_data' => self::callback('g:'.$group->id),
            ]];
        })->all();

        return ['inline_keyboard' => array_merge(
            $rows,
            $this->pager($page, $pages, 'gp:', [['text' => 'تسجيل الخروج', 'callback_data' => 'lo']])
        )];
    }

    /**
     * @param  Collection<int, EducationalUnit>  $units
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function units(Group $group, Collection $units, int $page = 1): array
    {
        [$slice, $page, $pages] = self::paginate($units, $page);

        $rows = $slice->values()->map(function (EducationalUnit $unit, int $i) use ($group, $page) {
            $n = (($page - 1) * self::PAGE_SIZE) + $i + 1;

            return [[
                'text' => $n.'. '.self::truncate($unit->name),
                'callback_data' => self::callback('u:'.$group->id.':'.$unit->id),
            ]];
        })->all();

        return ['inline_keyboard' => array_merge(
            $rows,
            $this->pager(
                $page,
                $pages,
                'up:'.$group->id.':',
                [['text' => 'رجوع للمجموعات', 'callback_data' => 'bg']]
            )
        )];
    }

    /**
     * List buttons use short callbacks only — never signed Mini App URLs.
     *
     * @param  Collection<int, array{resource: SubjectResource, label: string}>  $materials
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function materials(Group $group, EducationalUnit $unit, Collection $materials, int $page = 1): array
    {
        [$slice, $page, $pages] = self::paginate($materials, $page);

        $rows = $slice->values()->map(function (array $row, int $i) use ($page) {
            /** @var SubjectResource $resource */
            $resource = $row['resource'];
            $n = (($page - 1) * self::PAGE_SIZE) + $i + 1;
            $icon = $resource->isVideo() ? '▶' : '📎';

            return [[
                'text' => $n.'. '.$icon.' '.self::truncate($row['label']),
                'callback_data' => self::callback('o:'.$resource->id),
            ]];
        })->all();

        return ['inline_keyboard' => array_merge(
            $rows,
            $this->pager(
                $page,
                $pages,
                'ap:'.$group->id.':'.$unit->id.':',
                [['text' => 'رجوع للوحدات', 'callback_data' => self::callback('bu:'.$group->id)]]
            )
        )];
    }

    /**
     * @param  list<string>  $modes  mini|ext|chat
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function openModes(SubjectResource $resource, array $modes): array
    {
        $labels = [
            'mini' => '▶ التطبيق المصغّر',
            'ext' => '🌐 المتصفح الخارجي',
            'chat' => '📤 داخل المحادثة',
        ];

        $rows = [];
        foreach ($modes as $mode) {
            if (! isset($labels[$mode])) {
                continue;
            }
            $rows[] = [[
                'text' => $labels[$mode],
                'callback_data' => self::callback('om:'.$resource->id.':'.$mode),
            ]];
        }

        $rows[] = [['text' => 'رجوع للمجموعات', 'callback_data' => 'bg']];

        return ['inline_keyboard' => $rows];
    }

    /**
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function miniAppButton(Student $student, int $chatId, SubjectResource $resource): array
    {
        $opensPlayer = $this->opensPlayer($resource);

        return ['inline_keyboard' => [[
            [
                'text' => $opensPlayer ? '▶ تشغيل الفيديو' : '📎 فتح المرفق',
                'web_app' => [
                    'url' => $this->signedUrl($student, $chatId, $resource, $opensPlayer),
                ],
            ],
        ]]];
    }

    /**
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function browserButton(Student $student, int $chatId, SubjectResource $resource): array
    {
        return ['inline_keyboard' => [[
            [
                'text' => '🌐 فتح في المتصفح',
                'url' => $this->browserUrl($student, $chatId, $resource),
            ],
        ]]];
    }

    /**
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function fallbackOpen(Student $student, int $chatId, SubjectResource $resource): array
    {
        return ['inline_keyboard' => [
            [[
                'text' => '▶ التطبيق المصغّر',
                'web_app' => [
                    'url' => $this->signedUrl($student, $chatId, $resource, $this->opensPlayer($resource)),
                ],
            ]],
            [[
                'text' => '🌐 المتصفح الخارجي',
                'url' => $this->browserUrl($student, $chatId, $resource),
            ]],
        ]];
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

    public function browserUrl(Student $student, int $chatId, SubjectResource $resource): string
    {
        $token = app(TelegramSignedToken::class)->mint(
            (int) $student->id,
            $chatId,
            $resource,
            'browser',
        );

        return route('telegram.browser', ['resource' => $resource, 't' => $token]);
    }

    public function opensPlayer(SubjectResource $resource): bool
    {
        return $resource->isVideo()
            || (bool) preg_match('#youtu(?:be\.com|\.be)|drive\.google\.com|docs\.google\.com#i', (string) $resource->url);
    }

    public static function truncate(string $text, int $max = self::LABEL_MAX): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, max(1, $max - 1))).'…';
    }

    public static function callback(string $data): string
    {
        if (strlen($data) <= self::CALLBACK_MAX_BYTES) {
            return $data;
        }

        return substr($data, 0, self::CALLBACK_MAX_BYTES);
    }

    /**
     * @param  array{inline_keyboard: list<list<array<string, mixed>>>}  $markup
     */
    public static function byteLength(array $markup): int
    {
        return strlen((string) json_encode($markup, JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array{inline_keyboard: list<list<array<string, mixed>>>}  $markup
     */
    public static function fitsTelegram(array $markup): bool
    {
        return self::byteLength($markup) <= self::MARKUP_MAX_BYTES;
    }

    /**
     * @template T
     *
     * @param  Collection<int, T>  $items
     * @return array{0: Collection<int, T>, 1: int, 2: int}
     */
    public static function paginate(Collection $items, int $page, int $size = self::PAGE_SIZE): array
    {
        $pages = max(1, (int) ceil($items->count() / $size));
        $page = max(1, min($page, $pages));

        return [$items->slice(($page - 1) * $size, $size)->values(), $page, $pages];
    }

    /**
     * @param  list<array<string, mixed>>  $back
     * @return list<list<array<string, mixed>>>
     */
    private function pager(int $page, int $pages, string $prefix, array $back): array
    {
        $nav = [];
        if ($page > 1) {
            $nav[] = ['text' => '◀️ السابق', 'callback_data' => self::callback($prefix.($page - 1))];
        }
        if ($pages > 1) {
            $nav[] = ['text' => $page.' / '.$pages, 'callback_data' => 'noop'];
        }
        if ($page < $pages) {
            $nav[] = ['text' => 'التالي ▶️', 'callback_data' => self::callback($prefix.($page + 1))];
        }

        $rows = [];
        if ($nav !== []) {
            $rows[] = $nav;
        }
        $rows[] = $back;

        return $rows;
    }
}
