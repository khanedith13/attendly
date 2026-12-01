<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminLoginCodeNotification;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);

        $this->setTwoFactor('true');
    }

    public function test_admin_login_asks_for_a_code_instead_of_issuing_a_token(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();

        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
            ->assertStatus(202)
            ->assertJsonPath('twoFactorRequired', true)
            ->assertJsonStructure(['challenge', 'message'])
            ->assertJsonMissingPath('token');

        Notification::assertSentTo($admin, AdminLoginCodeNotification::class);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_correct_code_issues_a_working_token_once(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        [$challenge, $code] = $this->startChallenge($admin);

        $response = $this->postJson('/api/auth/two-factor', [
            'challenge' => $challenge,
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonStructure(['token']);

        $this->app['auth']->forgetGuards();

        $this->withToken($response->json('token'))
            ->getJson('/api/auth/me')
            ->assertOk();

        $this->postJson('/api/auth/two-factor', [
            'challenge' => $challenge,
            'code' => $code,
        ])->assertStatus(422);
    }

    public function test_wrong_code_is_rejected_and_the_right_code_still_works(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        [$challenge, $code] = $this->startChallenge($admin);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->postJson('/api/auth/two-factor', [
            'challenge' => $challenge,
            'code' => $wrong,
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'That code is incorrect or has expired.');

        $this->postJson('/api/auth/two-factor', [
            'challenge' => $challenge,
            'code' => $code,
        ])->assertOk();
    }

    public function test_challenge_is_locked_after_five_wrong_codes(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        [$challenge, $code] = $this->startChallenge($admin);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/two-factor', [
                'challenge' => $challenge,
                'code' => $wrong,
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/two-factor', [
            'challenge' => $challenge,
            'code' => $code,
        ])->assertStatus(422);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_code_expires_after_ten_minutes(): void
    {
        Notification::fake();

        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));

        $admin = User::factory()->admin()->create();
        [$challenge, $code] = $this->startChallenge($admin);

        $this->travelTo(Carbon::parse('2026-12-01 08:11:00'));

        $this->postJson('/api/auth/two-factor', [
            'challenge' => $challenge,
            'code' => $code,
        ])->assertStatus(422);
    }

    public function test_unknown_challenge_and_badly_formed_codes_are_rejected(): void
    {
        $this->postJson('/api/auth/two-factor', [
            'challenge' => 'not-a-real-challenge',
            'code' => '123456',
        ])->assertStatus(422);

        $this->postJson('/api/auth/two-factor', [
            'challenge' => 'anything',
            'code' => '12',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_a_suspended_admin_cannot_finish_the_login(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        [$challenge, $code] = $this->startChallenge($admin);

        $admin->forceFill(['status' => 'suspended'])->save();

        $this->postJson('/api/auth/two-factor', [
            'challenge' => $challenge,
            'code' => $code,
        ])->assertStatus(422);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_students_and_organizers_log_in_without_a_code(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => User::factory()->create()->email,
            'password' => 'password',
        ])->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/auth/login', [
            'email' => User::factory()->organizer()->create()->email,
            'password' => 'password',
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_admin_logs_in_directly_when_the_setting_is_off(): void
    {
        $this->setTwoFactor('false');

        $this->postJson('/api/auth/login', [
            'email' => User::factory()->admin()->create()->email,
            'password' => 'password',
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_the_email_contains_the_code_and_its_lifetime(): void
    {
        $mail = (new AdminLoginCodeNotification('123456', 10))
            ->toMail(User::factory()->admin()->make());

        $text = implode(' ', $mail->introLines);

        $this->assertStringContainsString('123456', $text);
        $this->assertStringContainsString('10 minutes', $text);
    }

    /**
     * Log the admin in and return the challenge id and the emailed code.
     *
     * @return array{0: string, 1: string}
     */
    private function startChallenge(User $admin): array
    {
        $challenge = $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertStatus(202)->json('challenge');

        $code = null;

        Notification::assertSentTo(
            $admin,
            AdminLoginCodeNotification::class,
            function (AdminLoginCodeNotification $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            }
        );

        $this->app['auth']->forgetGuards();

        return [$challenge, $code];
    }

    private function setTwoFactor(string $value): void
    {
        Setting::query()
            ->where('key', 'two_factor_admins')
            ->update(['value' => $value]);

        app(SettingsService::class)->flush();
    }
}