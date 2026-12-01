<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventFlaggedNotification extends Notification
{
    public function __construct(
        private readonly string $eventTitle,
        private readonly string $organizerName,
        private readonly string $reason,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/admin/events';

        return (new MailMessage)
            ->subject('An event was flagged')
            ->greeting('Hello!')
            ->line("The event \"{$this->eventTitle}\" by {$this->organizerName} was flagged.")
            ->line("Reason: {$this->reason}")
            ->action('View events', $url);
    }
}