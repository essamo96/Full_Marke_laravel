<?php

namespace Tests\Unit;

use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Student;
use App\Models\SubjectResource;
use App\Services\Telegram\TelegramKeyboard;
use Tests\TestCase;

class TelegramKeyboardTest extends TestCase
{
    public function test_paginates_groups_and_stays_under_markup_byte_limit(): void
    {
        $groups = collect(range(1, 40))->map(function (int $i) {
            $group = new Group;
            $group->id = $i;
            $group->name = 'مجموعة دراسية بعنوان طويل جداً يحتاج اختصاراً في الزر رقم '.$i.' '.str_repeat('عنوان ', 12);

            return $group;
        });

        $keyboard = app(TelegramKeyboard::class);
        $markup = $keyboard->groups($groups, 2);

        $this->assertCount(TelegramKeyboard::PAGE_SIZE, array_slice($markup['inline_keyboard'], 0, TelegramKeyboard::PAGE_SIZE));
        $this->assertTrue(TelegramKeyboard::fitsTelegram($markup));
        $this->assertLessThanOrEqual(TelegramKeyboard::MARKUP_MAX_BYTES, TelegramKeyboard::byteLength($markup));

        $flat = json_encode($markup);
        $this->assertStringContainsString('gp:1', $flat);
        $this->assertStringContainsString('gp:3', $flat);
        $this->assertStringNotContainsString('web_app', $flat);
        $this->assertTrue(strlen($markup['inline_keyboard'][0][0]['callback_data']) <= TelegramKeyboard::CALLBACK_MAX_BYTES);
        $this->assertTrue(mb_strlen($markup['inline_keyboard'][0][0]['text']) <= TelegramKeyboard::LABEL_MAX + 6);
    }

    public function test_material_buttons_use_short_callbacks_not_signed_urls(): void
    {
        $group = new Group;
        $group->id = 9;
        $unit = new EducationalUnit;
        $unit->id = 4;

        $materials = collect(range(1, 25))->map(function (int $i) {
            $resource = new SubjectResource;
            $resource->id = 1000 + $i;
            $resource->type = 'video';
            $resource->url = 'resources/secret-'.$i.'.mp4';
            $resource->title = 'محاضرة بعنوان طويل جداً للمرفق رقم '.$i.' '.str_repeat('درس ', 10);

            return ['resource' => $resource, 'label' => $resource->title];
        });

        $markup = app(TelegramKeyboard::class)->materials($group, $unit, $materials, 1);
        $flat = json_encode($markup);

        $this->assertStringContainsString('o:1001', $flat);
        $this->assertStringContainsString('ap:9:4:2', $flat);
        $this->assertStringNotContainsString('web_app', $flat);
        $this->assertStringNotContainsString('/telegram/player/', $flat);
        $this->assertStringNotContainsString('resources/secret-', $flat);
        $this->assertTrue(TelegramKeyboard::fitsTelegram($markup));
    }

    public function test_mini_app_and_browser_buttons_stay_under_telegram_url_and_markup_caps(): void
    {
        $student = new Student;
        $student->id = 7;
        $resource = new SubjectResource;
        $resource->id = 99;
        $resource->type = 'video';
        $resource->url = 'resources/secret.mp4';
        $resource->title = 'محاضرة';

        $keyboard = app(TelegramKeyboard::class);
        $mini = $keyboard->miniAppButton($student, 1001, $resource);
        $url = $mini['inline_keyboard'][0][0]['web_app']['url'];

        $this->assertStringContainsString('/telegram/watch/', $url);
        $this->assertStringNotContainsString('/telegram/player/', $url);
        $this->assertLessThanOrEqual(1024, strlen($url));
        $this->assertTrue(TelegramKeyboard::fitsTelegram($mini));

        $fallback = $keyboard->fallbackOpen($student, 1001, $resource);
        $this->assertStringContainsString('/telegram/watch/', $fallback['inline_keyboard'][0][0]['web_app']['url']);
        $this->assertStringContainsString('/telegram/web/', $fallback['inline_keyboard'][1][0]['url']);
        $this->assertTrue(TelegramKeyboard::fitsTelegram($fallback));
        $this->assertLessThan(800, TelegramKeyboard::byteLength($fallback));
    }

    public function test_external_links_open_the_player_not_the_file_viewer(): void
    {
        $student = new Student;
        $student->id = 7;
        $resource = new SubjectResource;
        $resource->id = 88;
        $resource->type = 'link';
        $resource->url = 'https://docs.google.com/document/d/abc123xyz/edit';
        $resource->title = 'واجب';

        $keyboard = app(TelegramKeyboard::class);
        $this->assertTrue($keyboard->opensPlayer($resource));

        $mini = $keyboard->miniAppButton($student, 1001, $resource);
        $this->assertStringContainsString('/telegram/watch/', $mini['inline_keyboard'][0][0]['web_app']['url']);
        $this->assertStringNotContainsString('/telegram/file-view/', $mini['inline_keyboard'][0][0]['web_app']['url']);
    }

    public function test_truncate_keeps_short_labels_and_ellipsizes_long_ones(): void
    {
        $this->assertSame('قصير', TelegramKeyboard::truncate('قصير'));
        $this->assertSame('…', mb_substr(TelegramKeyboard::truncate(str_repeat('م', 80)), -1));
        $this->assertLessThanOrEqual(TelegramKeyboard::LABEL_MAX, mb_strlen(TelegramKeyboard::truncate(str_repeat('عنوان ', 40))));
    }
}
