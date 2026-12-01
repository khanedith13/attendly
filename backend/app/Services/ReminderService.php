<?php

namespace App\Services;

use App\Models\Registration;
use App\Notifications\EventReminderNotification;
use Illuminate\Support\Collection;
use Throwable;

class ReminderService
{
    /**
     * How long before an event starts the automatic reminder goes out.
     */
    public const WINDOW_HOURS = 24;

    private const CHUNK_SIZE = 200;

    /**
     * Email every registered student whose approved event starts within the
     * next WINDOW_HOURS and who has not been reminded yet.
     *
     * Returns how many students were emailed. A registration is only marked
     * as reminded after its email was handed to the mail driver, so a mail
     * problem is retried on the next run and sending twice never happens.
     */
    public function sendDue(): int
    {
        $now = now();
        $windowEnd = $now->copy()->addHours(self::WINDOW_HOURS);
        $sent = 0;

        Registration::query()
            ->with(['event', 'user'])
            ->where('status', 'registered')
            ->whereNull('reminder_sent_at')
            ->whereHas('event', function ($query) use ($now, $windowEnd): void {
                $query
                    ->openToStudents()
                    ->whereBetween('events.event_date', [
                        $now->toDateString(),
                        $windowEnd->toDateString(),
                    ]);
            })
            ->chunkById(self::CHUNK_SIZE, function ($registrations) use ($now, $windowEnd, &$sent): void {
                foreach ($registrations as $registration) {
                    $startsAt = $registration->event->starts_at;

                    if ($startsAt->lte($now) || $startsAt->gt($windowEnd)) {
                        continue;
                    }

                    if ($this->remind($registration, null, false)) {
                        $registration->forceFill(['reminder_sent_at' => now()])->save();
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    /**
     * Email an organizer's own message to every registered student of the
     * given events. The emails are queued so a large roster never holds up
     * the organizer's request.
     *
     * Returns how many students were emailed.
     *
     * @param  Collection<int, \App\Models\Event>  $events
     */
    public function sendFromOrganizer(Collection $events, string $message): int
    {
        $sent = 0;

        Registration::query()
            ->with(['event', 'user'])
            ->where('status', 'registered')
            ->whereIn('event_id', $events->pluck('id'))
            ->chunkById(self::CHUNK_SIZE, function ($registrations) use ($message, &$sent): void {
                foreach ($registrations as $registration) {
                    if ($this->remind($registration, $message, true)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    /**
     * Email one registration's student, unless the account is not active or
     * the student turned reminders off. A mail problem is logged and never
     * stops the rest of the run.
     */
    private function remind(Registration $registration, ?string $message, bool $queued): bool
    {
        $student = $registration->user;
        $event = $registration->event;

        if ($student->status !== 'active' || ! $student->wantsReminders()) {
            return false;
        }

        $notification = new EventReminderNotification(
            $event->title,
            $event->venue,
            $event->schedule_text,
            $message,
        );

        try {
            if ($queued) {
                $student->notify($notification);
            } else {
                $student->notifyNow($notification);
            }
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }
}