<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TelegramClient
{
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function call(string $method, array $params = []): array
    {
        $token = (string) config('telegram.bot_token');
        if ($token === '') {
            throw new RuntimeException('Telegram bot token is not configured.');
        }

        $response = Http::connectTimeout((int) config('telegram.http_connect_timeout', 3))
            ->timeout((int) config('telegram.http_timeout', 8))
            ->acceptJson()
            ->asJson()
            ->post('https://api.telegram.org/bot'.$token.'/'.$method, $params);

        return $this->parseResponse($method, $response->status(), $response->json(), function () use ($response) {
            $response->throw();
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function sendMessage(int|string $chatId, string $text, array $extra = []): array
    {
        return $this->call('sendMessage', $this->withProtection([
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ], $extra));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function editMessageText(int|string $chatId, int $messageId, string $text, array $extra = []): array
    {
        return $this->call('editMessageText', array_merge([
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ], $extra));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function sendVideo(int|string $chatId, string $absolutePath, string $filename, ?string $caption = null, array $extra = []): array
    {
        $token = (string) config('telegram.bot_token');
        if ($token === '') {
            throw new RuntimeException('Telegram bot token is not configured.');
        }

        $protect = array_key_exists('protect_content', $extra)
            ? (bool) $extra['protect_content']
            : app(TelegramSettings::class)->protectContent();
        unset($extra['protect_content']);

        $fields = array_filter([
            'chat_id' => $chatId,
            'caption' => $caption,
            'parse_mode' => $caption ? 'HTML' : null,
            'supports_streaming' => 'true',
            'protect_content' => $protect ? 'true' : 'false',
        ], fn ($value) => $value !== null && $value !== '');

        $handle = fopen($absolutePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Could not read the video file for Telegram.');
        }

        $timeout = max(30, (int) config('telegram.http_timeout', 8), (int) config('telegram.send_video_timeout', 120));
        $response = Http::connectTimeout(10)
            ->timeout($timeout)
            ->attach('video', $handle, $filename)
            ->post('https://api.telegram.org/bot'.$token.'/sendVideo', $fields + $extra);

        return $this->parseResponse('sendVideo', $response->status(), $response->json(), function () use ($response) {
            $response->throw();
        });
    }

    public function answerCallbackQuery(string $callbackId, string $text = '', bool $alert = false): array
    {
        $params = ['callback_query_id' => $callbackId];
        if ($text !== '') {
            $params['text'] = $text;
            $params['show_alert'] = $alert;
        }

        return $this->call('answerCallbackQuery', $params);
    }

    public function deleteMessage(int|string $chatId, int $messageId): void
    {
        try {
            $this->call('deleteMessage', [
                'chat_id' => $chatId,
                'message_id' => $messageId,
            ]);
        } catch (\Throwable) {
            // The bot may lack delete rights in some clients; never block login on this.
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function setWebhook(array $params): array
    {
        return $this->call('setWebhook', $params);
    }

    public function deleteWebhook(bool $dropPending = false): array
    {
        return $this->call('deleteWebhook', [
            'drop_pending_updates' => $dropPending,
        ]);
    }

    public function getWebhookInfo(): array
    {
        return $this->call('getWebhookInfo');
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function withProtection(array $base, array $extra): array
    {
        $params = array_merge($base, $extra);
        if (! array_key_exists('protect_content', $params)) {
            $params['protect_content'] = app(TelegramSettings::class)->protectContent();
        }

        return $params;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function parseResponse(string $method, int $status, mixed $payload, callable $throwHttp): array
    {
        if ($status < 200 || $status >= 300) {
            Log::warning('Telegram API HTTP error', [
                'method' => $method,
                'status' => $status,
                'description' => is_array($payload) ? ($payload['description'] ?? null) : null,
            ]);

            try {
                $throwHttp();
            } catch (RequestException $e) {
                throw $e;
            }
        }

        if (! is_array($payload) || empty($payload['ok'])) {
            Log::warning('Telegram API rejected the call', [
                'method' => $method,
                'description' => is_array($payload) ? ($payload['description'] ?? null) : null,
            ]);

            throw new RuntimeException('Telegram API call failed: '.$method);
        }

        return is_array($payload['result'] ?? null) ? $payload['result'] : ['result' => $payload['result'] ?? true];
    }
}
