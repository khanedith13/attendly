<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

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
            ->where(function ($query): void {
                $query->whereNotNull('selfie_in_path')
                    ->orWhereNotNull('selfie_out_path');
            })
            ->whereHas('registration.event', function ($query) use ($cutoff): void {
                $query->where('events.event_date', '<', $cutoff);
            })
            ->chunkById(200, function ($attendances) use (&$purged): void {
                foreach ($attendances as $attendance) {
                    Storage::disk('local')->delete(array_filter([
                        $attendance->selfie_in_path,
                        $attendance->selfie_out_path,
                    ]));

                    $attendance->update([
                        'selfie_in_path' => null,
                        'selfie_out_path' => null,
                    ]);

                    $purged++;
                }
            });

        $this->components->info("Deleted the selfies of {$purged} attendance record(s).");

        return self::SUCCESS;
    }
}