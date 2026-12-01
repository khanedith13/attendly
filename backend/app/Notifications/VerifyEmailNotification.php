<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerifyEmailNotification extends Notification
{
    public const EXPIRE_MINUTES = 60;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your Attendly email')
            ->greeting("Hello {$notifiable->name}!")
            ->line('Thanks for creating an Attendly account. Confirm your school email address to finish setting it up.')
            ->action('Verify email', $this->verificationUrl($notifiable))
            ->line('This link expires in '.self::EXPIRE_MINUTES.' minutes.')
            ->line('If you did not create an account, you can ignore this email.');
    }

    public function verificationUrl(object $notifiable): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(self::EXPIRE_MINUTES),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ]
        );
    }
}