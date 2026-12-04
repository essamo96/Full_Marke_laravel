<?php

namespace App\Services\Telegram;

use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Student;
use App\Models\SubjectResource;
use App\Models\TelegramAccount;
use App\Support\Library\VideoUploadRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Throwable;

class TelegramBotService
{
    public static function chatVideoMaxBytes(): int
    {
        return VideoUploadRules::mp4MaxBytes();
    }

    public function __construct(
        private readonly TelegramClient $client,
        private readonly TelegramAccess $access,
        private readonly TelegramKeyboard $keyboard,
        private readonly TelegramSettings $settings,
        private readonly TelegramDeviceService $devices,
        private readonly TelegramSessionMonitor $sessions,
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
        $this->sessions->observeWebhook($account, is_array($message['from'] ?? null) ? $message['from'] : [], $text, request());

        if ($text === '/start' || str_starts_with($text, '/start ')) {
            $this->start($account);

            return;
        }

        if ($text === '/logout') {
            $this->beginLogout($account);

            return;
        }

        if ($text === '/mydevices') {
            $this->showDevices($account);

            return;
        }

        if ($text === '/security_status') {
            $this->showSecurityStatus($account);

            return;
        }

        if ($account->state === TelegramAccount::STATE_AWAIT_LOGOUT_OTP) {
            $this->confirmLogout($account, $text, $messageId);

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
                $this->showGroups($account, $student, 1);
            }

            return;
        }

        $this->client->sendMessage($chatId, TelegramCopy::startLoginHint());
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

        if ($callbackId !== '' && $data !== 'noop') {
            try {
                $this->client->answerCallbackQuery($callbackId);
            } catch (Throwable) {
            }
        } elseif ($callbackId !== '') {
            try {
                $this->client->answerCallbackQuery($callbackId);
            } catch (Throwable) {
            }

            return;
        }

        if ($chatId === 0) {
            return;
        }

        $account = $this->account($chatId, $fromId ?: null);
        $this->sessions->observeWebhook(
            $account,
            is_array($callback['from'] ?? null) ? $callback['from'] : [],
            (string) ($callback['data'] ?? 'callback'),
            request()
        );
        $student = $account->student;

        if ($data === 'lo') {
            $this->beginLogout($account);

            return;
        }

        if (! $student || ! $this->guardPaid($account, $student)) {
            return;
        }

        if ($data === 'bg') {
            $this->showGroups($account, $student, 1, $messageId);

            return;
        }

        if (preg_match('/^gp:(\d+)$/', $data, $m)) {
            $this->showGroups($account, $student, (int) $m[1], $messageId);

            return;
        }

        if (preg_match('/^g:(\d+)$/', $data, $m)) {
            $this->showUnits($account, $student, (int) $m[1], 1, $messageId);

            return;
        }

        if (preg_match('/^up:(\d+):(\d+)$/', $data, $m)) {
            $this->showUnits($account, $student, (int) $m[1], (int) $m[2], $messageId);

            return;
        }

        if (preg_match('/^bu:(\d+)$/', $data, $m)) {
            $this->showUnits($account, $student, (int) $m[1], 1, $messageId);

            return;
        }

        if (preg_match('/^u:(\d+):(\d+)$/', $data, $m)) {
            $this->showMaterials($account, $student, (int) $m[1], (int) $m[2], 1, $messageId);

            return;
        }

        if (preg_match('/^ap:(\d+):(\d+):(\d+)$/', $data, $m)) {
            $this->showMaterials($account, $student, (int) $m[1], (int) $m[2], (int) $m[3], $messageId);

            return;
        }

        if (preg_match('/^o:(\d+)$/', $data, $m)) {
            $this->openItem($account, $student, (int) $m[1]);

            return;
        }

        if (preg_match('/^om:(\d+):(mini|ext|chat)$/', $data, $m)) {
            $this->deliver($account, $student, (int) $m[1], $m[2]);
        }
    }

    private function start(TelegramAccount $account): void
    {
        $student = $account->student;
        if ($student && $this->guardPaid($account, $student)) {
            $this->showGroups($account, $student, 1);

            return;
        }

        $account->forceFill([
            'student_id' => null,
            'linked_at' => null,
            'state' => TelegramAccount::STATE_AWAIT_IDENTIFIER,
            'temp_identifier' => null,
        ])->save();

        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::welcome());
    }

    private function receiveIdentifier(TelegramAccount $account, string $identifier): void
    {
        $student = $this->access->findStudentByIdentifier($identifier);
        if (! $student) {
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::identifierNotFound());

            return;
        }

        $account->forceFill([
            'state' => TelegramAccount::STATE_AWAIT_PASSWORD,
            'temp_identifier' => $identifier,
        ])->save();

        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::askPassword());
    }

    private function receivePassword(TelegramAccount $account, string $password, int $messageId): void
    {
        if ($messageId > 0) {
            $this->client->deleteMessage($account->telegram_chat_id, $messageId);
        }

        $limitKey = 'telegram-login:'.$account->telegram_chat_id;
        $max = max(1, (int) config('telegram.logout_otp_max_attempts', 3));
        $decay = max(60, (int) config('telegram.logout_otp_decay_seconds', 600));
        if (RateLimiter::tooManyAttempts($limitKey, $max)) {
            $seconds = RateLimiter::availableIn($limitKey);
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::tooManyAttempts($seconds));
            $account->clearLoginState();

            return;
        }

        $student = $this->access->findStudentByIdentifier((string) $account->temp_identifier);
        if (! $student || ! $this->access->credentialsMatch($student, $password)) {
            RateLimiter::hit($limitKey, $decay);
            $account->forceFill([
                'state' => TelegramAccount::STATE_AWAIT_IDENTIFIER,
                'temp_identifier' => null,
            ])->save();
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::badCredentials());

            return;
        }

        RateLimiter::clear($limitKey);

        $blocked = $this->access->accountIsUsable($student);
        if ($blocked) {
            $account->clearLoginState();
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::e($blocked));

            return;
        }

        if (! $this->access->hasPaidAccess($student)) {
            $account->clearLoginState();
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::unpaid($student->load('registrations')));

            return;
        }

        if (! $this->link($account, $student)) {
            return;
        }

        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::linkedHello($student));
        $this->showGroups($account, $student, 1);
    }

    private function link(TelegramAccount $account, Student $student): bool
    {
        $taken = TelegramAccount::query()
            ->where('student_id', $student->id)
            ->where('id', '!=', $account->id)
            ->exists();

        $foreignTelegram = $student->telegram_user_id
            && (int) $student->telegram_user_id !== (int) $account->telegram_user_id;

        if ($taken || $foreignTelegram) {
            $account->clearLoginState();
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::telegramAlreadyLinked());

            return false;
        }

        $account->forceFill([
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'temp_identifier' => null,
            'linked_at' => now(),
        ])->save();

        if (! $student->telegram_user_id && $account->telegram_user_id) {
            $student->forceFill(['telegram_user_id' => $account->telegram_user_id])->save();
        }

        return true;
    }

    private function beginLogout(TelegramAccount $account): void
    {
        if (! $account->isLinked()) {
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::loggedOut());

            return;
        }

        $limitKey = 'telegram-logout-otp:'.$account->telegram_chat_id;
        $max = max(1, (int) config('telegram.logout_otp_max_attempts', 3));
        $decay = max(60, (int) config('telegram.logout_otp_decay_seconds', 600));
        if (RateLimiter::tooManyAttempts($limitKey, $max)) {
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::tooManyAttempts(RateLimiter::availableIn($limitKey)));

            return;
        }

        RateLimiter::hit($limitKey, $decay);
        $code = (string) random_int(100000, 999999);
        $minutes = max(1, (int) config('telegram.logout_otp_minutes', 2));
        Cache::put($this->logoutOtpKey($account), Hash::make($code), now()->addMinutes($minutes));

        $account->forceFill(['state' => TelegramAccount::STATE_AWAIT_LOGOUT_OTP])->save();
        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::logoutOtpPrompt($minutes));
        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::logoutOtpCode($code));
    }

    private function confirmLogout(TelegramAccount $account, string $code, int $messageId): void
    {
        if ($messageId > 0) {
            $this->client->deleteMessage($account->telegram_chat_id, $messageId);
        }

        $cached = Cache::get($this->logoutOtpKey($account));
        if (! is_string($cached) || ! Hash::check(trim($code), $cached)) {
            $account->forceFill(['state' => TelegramAccount::STATE_IDLE])->save();
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::logoutOtpInvalid());

            return;
        }

        Cache::forget($this->logoutOtpKey($account));
        $student = $account->student;
        if ($student) {
            $this->devices->unbindForLogout($student);
        }
        $account->unlink();
        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::loggedOut());
    }

    private function showDevices(TelegramAccount $account): void
    {
        $student = $account->student;
        if (! $student || ! $this->guardPaid($account, $student)) {
            return;
        }

        $device = $this->devices->activeDevice($student);
        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::myDevices($device));
    }

    private function showSecurityStatus(TelegramAccount $account): void
    {
        $student = $account->student;
        if (! $student || ! $this->guardPaid($account, $student)) {
            return;
        }

        $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::securityStatus($account->fresh() ?? $account));
    }

    private function logoutOtpKey(TelegramAccount $account): string
    {
        return 'tg:logout-otp:'.$account->telegram_chat_id;
    }

    private function guardPaid(TelegramAccount $account, Student $student): bool
    {
        $blocked = $this->access->accountIsUsable($student);
        if ($blocked) {
            $account->unlink();
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::e($blocked));

            return false;
        }

        if (! $this->access->hasPaidAccess($student)) {
            $account->unlink();
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::unpaid($student->load('registrations')));

            return false;
        }

        return true;
    }

    private function showGroups(TelegramAccount $account, Student $student, int $page = 1, int $messageId = 0): void
    {
        $groups = $this->access->eligibleGroups($student);
        if ($groups->isEmpty()) {
            $this->reply($account, TelegramCopy::noGroups(), $messageId);

            return;
        }

        [$slice, $page, $pages] = TelegramKeyboard::paginate($groups, $page);
        $this->reply(
            $account,
            TelegramCopy::groups($student, $slice, $page, $pages),
            $messageId,
            $this->keyboard->groups($groups, $page)
        );
    }

    private function showUnits(TelegramAccount $account, Student $student, int $groupId, int $page = 1, int $messageId = 0): void
    {
        $group = Group::query()->find($groupId);
        if (! $group || ! $this->access->registrationForGroup($student, $group)) {
            $this->reply($account, TelegramCopy::groupUnavailable(), $messageId);

            return;
        }

        $units = $this->access->unitsForGroup($student, $group);
        [$slice, $page, $pages] = TelegramKeyboard::paginate($units, $page);

        $this->reply(
            $account,
            TelegramCopy::units($group, $slice, $page, $pages),
            $messageId,
            $this->keyboard->units($group, $units, $page)
        );
    }

    private function showMaterials(TelegramAccount $account, Student $student, int $groupId, int $unitId, int $page = 1, int $messageId = 0): void
    {
        $group = Group::query()->find($groupId);
        $unit = EducationalUnit::query()->find($unitId);
        if (! $group || ! $unit || ! $this->access->registrationForGroup($student, $group)) {
            $this->reply($account, TelegramCopy::contentUnavailable(), $messageId);

            return;
        }

        $materials = $this->access->materialsForUnit($student, $group, $unit);
        if ($materials->isEmpty()) {
            $this->showUnits($account, $student, $groupId, 1, $messageId);

            return;
        }

        [$slice, $page, $pages] = TelegramKeyboard::paginate($materials, $page);
        $this->reply(
            $account,
            TelegramCopy::materials($unit, $slice, $page, $pages),
            $messageId,
            $this->keyboard->materials($group, $unit, $materials, $page)
        );
    }

    private function openItem(TelegramAccount $account, Student $student, int $resourceId): void
    {
        $resource = SubjectResource::query()->find($resourceId);
        if (! $resource || ! $this->access->canAccessResource($student, $resource)) {
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::contentUnavailable());

            return;
        }

        if (! $resource->isVideo() && ! $this->keyboard->opensPlayer($resource)) {
            $this->deliver($account, $student, $resourceId, 'mini');

            return;
        }

        $mode = $this->settings->videoOpenMode();
        $mapped = match ($mode) {
            TelegramSettings::OPEN_EXTERNAL => 'ext',
            TelegramSettings::OPEN_CHAT => 'chat',
            TelegramSettings::OPEN_CHOICE => 'choice',
            default => 'mini',
        };

        if ($mapped === 'choice') {
            $this->client->sendMessage(
                $account->telegram_chat_id,
                TelegramCopy::openChoice($resource),
                ['reply_markup' => $this->keyboard->openModes($resource, ['mini', 'ext', 'chat'])]
            );

            return;
        }

        $this->deliver($account, $student, $resourceId, $mapped);
    }

    private function deliver(TelegramAccount $account, Student $student, int $resourceId, string $mode): void
    {
        $resource = SubjectResource::query()->find($resourceId);
        if (! $resource || ! $this->access->canAccessResource($student, $resource)) {
            $this->client->sendMessage($account->telegram_chat_id, TelegramCopy::contentUnavailable());

            return;
        }

        $chatId = (int) $account->telegram_chat_id;

        if ($mode === 'chat') {
            $this->sendChatVideo($account, $student, $resource);

            return;
        }

        if ($mode === 'ext') {
            $this->client->sendMessage(
                $chatId,
                TelegramCopy::openBrowser($resource),
                ['reply_markup' => $this->keyboard->browserButton($student, $chatId, $resource)]
            );

            return;
        }

        $this->client->sendMessage(
            $chatId,
            TelegramCopy::openMiniApp($resource),
            ['reply_markup' => $this->keyboard->miniAppButton($student, $chatId, $resource)]
        );
    }

    private function sendChatVideo(TelegramAccount $account, Student $student, SubjectResource $resource): void
    {
        $chatId = (int) $account->telegram_chat_id;

        if (! $resource->hasSendableMp4()) {
            $this->client->sendMessage(
                $chatId,
                TelegramCopy::noMp4ForChat($resource),
                ['reply_markup' => $this->keyboard->fallbackOpen($student, $chatId, $resource)]
            );

            return;
        }

        $absolute = Storage::disk('protected_videos')->path((string) $resource->url);
        $size = is_file($absolute) ? (int) filesize($absolute) : 0;
        $filename = $resource->original_filename ?: basename((string) $resource->url);
        if ($size < 1 || $size > self::chatVideoMaxBytes() || ! str_ends_with(strtolower($filename), '.mp4')) {
            $this->client->sendMessage(
                $chatId,
                TelegramCopy::videoTooLargeForChat(),
                ['reply_markup' => $this->keyboard->fallbackOpen($student, $chatId, $resource)]
            );

            return;
        }

        try {
            $this->client->sendVideo(
                $chatId,
                $absolute,
                $filename,
                TelegramCopy::chatCaption($resource),
            );
        } catch (Throwable) {
            $this->client->sendMessage(
                $chatId,
                TelegramCopy::sendVideoFailed(),
                ['reply_markup' => $this->keyboard->fallbackOpen($student, $chatId, $resource)]
            );
        }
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
