<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RegistrationConfirmationNotification extends Notification
{
    public function __construct(
        private readonly string $eventTitle,
        private readonly string $venue,
        private readonly string $schedule,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/student/registrations';

        return (new MailMessage)
            ->subject("You are registered: {$this->eventTitle}")
            ->greeting("Hello {$notifiable->name}!")
            ->line("You are registered for \"{$this->eventTitle}\".")
            ->line("When: {$this->schedule}")
            ->line("Where: {$this->venue}")
            ->line('On the day, scan the event\'s check-in QR code when you arrive and its check-out QR code when you leave. A selfie is required for both.')
            ->action('View my registrations', $url)
            ->line('If you can no longer attend, please cancel your registration before the event starts.');
    }
}