<?php

namespace App\Services;

use App\Models\Registration;
use Illuminate\Support\Facades\DB;

class AbsenceService
{
    private const CHUNK_SIZE = 500;

    public function __construct(
        private readonly SettingsService $settings,
    ) {
    }

    /**
     * Record an "absent" attendance for every active registration that never
     * checked in to an approved event that has already ended.
     *
     * Returns how many registrations were marked absent. Registrations that
     * already have an attendance row are never touched, so running this again
     * is safe.
     */
    public function markNoShows(): int
    {
        if (! $this->settings->bool('auto_mark_absent')) {
            return 0;
        }

        $now = now();
        $today = $now->toDateString();
        $timeNow = $now->format('H:i:s');
        $marked = 0;

        Registration::query()
            ->where('status', 'registered')
            ->whereDoesntHave('attendance')
            ->whereHas('event', function ($query) use ($today, $timeNow): void {
                $query
                    ->whereIn('events.status', ['published', 'ongoing', 'completed'])
                    ->where('events.review_status', 'approved')
                    ->where(function ($ended) use ($today, $timeNow): void {
                        $ended
                            ->where('events.event_date', '<', $today)
                            ->orWhere(function ($endedToday) use ($today, $timeNow): void {
                                $endedToday
                                    ->where('events.event_date', $today)
                                    ->where('events.end_time', '<', $timeNow);
                            });
                    });
            })
            ->select('registrations.id')
            ->chunkById(self::CHUNK_SIZE, function ($registrations) use ($now, &$marked): void {
                $rows = $registrations
                    ->map(fn (Registration $registration): array => [
                        'registration_id' => $registration->id,
                        'time_in' => null,
                        'time_out' => null,
                        'attendance_status' => 'absent',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->all();

                // insertOrIgnore keeps the unique registration_id rule safe if a
                // row appears between the read above and this write.
                $marked += DB::table('attendances')->insertOrIgnore($rows);
            });

        return $marked;
    }
}