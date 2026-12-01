<?php

namespace App\Console\Commands;

use App\Services\ReminderService;
use Illuminate\Console\Command;

class SendEventReminders extends Command
{
    protected $signature = 'events:send-reminders';

    protected $description = 'Email registered students a reminder before their event starts';

    public function handle(ReminderService $reminders): int
    {
        $count = $reminders->sendDue();

        $this->components->info("Sent {$count} event reminder(s).");

        return self::SUCCESS;
    }
}