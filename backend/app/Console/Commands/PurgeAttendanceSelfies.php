<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\AttendanceSelfie;
use Illuminate\Console\Command;

class PurgeAttendanceSelfies extends Command
{
    protected $signature = 'attendance:purge-selfies';

    protected $description = 'Delete attendance selfies of events that took place more than the retention period ago';

    public function handle(): int
    {
        $days = (int) config('attendly.selfie_retention_days');

        if ($days < 1) {
            $this->components->error('SELFIE_RETENTION_DAYS must be at least 1.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days)->toDateString();
        $purged = 0;

        Attendance::query()
            ->whereHas('selfies')
            ->whereHas('registration.event', function ($query) use ($cutoff): void {
                $query->where('events.event_date', '<', $cutoff);
            })
            ->chunkById(200, function ($attendances) use (&$purged): void {
                AttendanceSelfie::query()
                    ->whereIn('attendance_id', $attendances->modelKeys())
                    ->delete();

                $purged += $attendances->count();
            });

        $this->components->info("Deleted the selfies of {$purged} attendance record(s).");

        return self::SUCCESS;
    }
}