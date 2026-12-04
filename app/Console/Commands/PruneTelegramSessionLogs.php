<?php

namespace App\Console\Commands;

use App\Models\TelegramSessionLog;
use Illuminate\Console\Command;

class PruneTelegramSessionLogs extends Command
{
    protected $signature = 'telegram:prune-session-logs';

    protected $description = 'Delete telegram session logs older than the configured retention window';

    public function handle(): int
    {
        $deleted = (new TelegramSessionLog)->pruneAll();
        $this->info('Pruned '.$deleted.' telegram session logs.');

        return self::SUCCESS;
    }
}
