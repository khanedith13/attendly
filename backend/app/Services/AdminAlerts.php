<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use App\Notifications\EventFlaggedNotification;
use App\Notifications\NewOrganizerApplicationNotification;
use Illuminate\Notifications\Notification;
use Throwable;

class AdminAlerts
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {
    }

    public function newOrganizerApplication(User $organizer): void
    {
        if (! $this->settings->bool('email_new_organizer')) {
            return;
        }

        $this->sendToAdmins(new NewOrganizerApplicationNotification(
            $organizer->name,
            $organizer->email,
        ));
    }

    public function eventFlagged(Event $event): void
    {
        if (! $this->settings->bool('email_flagged_event')) {
            return;
        }

        $this->sendToAdmins(new EventFlaggedNotification(
            $event->title,
            $event->organizer?->organization_name ?? 'an organizer',
            (string) $event->review_note,
        ));
    }

    /**
     * Email every active admin. A mail problem is logged and never blocks the
     * action that triggered the alert, and one bad address does not stop the
     * others from being notified.
     */
    private function sendToAdmins(Notification $notification): void
    {
        $admins = User::query()
            ->where('role', 'admin')
            ->where('status', 'active')
            ->get();

        foreach ($admins as $admin) {
            try {
                $admin->notify($notification);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}