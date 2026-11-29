<?php

namespace App\Console\Commands;

use App\Services\AbsenceService;
use App\Services\SettingsService;
use Illuminate\Console\Command;

class MarkAbsentAttendances extends Command
{
    protected $signature = 'attendance:mark-absent';

    protected $description = 'Mark registered students who never checked in as absent once an event has ended';

    public function handle(AbsenceService $absences, SettingsService $settings): int
    {
        if (! $settings->bool('auto_mark_absent')) {
            $this->components->info('Auto-mark absent is turned off in the admin settings.');

            return self::SUCCESS;
        }

        $count = $absences->markNoShows();

        $this->components->info("Marked {$count} registration(s) as absent.");

        return self::SUCCESS;
    }
}