<?php

namespace App\Services;

use App\Models\User;
use Throwable;

class EmailVerification
{
    /**
     * Email the account a verification link. A mail problem is logged and
     * never blocks the sign-up or the resend request that asked for it.
     */
    public function send(User $user): bool
    {
        if ($user->hasVerifiedEmail()) {
            return false;
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }
}