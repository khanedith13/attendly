<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminLoginCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        private readonly int $minutes,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Attendly login code')
            ->greeting('Hello!')
            ->line('Use this code to finish logging in to Attendly:')
            ->line($this->code)
            ->line("The code expires in {$this->minutes} minutes.")
            ->line('If you did not try to log in, change your password.');
    }
}