<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent immediately by the scheduled reminder command (notifyNow) and queued
 * when an organizer emails a whole roster, so a large event never makes the
 * organizer's request wait on the mail server.
 */
class EventReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $eventTitle,
        private readonly string $venue,
        private readonly string $schedule,
        private readonly ?string $organizerMessage = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = rtrim((string) config('app.frontend_url'), '/');

        $mail = (new MailMessage)
            ->subject("Reminder: {$this->eventTitle}")
            ->greeting("Hello {$notifiable->name}!")
            ->line("This is a reminder that you are registered for \"{$this->eventTitle}\".")
            ->line("When: {$this->schedule}")
            ->line("Where: {$this->venue}");

        if ($this->organizerMessage !== null) {
            $mail->line('Message from the organizer:')
                ->line($this->organizerMessage);
        }

        return $mail
            ->action('View my registrations', $frontendUrl.'/student/registrations')
            ->line('You can turn event reminders off under My Account in Attendly.');
    }
}