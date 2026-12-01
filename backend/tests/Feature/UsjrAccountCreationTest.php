<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Account creation with the @usjr.edu.ph school domain, for every role.
 */
class UsjrAccountCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\SettingsSeeder::class);

        Setting::query()->where('key', 'school_domain')->update(['value' => 'usjr.edu.ph']);
        Setting::query()->where('key', 'require_school_gmail')->update(['value' => 'true']);
        Setting::query()->where('key', 'allow_organizer_signup')->update(['value' => 'true']);

        app(SettingsService::class)->flush();
        RateLimiter::clear('register');
    }

    /** @return array<string, array{string}> */
    public static function publicSignUpRoles(): array
    {
        return [
            'student' => ['student'],
            'organizer' => ['organizer'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function adminCreatableRoles(): array
    {
        return [
            'student' => ['student'],
            'organizer' => ['organizer'],
            'admin' => ['admin'],
        ];
    }

    public function test_student_can_create_an_account_and_log_in_with_a_usjr_email(): void
    {
        $this->postJson('/api/auth/register', $this->registration('student', 'Maria.Santos@USJR.edu.ph'))
            ->assertCreated()
            ->assertJsonPath('user.email', 'maria.santos@usjr.edu.ph')
            ->assertJsonPath('user.role', 'student');

        $this->assertDatabaseHas('users', [
            'email' => 'maria.santos@usjr.edu.ph',
            'role' => 'student',
            'status' => 'active',
            ]);

            User::query()->where('email', 'maria.santos@usjr.edu.ph')->firstOrFail()->markEmailAsVerified();
    
            $this->postJson('/api/auth/login', [
                'email' => 'maria.santos@usjr.edu.ph',
            'password' => 'Password123!',
        ])->assertOk()->assertJsonPath('user.role', 'student');
    }

    public function test_organizer_can_create_an_account_with_a_usjr_email_and_waits_for_approval(): void
    {
        $this->postJson('/api/auth/register', $this->registration('organizer', 'events.office@usjr.edu.ph'))
            ->assertCreated()
            ->assertJsonPath('user.role', 'organizer');

        $user = User::query()->where('email', 'events.office@usjr.edu.ph')->firstOrFail();

        $this->assertSame('pending', $user->status);
        $this->assertDatabaseHas('event_organizers', ['user_id' => $user->id]);
    }

    #[DataProvider('publicSignUpRoles')]
    public function test_public_sign_up_rejects_an_email_outside_the_usjr_domain(string $role): void
    {
        $this->postJson('/api/auth/register', $this->registration($role, 'student@school.edu.ph'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email')
            ->assertJsonPath('errors.email.0', 'Use your @usjr.edu.ph email.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_public_sign_up_never_creates_an_admin_even_with_a_usjr_email(): void
    {
        $this->postJson('/api/auth/register', $this->registration('admin', 'someone@usjr.edu.ph'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseCount('users', 0);
    }

    #[DataProvider('adminCreatableRoles')]
    public function test_an_admin_can_create_every_role_with_a_usjr_email(string $role): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/users', [
            'name' => 'New Person',
            'email' => "new.{$role}@usjr.edu.ph",
            'password' => 'Password123!',
            'role' => $role,
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => "new.{$role}@usjr.edu.ph",
            'role' => $role,
            'status' => 'active',
        ]);
    }

    #[DataProvider('adminCreatableRoles')]
    public function test_an_admin_cannot_create_an_account_outside_the_usjr_domain(string $role): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/users', [
            'name' => 'New Person',
            'email' => "new.{$role}@gmail.com",
            'password' => 'Password123!',
            'role' => $role,
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('users', ['email' => "new.{$role}@gmail.com"]);
    }

    /** @return array<string, mixed> */
    private function registration(string $role, string $email): array
    {
        return [
            'firstName' => 'Test',
            'lastName' => 'Person',
            'email' => $email,
            'password' => 'Password123!',
            'confirmPassword' => 'Password123!',
            'role' => $role,
            'agree' => true,
        ];
    }
}