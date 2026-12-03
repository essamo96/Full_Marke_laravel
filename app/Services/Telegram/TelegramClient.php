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

        if (! $response->successful()) {
            Log::warning('Telegram API HTTP error', [
                'method' => $method,
                'status' => $response->status(),
            ]);

            try {
                $response->throw();
            } catch (RequestException $e) {
                throw $e;
            }
        }

        $payload = $response->json();
        if (! is_array($payload) || empty($payload['ok'])) {
            Log::warning('Telegram API rejected the call', [
                'method' => $method,
                'description' => is_array($payload) ? ($payload['description'] ?? null) : null,
            ]);

            throw new RuntimeException('Telegram API call failed: '.$method);
        }

        return is_array($payload['result'] ?? null) ? $payload['result'] : ['result' => $payload['result'] ?? true];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function sendMessage(int|string $chatId, string $text, array $extra = []): array
    {
        return $this->call('sendMessage', array_merge([
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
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
        ], $extra));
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
}
