<?php

namespace App\Services;

use App\Models\Registration;
use App\Notifications\RegistrationConfirmationNotification;
use Throwable;

class StudentEmails
{
    /**
     * Email the student a receipt for a new registration when the organizer
     * left "Send confirmation email" on for the event.
     *
     * A mail problem is logged and never blocks the registration itself.
     */
    public function registrationConfirmed(Registration $registration): void
    {
        $event = $registration->event;

        if (! $event->send_confirmation_email) {
            return;
        }

        try {
            $registration->user->notify(new RegistrationConfirmationNotification(
                $event->title,
                $event->venue,
                $event->schedule_text,
            ));
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        // The event is already close, so this email doubles as the reminder
        // and the student is not emailed again a few minutes later.
        if ($event->starts_at->lte(now()->addHours(ReminderService::WINDOW_HOURS))) {
            $registration->forceFill(['reminder_sent_at' => now()])->save();
        }
    }
}