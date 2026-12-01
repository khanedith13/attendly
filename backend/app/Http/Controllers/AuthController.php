<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\EventOrganizer;
use App\Models\User;
use App\Services\AdminAlerts;
use App\Services\AdminTwoFactor;
use App\Services\AuditLogger;
use App\Services\EmailVerification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function register(
        RegisterRequest $request,
        AuditLogger $audit,
        AdminAlerts $alerts,
        EmailVerification $verification
    ): JsonResponse {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data, $audit) {
            $user = new User([
                'name' => trim($data['firstName']).' '.trim($data['lastName']),
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $user->role = $data['role'];
            $user->status = $data['role'] === 'organizer'
                ? 'pending'
                : 'active';

            $user->save();

            if ($user->role === 'organizer') {
                EventOrganizer::create([
                    'user_id' => $user->id,
                    'organization_name' => $user->name,
                ]);
            }

            $audit->record(
                $user,
                'Registered account',
                $user->email
            );

            return $user;
            });

            $verification->send($user);
    
            if ($user->role === 'organizer') {
                $alerts->newOrganizerApplication($user);
            }

        return response()->json([
            'user' => new UserResource($user),
        ], 201);
    }

    public function login(
        LoginRequest $request,
        AuditLogger $audit,
        AdminTwoFactor $twoFactor
    ): JsonResponse {
        $email = $request->validated()['email'];
        $user = User::where('email', $email)->first();

        if (
            ! $user
            || ! Hash::check($request->input('password'), $user->password)
        ) {
            $audit->record(
                $user,
                'Login attempt',
                $email,
                'failed',
                $email
            );

            throw ValidationException::withMessages([
                'email' => ['Invalid email or password.'],
            ]);
        }

        if ($user->status === 'suspended') {
            $audit->record(
                $user,
                'Login blocked (suspended)',
                $email,
                'failed'
            );

            return response()->json([
                'message' => 'This account has been suspended. Contact an administrator.',
            ], 403);
        }
        if (! $user->hasVerifiedEmail()) {
            $audit->record(
                $user,
                'Login blocked (email not verified)',
                $email,
                'failed'
            );

            return response()->json([
                'message' => 'Verify your email before logging in. Check your inbox for the link.',
                'code' => 'email_not_verified',
            ], 403);
        }

        $remember = $request->boolean('remember');

        if ($twoFactor->isRequiredFor($user)) {
            try {
                $challenge = $twoFactor->start($user, $remember);
            } catch (Throwable $exception) {
                report($exception);

                return response()->json([
                    'message' => 'The login code could not be sent. Try again in a moment.',
                ], 503);
            }

            $audit->record($user, 'Login code sent', $email);

            return response()->json([
                'twoFactorRequired' => true,
                'challenge' => $challenge,
                'message' => 'We emailed a 6-digit login code to your school email.',
            ], 202);
        }

        return $this->issueToken($user, $remember, $audit);
    }

    public function verifyTwoFactor(
        Request $request,
        AdminTwoFactor $twoFactor,
        AuditLogger $audit
    ): JsonResponse {
        $validated = $request->validate([
            'challenge' => ['required', 'string', 'max:100'],
            'code' => ['required', 'digits:6'],
        ]);

        $result = $twoFactor->verify(
            $validated['challenge'],
            (string) $validated['code']
        );

        if (! $result) {
            return response()->json([
                'message' => 'That code is incorrect or has expired.',
            ], 422);
        }

        return $this->issueToken($result['user'], $result['remember'], $audit);
    }

    private function issueToken(
        User $user,
        bool $remember,
        AuditLogger $audit
    ): JsonResponse {
        $expires = $remember
            ? now()->addDays(30)
            : now()->addDay();

        $token = $user->createToken(
            'web',
            ['*'],
            $expires
        )->plainTextToken;

        $audit->record($user, 'Logged in', $user->email);

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }

    public function logout(
        Request $request,
        AuditLogger $audit
    ): \Illuminate\Http\Response {
        $user = $request->user();

        $audit->record($user, 'Logged out', $user->email);

        $user->currentAccessToken()?->delete();

        return response()->noContent();
    }

    public function verifyEmail(
        Request $request,
        int $id,
        string $hash,
        AuditLogger $audit
    ): RedirectResponse {
        $login = rtrim((string) config('app.frontend_url'), '/').'/login';
        $user = User::find($id);

        if (
            ! $request->hasValidSignature()
            || ! $user
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)
        ) {
            return redirect()->away($login.'?verified=invalid');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            $audit->record($user, 'Email verified', $user->email);
        }

        return redirect()->away($login.'?verified=1');
    }

    public function resendVerification(
        Request $request,
        EmailVerification $verification
    ): \Illuminate\Http\Response {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        $user = User::where(
            'email',
            Str::lower(trim($validated['email']))
        )->first();

        if ($user && $user->status !== 'suspended') {
            $verification->send($user);
        }

        // Do not reveal whether the email address belongs to an account.
        return response()->noContent(202);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($request->user()),
        ]);
    }

    public function forgotPassword(
        Request $request,
        AuditLogger $audit
    ): \Illuminate\Http\Response {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        $email = Str::lower(trim($validated['email']));

        try {
            $status = Password::sendResetLink([
                'email' => $email,
            ]);
        } catch (Throwable $exception) {
            // Mail is only attempted for real accounts, so an error response
            // would reveal which emails are registered. Log it and answer the
            // same way as a success.
            report($exception);

            return response()->noContent(202);
        }

        if ($status === Password::RESET_LINK_SENT) {
            $user = User::where('email', $email)->first();

            if ($user) {
                $audit->record(
                    $user,
                    'Password reset requested',
                    $user->email
                );
            }
        }

        // Do not reveal whether the email address belongs to an account.
        return response()->noContent(202);
    }

    public function resetPassword(
        Request $request,
        AuditLogger $audit
    ): JsonResponse {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $validated['email'] = Str::lower(trim($validated['email']));

        $status = Password::reset(
            [
                'email' => $validated['email'],
                'token' => $validated['token'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input(
                    'password_confirmation'
                ),
            ],
            function (User $user, string $password) use ($audit) {
                $user->forceFill([
                    'password' => $password,
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                // A reset invalidates every previously issued API token.
                $user->tokens()->delete();

                $audit->record(
                    $user,
                    'Password reset completed',
                    $user->email
                );

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Password reset successfully.',
            ]);
        }

        if ($status === Password::RESET_THROTTLED) {
            return response()->json([
                'message' => 'Please wait before trying again.',
            ], 429);
        }

        return response()->json([
            'message' => 'This password reset link is invalid or has expired.',
        ], 422);
    }
}