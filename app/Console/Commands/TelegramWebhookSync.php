<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramClient;
use Illuminate\Console\Command;

class TelegramWebhookSync extends Command
{
    protected $signature = 'telegram:webhook:sync
        {--info : Show the currently registered webhook}
        {--remove : Remove the webhook (no polling is started)}
        {--drop-pending : Drop pending updates when removing}';

    protected $description = 'Register, inspect, or remove the Telegram HTTPS webhook';

    public function handle(TelegramClient $telegram): int
    {
        $token = (string) config('telegram.bot_token');
        $secret = (string) config('telegram.webhook_secret');

        if ($token === '') {
            $this->error('Set TELEGRAM_BOT_TOKEN in .env first.');

            return self::FAILURE;
        }

        if ($this->option('info')) {
            $info = $telegram->getWebhookInfo();
            $this->line(json_encode($info, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}');

            return self::SUCCESS;
        }

        if ($this->option('remove')) {
            $telegram->deleteWebhook((bool) $this->option('drop-pending'));
            $this->info('Webhook removed.');

            return self::SUCCESS;
        }

        if ($secret === '') {
            $this->error('Set TELEGRAM_WEBHOOK_SECRET in .env first.');

            return self::FAILURE;
        }

        $url = rtrim((string) config('app.url'), '/').'/api/telegram/webhook';
        if (! str_starts_with($url, 'https://')) {
            $this->warn('Telegram requires HTTPS. APP_URL is currently: '.$url);
        }

        $telegram->setWebhook([
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => false,
        ]);

        $this->info('Webhook registered: '.$url);

        return self::SUCCESS;
    }
}
