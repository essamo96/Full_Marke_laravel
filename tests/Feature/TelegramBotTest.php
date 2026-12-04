<?php

namespace Tests\Feature;

use App\Models\Registration;
use App\Models\Student;
use App\Models\SubjectResource;
use App\Models\TelegramAccount;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class TelegramBotTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'telegram.bot_token' => '123:test-token',
            'telegram.webhook_secret' => 'hook-secret',
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]], 200),
        ]);
        Storage::fake('protected_videos');
    }

    public function test_webhook_rejects_missing_or_wrong_secret(): void
    {
        $this->postJson(route('telegram.webhook'), ['update_id' => 1])->assertForbidden();

        $this->postJson(route('telegram.webhook'), ['update_id' => 1], [
            'X-Telegram-Bot-Api-Secret-Token' => 'wrong',
        ])->assertForbidden();
    }

    public function test_start_asks_for_identifier_then_password_and_links_a_paid_student(): void
    {
        $s = $this->scenario();
        $student = $s['students']['A'];
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();

        $this->pushUpdate($this->message('/start'))->assertOk();
        $account = TelegramAccount::query()->where('telegram_chat_id', 1001)->first();
        $this->assertNotNull($account);
        $this->assertSame(TelegramAccount::STATE_AWAIT_IDENTIFIER, $account->state);

        $this->pushUpdate($this->message($student->email))->assertOk();
        $this->assertSame(TelegramAccount::STATE_AWAIT_PASSWORD, $account->fresh()->state);

        $this->pushUpdate($this->message('password', 44))->assertOk();

        $account->refresh();
        $this->assertSame($student->id, $account->student_id);
        $this->assertSame(TelegramAccount::STATE_IDLE, $account->state);
        $this->assertNull($account->temp_identifier);
        $this->assertSame(77, (int) $student->fresh()->telegram_user_id);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
            && (int) $request['message_id'] === 44);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) $request['text'], 'تم الربط'));
    }

    public function test_unpaid_student_is_rejected_and_not_linked(): void
    {
        $student = Student::factory()->create([
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        Registration::factory()->create([
            'student_id' => $student->id,
            'status' => 'pending',
            'amount_paid' => 0,
        ]);

        $this->pushUpdate($this->message('/start'));
        $this->pushUpdate($this->message($student->email));
        $this->pushUpdate($this->message('password', 8));

        $account = TelegramAccount::query()->where('telegram_chat_id', 1001)->first();
        $this->assertNull($account->student_id);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) $request['text'], 'تسديد الرسوم'));
    }

    public function test_invalid_password_does_not_link_and_deletes_the_password_message(): void
    {
        $student = Student::factory()->create(['email_verified_at' => now(), 'status' => 1]);
        RateLimiter::clear('telegram-login:1001');

        $this->pushUpdate($this->message('/start'));
        $this->pushUpdate($this->message($student->email));
        $this->pushUpdate($this->message('wrong-password', 12));

        $account = TelegramAccount::query()->where('telegram_chat_id', 1001)->first();
        $this->assertNull($account->student_id);
        $this->assertSame(TelegramAccount::STATE_AWAIT_IDENTIFIER, $account->state);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) $request['text'], 'غير صحيحة'));
    }

    public function test_group_callback_lists_units_then_materials(): void
    {
        $s = $this->scenario();
        $student = $s['students']['A'];
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();
        $resource = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'title' => 'محاضرة الجبر',
            'type' => 'video',
            'processing_status' => 'ready',
        ]);

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $this->pushUpdate($this->callbackUpdate('g:'.$s['groupA']->id))->assertOk();
        Http::assertSent(function ($request) use ($s) {
            if (! str_contains($request->url(), 'editMessageText') && ! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $markup = $request['reply_markup'] ?? [];
            $flat = json_encode($markup);

            return str_contains((string) $flat, 'u:'.$s['groupA']->id.':'.$s['unit']->id);
        });

        $this->pushUpdate($this->callbackUpdate('u:'.$s['groupA']->id.':'.$s['unit']->id))->assertOk();
        Http::assertSent(function ($request) use ($resource) {
            $text = (string) ($request['text'] ?? '');
            $flat = json_encode($request['reply_markup'] ?? []);

            return str_contains($text, 'محاضرة الجبر')
                && str_contains((string) $flat, 'o:'.$resource->id)
                && ! str_contains((string) $flat, 'web_app')
                && ! str_contains((string) $flat, '/telegram/player/')
                && ! str_contains((string) $flat, (string) $resource->url);
        });

        $this->pushUpdate($this->callbackUpdate('o:'.$resource->id))->assertOk();
        Http::assertSent(function ($request) use ($resource) {
            $flat = json_encode($request['reply_markup'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return str_contains((string) $flat, 'web_app')
                && str_contains((string) $flat, '/telegram/watch/')
                && ! str_contains((string) $flat, '/telegram/player/')
                && strlen((string) $flat) < 3600
                && ! str_contains((string) $flat, (string) $resource->url);
        });
    }

    public function test_send_message_sets_protect_content_and_login_copy_is_html(): void
    {
        $this->pushUpdate($this->message('/start'))->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $text = (string) $request['text'];

            return ($request['protect_content'] === true || $request['protect_content'] === 1)
                && str_contains($text, 'أهلاً بك في بوت الأكاديمية التعليمي')
                && str_contains($text, 'سياسة الاستخدام والتسجيل')
                && str_contains($text, 'الرقم الوطني');
        });
    }

    public function test_material_list_paginates_without_embedding_urls(): void
    {
        $s = $this->scenario();
        $student = $s['students']['A'];
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();

        for ($i = 1; $i <= 20; $i++) {
            $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
                'title' => 'مرفق طويل العنوان جداً رقم '.$i.' '.str_repeat('درس ', 8),
                'type' => 'document',
                'url' => 'resources/secret-file-'.$i.'.pdf',
                'processing_status' => 'ready',
            ]);
        }

        \App\Models\TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => \App\Models\TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $this->pushUpdate($this->callbackUpdate('u:'.$s['groupA']->id.':'.$s['unit']->id))->assertOk();
        $groupId = $s['groupA']->id;
        $unitId = $s['unit']->id;
        Http::assertSent(function ($request) use ($groupId, $unitId) {
            $flat = json_encode($request['reply_markup'] ?? []);
            $bytes = strlen((string) $flat);

            return str_contains((string) $flat, 'ap:'.$groupId.':'.$unitId.':2')
                && ! str_contains((string) $flat, 'web_app')
                && ! str_contains((string) $flat, 'resources/secret-file-')
                && $bytes < 3600;
        });
    }

    public function test_logout_unlinks_the_chat(): void
    {
        $student = Student::factory()->create(['email_verified_at' => now(), 'status' => 1]);
        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);
        \App\Models\StudentDevice::query()->create([
            'student_id' => $student->id,
            'device_hash' => hash('sha256', 'first-phone'),
            'device_name' => 'هاتف — Android',
            'device_type' => 'mobile',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        $this->pushUpdate($this->message('/logout'))->assertOk();
        $account = TelegramAccount::query()->where('telegram_chat_id', 1001)->first();
        $this->assertSame(TelegramAccount::STATE_AWAIT_LOGOUT_OTP, $account->state);
        $this->assertSame($student->id, $account->student_id);

        $code = null;
        Http::assertSent(function ($request) use (&$code) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            if (preg_match('/<code>(\d{6})<\/code>/', (string) ($request['text'] ?? ''), $m)) {
                $code = $m[1];

                return true;
            }

            return false;
        });
        $this->assertNotNull($code);
        $this->pushUpdate($this->message($code))->assertOk();
        $this->assertNull(TelegramAccount::query()->where('telegram_chat_id', 1001)->value('student_id'));
        $this->assertDatabaseHas('student_devices', [
            'student_id' => $student->id,
            'is_active' => false,
        ]);
    }

    public function test_second_telegram_chat_cannot_take_over_a_linked_student(): void
    {
        $s = $this->scenario();
        $student = $s['students']['A'];
        $student->forceFill([
            'email_verified_at' => now(),
            'status' => 1,
            'telegram_user_id' => 77,
        ])->save();

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $this->pushUpdate($this->message('/start', 10, 2002, 88))->assertOk();
        $this->pushUpdate($this->message($student->email, 11, 2002, 88))->assertOk();
        $this->pushUpdate($this->message('password', 12, 2002, 88))->assertOk();

        $this->assertNull(TelegramAccount::query()->where('telegram_chat_id', 2002)->value('student_id'));
        $this->assertSame($student->id, TelegramAccount::query()->where('telegram_chat_id', 1001)->value('student_id'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) $request['text'], 'مرتبط بحساب تيليجرام'));
    }

    public function test_mydevices_lists_the_trusted_device(): void
    {
        $s = $this->scenario();
        $student = $s['students']['A'];
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();
        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);
        \App\Models\StudentDevice::query()->create([
            'student_id' => $student->id,
            'device_hash' => hash('sha256', 'phone-a'),
            'device_name' => 'هاتف — Android',
            'device_type' => 'mobile',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        $this->pushUpdate($this->message('/mydevices'))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) $request['text'], 'الجهاز المعتمد')
            && str_contains((string) $request['text'], 'هاتف — Android'));

        $this->pushUpdate($this->message('/security_status'))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) $request['text'], 'حالة الأمان'));
    }

    public function test_chat_delivery_sends_mp4_and_explains_when_only_encrypted_stream_exists(): void
    {
        $s = $this->scenario();
        $student = $s['students']['A'];
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();

        $mp4 = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'title' => 'محاضرة MP4',
            'type' => 'video',
            'url' => 'resources/chat-video.mp4',
            'original_filename' => 'chat-video.mp4',
            'processing_status' => 'ready',
            'storage_mode' => SubjectResource::STORAGE_MP4,
        ]);
        Storage::disk('protected_videos')->put($mp4->url, 'fake-mp4-bytes');

        $encrypted = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'title' => 'محاضرة مشفرة',
            'type' => 'video',
            'url' => 'resources/missing-original.mp4',
            'processing_status' => 'ready',
            'storage_mode' => SubjectResource::STORAGE_ENCRYPTED,
        ]);

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $this->pushUpdate($this->callbackUpdate('om:'.$mp4->id.':chat'))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendVideo'));

        $this->pushUpdate($this->callbackUpdate('om:'.$encrypted->id.':chat'))->assertOk();
        Http::assertSent(function ($request) {
            $text = (string) ($request['text'] ?? '');
            $flat = json_encode($request['reply_markup'] ?? []);

            return str_contains($text, 'بث مشفّر')
                && (str_contains((string) $flat, 'web_app') || str_contains((string) $flat, '/telegram/web/'));
        });
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function pushUpdate(array $update): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('telegram.webhook'), $update, [
            'X-Telegram-Bot-Api-Secret-Token' => 'hook-secret',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function message(string $text, int $messageId = 10, int $chatId = 1001, int $fromId = 77): array
    {
        return [
            'update_id' => random_int(1, 999999),
            'message' => [
                'message_id' => $messageId,
                'text' => $text,
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $fromId, 'is_bot' => false],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function callbackUpdate(string $data): array
    {
        return [
            'update_id' => random_int(1, 999999),
            'callback_query' => [
                'id' => 'cb-'.random_int(1, 9999),
                'data' => $data,
                'from' => ['id' => 77, 'is_bot' => false],
                'message' => [
                    'message_id' => 50,
                    'chat' => ['id' => 1001, 'type' => 'private'],
                    'text' => 'prev',
                ],
            ],
        ];
    }
}
