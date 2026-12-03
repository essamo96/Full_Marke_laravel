<?php

namespace App\Services\Telegram;

use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Student;
use App\Models\TelegramAccount;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class TelegramBotService
{
    public function __construct(
        private readonly TelegramClient $client,
        private readonly TelegramAccess $access,
        private readonly TelegramKeyboard $keyboard,
    ) {}

    /**
     * @param  array<string, mixed>  $update
     */
    public function handle(array $update): void
    {
        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            $this->handleCallback($update['callback_query']);

            return;
        }

        if (isset($update['message']) && is_array($update['message'])) {
            $this->handleMessage($update['message']);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function handleMessage(array $message): void
    {
        $chatId = (int) data_get($message, 'chat.id');
        $fromId = (int) data_get($message, 'from.id');
        $text = trim((string) ($message['text'] ?? ''));
        $messageId = (int) ($message['message_id'] ?? 0);

        if ($chatId === 0) {
            return;
        }

        $account = $this->account($chatId, $fromId ?: null);

        if ($text === '/start' || str_starts_with($text, '/start ')) {
            $this->start($account);

            return;
        }

        if ($text === '/logout') {
            $this->logout($account);

            return;
        }

        if ($account->state === TelegramAccount::STATE_AWAIT_IDENTIFIER) {
            $this->receiveIdentifier($account, $text);

            return;
        }

        if ($account->state === TelegramAccount::STATE_AWAIT_PASSWORD) {
            $this->receivePassword($account, $text, $messageId);

            return;
        }

        if ($account->isLinked()) {
            $student = $account->student;
            if ($student && $this->guardPaid($account, $student)) {
                $this->showGroups($account, $student, 'اختر مجموعتك:');
            }

            return;
        }

        $this->client->sendMessage($chatId, 'ابدأ بتسجيل الدخول عبر /start');
    }

    /**
     * @param  array<string, mixed>  $callback
     */
    private function handleCallback(array $callback): void
    {
        $callbackId = (string) ($callback['id'] ?? '');
        $data = (string) ($callback['data'] ?? '');
        $chatId = (int) data_get($callback, 'message.chat.id', data_get($callback, 'from.id'));
        $fromId = (int) data_get($callback, 'from.id');
        $messageId = (int) data_get($callback, 'message.message_id');

        if ($callbackId !== '') {
            try {
                $this->client->answerCallbackQuery($callbackId);
            } catch (Throwable) {
            }
        }

        if ($chatId === 0) {
            return;
        }

        $account = $this->account($chatId, $fromId ?: null);
        $student = $account->student;

        if ($data === 'lo') {
            $this->logout($account);

            return;
        }

        if (! $student || ! $this->guardPaid($account, $student)) {
            return;
        }

        if ($data === 'bg') {
            $this->showGroups($account, $student, 'اختر مجموعتك:', $messageId);

            return;
        }

        if (preg_match('/^g:(\d+)$/', $data, $m)) {
            $this->showUnits($account, $student, (int) $m[1], $messageId);

            return;
        }

        if (preg_match('/^bu:(\d+)$/', $data, $m)) {
            $this->showUnits($account, $student, (int) $m[1], $messageId);

            return;
        }

        if (preg_match('/^u:(\d+):(\d+)$/', $data, $m)) {
            $this->showMaterials($account, $student, (int) $m[1], (int) $m[2], $messageId);
        }
    }

    private function start(TelegramAccount $account): void
    {
        $student = $account->student;
        if ($student && $this->guardPaid($account, $student)) {
            $this->showGroups($account, $student, "مرحباً {$student->full_name_ar}\nاختر مجموعتك:");

            return;
        }

        $account->forceFill([
            'student_id' => null,
            'linked_at' => null,
            'state' => TelegramAccount::STATE_AWAIT_IDENTIFIER,
            'temp_identifier' => null,
        ])->save();

        $this->client->sendMessage(
            $account->telegram_chat_id,
            "مرحباً بك في أكاديمية العلامة الكاملة.\nأرسل بريدك الإلكتروني أو رقم هاتفك أو الرقم الوطني للتحقق من حساب الطالب."
        );
    }

    private function receiveIdentifier(TelegramAccount $account, string $identifier): void
    {
        $student = $this->access->findStudentByIdentifier($identifier);
        if (! $student) {
            $this->client->sendMessage($account->telegram_chat_id, 'لم يُعثر على حساب بهذه البيانات. أعد إرسال البريد أو رقم الهاتف.');

            return;
        }

        $account->forceFill([
            'state' => TelegramAccount::STATE_AWAIT_PASSWORD,
            'temp_identifier' => $identifier,
        ])->save();

        $this->client->sendMessage($account->telegram_chat_id, 'أرسل كلمة المرور الآن. سيتم حذف الرسالة فوراً من المحادثة.');
    }

    private function receivePassword(TelegramAccount $account, string $password, int $messageId): void
    {
        if ($messageId > 0) {
            $this->client->deleteMessage($account->telegram_chat_id, $messageId);
        }

        $limitKey = 'telegram-login:'.$account->telegram_chat_id;
        if (RateLimiter::tooManyAttempts($limitKey, 5)) {
            $seconds = RateLimiter::availableIn($limitKey);
            $this->client->sendMessage($account->telegram_chat_id, 'محاولات كثيرة. انتظر '.ceil($seconds / 60).' دقيقة ثم أعد /start.');
            $account->clearLoginState();

            return;
        }

        $student = $this->access->findStudentByIdentifier((string) $account->temp_identifier);
        if (! $student || ! $this->access->credentialsMatch($student, $password)) {
            RateLimiter::hit($limitKey, 900);
            $account->forceFill([
                'state' => TelegramAccount::STATE_AWAIT_IDENTIFIER,
                'temp_identifier' => null,
            ])->save();
            $this->client->sendMessage($account->telegram_chat_id, 'بيانات الدخول غير صحيحة. أرسل البريد أو رقم الهاتف من جديد.');

            return;
        }

        RateLimiter::clear($limitKey);

        $blocked = $this->access->accountIsUsable($student);
        if ($blocked) {
            $account->clearLoginState();
            $this->client->sendMessage($account->telegram_chat_id, $blocked);

            return;
        }

        if (! $this->access->hasPaidAccess($student)) {
            $account->clearLoginState();
            $this->client->sendMessage($account->telegram_chat_id, $this->access->unpaidMessage($student->load('registrations')));

            return;
        }

        $this->link($account, $student);
        $this->showGroups($account, $student, "تم الربط بنجاح. مرحباً {$student->full_name_ar}\nاختر مجموعتك:");
    }

    private function link(TelegramAccount $account, Student $student): void
    {
        TelegramAccount::query()
            ->where('student_id', $student->id)
            ->where('id', '!=', $account->id)
            ->get()
            ->each(function (TelegramAccount $other) {
                $chatId = $other->telegram_chat_id;
                $other->unlink();
                try {
                    $this->client->sendMessage($chatId, 'تم فك ربط هذا الحساب لأن الطالب سجّل الدخول من محادثة أخرى.');
                } catch (Throwable) {
                }
            });

        $account->forceFill([
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'temp_identifier' => null,
            'linked_at' => now(),
        ])->save();
    }

    private function logout(TelegramAccount $account): void
    {
        $account->unlink();
        $this->client->sendMessage($account->telegram_chat_id, 'تم فك الربط. أرسل /start لتسجيل الدخول مرة أخرى.');
    }

    private function guardPaid(TelegramAccount $account, Student $student): bool
    {
        $blocked = $this->access->accountIsUsable($student);
        if ($blocked) {
            $account->unlink();
            $this->client->sendMessage($account->telegram_chat_id, $blocked);

            return false;
        }

        if (! $this->access->hasPaidAccess($student)) {
            $account->unlink();
            $this->client->sendMessage($account->telegram_chat_id, $this->access->unpaidMessage($student->load('registrations')));

            return false;
        }

        return true;
    }

    private function showGroups(TelegramAccount $account, Student $student, string $text, int $messageId = 0): void
    {
        $groups = $this->access->eligibleGroups($student);
        if ($groups->isEmpty()) {
            $this->reply($account, 'لا توجد مجموعات مفعّلة مرتبطة بحسابك حالياً.', $messageId);

            return;
        }

        $this->reply($account, $text, $messageId, $this->keyboard->groups($groups));
    }

    private function showUnits(TelegramAccount $account, Student $student, int $groupId, int $messageId = 0): void
    {
        $group = Group::query()->find($groupId);
        if (! $group || ! $this->access->registrationForGroup($student, $group)) {
            $this->reply($account, 'هذه المجموعة غير متاحة لك.', $messageId);

            return;
        }

        $units = $this->access->unitsForGroup($student, $group);
        if ($units->isEmpty()) {
            $this->reply(
                $account,
                'لا توجد وحدات أو مرفقات ظاهرة في هذه المجموعة حالياً.',
                $messageId,
                $this->keyboard->units($group, collect())
            );

            return;
        }

        $this->reply($account, 'وحدات مجموعة «'.$group->name.'»:', $messageId, $this->keyboard->units($group, $units));
    }

    private function showMaterials(TelegramAccount $account, Student $student, int $groupId, int $unitId, int $messageId = 0): void
    {
        $group = Group::query()->find($groupId);
        $unit = EducationalUnit::query()->find($unitId);
        if (! $group || ! $unit || ! $this->access->registrationForGroup($student, $group)) {
            $this->reply($account, 'هذا المحتوى غير متاح لك.', $messageId);

            return;
        }

        $materials = $this->access->materialsForUnit($student, $group, $unit);
        if ($materials->isEmpty()) {
            $this->reply(
                $account,
                'لا توجد مرفقات في هذه الوحدة.',
                $messageId,
                $this->keyboard->units($group, $this->access->unitsForGroup($student, $group))
            );

            return;
        }

        $this->reply(
            $account,
            'مرفقات وحدة «'.$unit->name.'» — الفيديو يفتح داخل تطبيق مصغّر محمي:',
            $messageId,
            $this->keyboard->materials($student, (int) $account->telegram_chat_id, $group, $materials)
        );
    }

    /**
     * @param  array<string, mixed>|null  $markup
     */
    private function reply(TelegramAccount $account, string $text, int $messageId = 0, ?array $markup = null): void
    {
        $extra = $markup ? ['reply_markup' => $markup] : [];

        if ($messageId > 0) {
            try {
                $this->client->editMessageText($account->telegram_chat_id, $messageId, $text, $extra);

                return;
            } catch (Throwable) {
            }
        }

        $this->client->sendMessage($account->telegram_chat_id, $text, $extra);
    }

    private function account(int $chatId, ?int $userId): TelegramAccount
    {
        $account = TelegramAccount::query()->firstOrCreate(
            ['telegram_chat_id' => $chatId],
            [
                'telegram_user_id' => $userId,
                'state' => TelegramAccount::STATE_IDLE,
            ]
        );

        $account->forceFill([
            'telegram_user_id' => $userId ?: $account->telegram_user_id,
            'last_seen_at' => now(),
        ])->save();

        return $account->fresh(['student']);
    }
}
