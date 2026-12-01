<?php

namespace App\Services;

use Laravel\Sanctum\PersonalAccessToken;

class SessionTimeout
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {
    }

    /**
     * A token stays usable while its last activity is newer than the
     * "session timeout" admin setting. A token that was never used counts
     * from the moment it was created. A missing or zero setting means no
     * idle limit is enforced.
     */
    public function isActive(PersonalAccessToken $token): bool
    {
        $minutes = $this->settings->int('session_timeout_minutes');

        if ($minutes <= 0) {
            return true;
        }

        $lastActivity = $token->last_used_at ?? $token->created_at;

        return $lastActivity->gt(now()->subMinutes($minutes));
    }
}