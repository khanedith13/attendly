<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewOrganizerApplicationNotification extends Notification
{
    public function __construct(
        private readonly string $organizerName,
        private readonly string $organizerEmail,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/admin/organizers';

        return (new MailMessage)
            ->subject('New organizer application')
            ->greeting('Hello!')
            ->line("{$this->organizerName} ({$this->organizerEmail}) applied for an organizer account and is waiting for approval.")
            ->action('Review applications', $url);
    }
}