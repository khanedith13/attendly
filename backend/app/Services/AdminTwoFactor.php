<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AdminLoginCodeNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AdminTwoFactor
{
    private const TTL_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly SettingsService $settings,
    ) {
    }

    public function isRequiredFor(User $user): bool
    {
        return $user->role === 'admin'
            && $this->settings->bool('two_factor_admins');
    }

    /**
     * Email a one-time code to the admin and return the challenge id the
     * browser must send back together with that code.
     */
    public function start(User $user, bool $remember): string
    {
        $challenge = Str::random(48);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::TTL_MINUTES);

        Cache::put($this->key($challenge), [
            'user_id' => $user->id,
            'code_hash' => $this->hash($code),
            'remember' => $remember,
            'attempts' => 0,
            'expires_at' => $expiresAt->getTimestamp(),
        ], $expiresAt);

        $user->notify(new AdminLoginCodeNotification($code, self::TTL_MINUTES));

        return $challenge;
    }

    /**
     * Check a code against a challenge. A correct code consumes the challenge.
     * Returns the admin and the remember choice, or null when the challenge is
     * unknown, expired, used up, or the code is wrong.
     *
     * @return array{user: User, remember: bool}|null
     */
    public function verify(string $challenge, string $code): ?array
    {
        $key = $this->key($challenge);
        $entry = Cache::get($key);

        if (! is_array($entry)) {
            return null;
        }

        if (
            now()->getTimestamp() > $entry['expires_at']
            || $entry['attempts'] >= self::MAX_ATTEMPTS
        ) {
            Cache::forget($key);

            return null;
        }

        if (! hash_equals($entry['code_hash'], $this->hash(trim($code)))) {
            $entry['attempts']++;

            Cache::put($key, $entry, now()->setTimestamp($entry['expires_at']));

            return null;
        }

        Cache::forget($key);

        $user = User::query()->find($entry['user_id']);

        if (! $user || $user->role !== 'admin' || $user->status === 'suspended') {
            return null;
        }

        return ['user' => $user, 'remember' => (bool) $entry['remember']];
    }

    private function key(string $challenge): string
    {
        return 'admin-two-factor:'.hash('sha256', $challenge);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}