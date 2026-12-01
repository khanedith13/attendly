<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const BACKFILL_MIGRATION = '2026_12_01_000001_mark_existing_users_email_verified.php';

    protected function setUp(): void
    {
        parent::setUp();

        config(['attendly.school_domain' => 'usjr.edu.ph']);

        $this->seed(\Database\Seeders\SettingsSeeder::class);
        app(SettingsService::class)->flush();
    }

    /** @return array<string, array{string}> */
    public static function publicSignUpRoles(): array
    {
        return [
            'student' => ['student'],
            'organizer' => ['organizer'],
        ];
    }

    #[DataProvider('publicSignUpRoles')]
    public function test_sign_up_sends_a_verification_email_and_leaves_the_account_unverified(string $role): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', $this->payload(['role' => $role]))
            ->assertCreated();

        $user = User::query()->where('email', 'maria.cruz@usjr.edu.ph')->firstOrFail();

        $this->assertNull($user->email_verified_at);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_the_verification_email_is_sent_to_the_account_and_holds_its_signed_link(): void
    {
        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        $user = User::query()->where('email', 'maria.cruz@usjr.edu.ph')->firstOrFail();
        $messages = app('mailer')->getSymfonyTransport()->messages();

        $verification = $messages->filter(
            fn ($message) => $message->getOriginalMessage()->getSubject() === 'Verify your Attendly email'
        );

        $this->assertCount(1, $verification);

        $email = $verification->first()->getOriginalMessage();

        $this->assertSame('maria.cruz@usjr.edu.ph', $email->getTo()[0]->getAddress());
        $this->assertStringContainsString(
            '/api/auth/verify-email/'.$user->id.'/'.sha1($user->email).'?expires=',
            $email->getTextBody()
        );
        $this->assertStringContainsString('&signature=', $email->getTextBody());
    }

    public function test_a_mail_failure_never_blocks_sign_up(): void
    {
        Exceptions::fake();

        $this->app['events']->listen(
            NotificationSending::class,
            fn () => throw new RuntimeException('Mail is down.')
        );

        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        $this->assertNull(
            User::query()->where('email', 'maria.cruz@usjr.edu.ph')->firstOrFail()->email_verified_at
        );

        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_link_verifies_the_account_and_sends_the_person_to_the_login_screen(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->verificationUrl($user))
            ->assertRedirect($this->loginUrl().'?verified=1');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'Email verified',
            'result' => 'success',
        ]);
    }

    public function test_using_the_link_twice_is_harmless_and_logged_once(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user);

        $this->get($url)->assertRedirect($this->loginUrl().'?verified=1');
        $this->get($url)->assertRedirect($this->loginUrl().'?verified=1');

        $this->assertSame(
            1,
            AuditLog::query()->where('action', 'Email verified')->count()
        );
    }

    public function test_a_link_with_a_tampered_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->verificationUrl($user).'0')
            ->assertRedirect($this->loginUrl().'?verified=invalid');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_a_signed_link_for_a_different_email_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(VerifyEmailNotification::EXPIRE_MINUTES),
            ['id' => $user->id, 'hash' => sha1('someone.else@usjr.edu.ph')]
        );

        $this->get($url)->assertRedirect($this->loginUrl().'?verified=invalid');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_a_signed_link_for_an_unknown_account_is_rejected(): void
    {
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(VerifyEmailNotification::EXPIRE_MINUTES),
            ['id' => 999999, 'hash' => sha1('nobody@usjr.edu.ph')]
        );

        $this->get($url)->assertRedirect($this->loginUrl().'?verified=invalid');
    }

    public function test_an_expired_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user);

        $this->travelTo(now()->addMinutes(VerifyEmailNotification::EXPIRE_MINUTES + 1));

        $this->get($url)->assertRedirect($this->loginUrl().'?verified=invalid');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_an_unverified_account_cannot_log_in(): void
    {
        User::factory()->unverified()->create([
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'Password123!',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'Password123!',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified')
            ->assertJsonMissingPath('token');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Login blocked (email not verified)',
            'result' => 'failed',
        ]);
    }

    public function test_a_wrong_password_does_not_reveal_that_the_account_is_unverified(): void
    {
        User::factory()->unverified()->create([
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'Password123!',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'wrong-password',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Invalid email or password.');
    }

    public function test_a_suspended_account_still_gets_the_suspended_message(): void
    {
        User::factory()->unverified()->suspended()->create([
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'Password123!',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'Password123!',
        ])
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'This account has been suspended. Contact an administrator.'
            );
    }

    public function test_the_account_can_log_in_after_using_the_link(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'Password123!',
        ]);

        $this->get($this->verificationUrl($user))
            ->assertRedirect($this->loginUrl().'?verified=1');

        $this->postJson('/api/auth/login', [
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'Password123!',
        ])->assertOk()->assertJsonStructure(['user', 'token']);
    }

    public function test_an_account_created_by_an_admin_is_already_verified(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/users', [
            'name' => 'New Person',
            'email' => 'new.student@usjr.edu.ph',
            'password' => 'Password123!',
            'role' => 'student',
        ])->assertCreated();

        $this->assertNotNull(
            User::query()->where('email', 'new.student@usjr.edu.ph')->firstOrFail()->email_verified_at
        );

        $this->postJson('/api/auth/login', [
            'email' => 'new.student@usjr.edu.ph',
            'password' => 'Password123!',
        ])->assertOk();
    }

    public function test_resend_emails_a_new_link_to_an_unverified_account(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create(['email' => 'maria.cruz@usjr.edu.ph']);

        $this->postJson('/api/auth/verification-email', [
            'email' => 'Maria.Cruz@USJR.edu.ph',
        ])->assertStatus(202);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_resend_sends_nothing_for_verified_suspended_or_unknown_accounts_and_answers_the_same(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'verified@usjr.edu.ph']);
        User::factory()->unverified()->suspended()->create(['email' => 'suspended@usjr.edu.ph']);

        foreach (['verified@usjr.edu.ph', 'suspended@usjr.edu.ph', 'nobody@usjr.edu.ph'] as $email) {
            $this->postJson('/api/auth/verification-email', ['email' => $email])
                ->assertStatus(202);
        }

        Notification::assertNothingSent();
    }

    public function test_resend_requires_a_valid_email(): void
    {
        $this->postJson('/api/auth/verification-email', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/auth/verification-email', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_resend_is_rate_limited_per_email(): void
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/auth/verification-email', [
                'email' => 'maria.cruz@usjr.edu.ph',
            ])->assertStatus(202);
        }

        $this->postJson('/api/auth/verification-email', [
            'email' => 'maria.cruz@usjr.edu.ph',
        ])->assertTooManyRequests();
    }

    public function test_resend_answers_the_same_when_mail_is_down(): void
    {
        Exceptions::fake();

        User::factory()->unverified()->create(['email' => 'maria.cruz@usjr.edu.ph']);

        $this->app['events']->listen(
            NotificationSending::class,
            fn () => throw new RuntimeException('Mail is down.')
        );

        $this->postJson('/api/auth/verification-email', [
            'email' => 'maria.cruz@usjr.edu.ph',
        ])->assertStatus(202);

        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_backfill_migration_verifies_only_accounts_that_were_not_verified(): void
    {
        $existing = User::factory()->unverified()->create();
        $verified = User::factory()->create(['email_verified_at' => '2026-01-05 08:00:00']);

        (require database_path('migrations/'.self::BACKFILL_MIGRATION))->up();

        $this->assertNotNull($existing->fresh()->email_verified_at);
        $this->assertSame(
            '2026-01-05 08:00:00',
            $verified->fresh()->email_verified_at->toDateTimeString()
        );
    }

    private function verificationUrl(User $user): string
    {
        return (new VerifyEmailNotification)->verificationUrl($user);
    }

    private function loginUrl(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/login';
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'firstName' => 'Maria',
            'lastName' => 'Cruz',
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'password123',
            'confirmPassword' => 'password123',
            'role' => 'student',
            'agree' => true,
            ...$overrides,
        ];
    }
}