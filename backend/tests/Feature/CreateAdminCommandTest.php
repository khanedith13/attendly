<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_active_admin_with_a_hashed_password(): void
    {
        $this->artisan('attendly:create-admin', [
            'email' => 'Head.Admin@School.edu.ph',
            'name' => 'Head Admin',
        ])
            ->expectsQuestion('Password (at least 12 characters)', 'a-long-secret-1')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'head.admin@school.edu.ph')->firstOrFail();

        $this->assertSame('Head Admin', $admin->name);
        $this->assertSame('admin', $admin->role);
        $this->assertSame('active', $admin->status);
        $this->assertTrue(Hash::check('a-long-secret-1', $admin->password));
    }

    public function test_the_new_admin_can_log_in(): void
    {
        $this->artisan('attendly:create-admin', [
            'email' => 'head.admin@school.edu.ph',
            'name' => 'Head Admin',
        ])
            ->expectsQuestion('Password (at least 12 characters)', 'a-long-secret-1')
            ->assertSuccessful();

        $this->postJson('/api/auth/login', [
            'email' => 'head.admin@school.edu.ph',
            'password' => 'a-long-secret-1',
        ])->assertOk();
    }

    public function test_it_rejects_a_password_shorter_than_twelve_characters(): void
    {
        $this->artisan('attendly:create-admin', [
            'email' => 'head.admin@school.edu.ph',
            'name' => 'Head Admin',
        ])
            ->expectsQuestion('Password (at least 12 characters)', 'short')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_it_rejects_an_email_that_already_exists(): void
    {
        User::factory()->create(['email' => 'head.admin@school.edu.ph']);

        $this->artisan('attendly:create-admin', [
            'email' => 'HEAD.ADMIN@school.edu.ph',
            'name' => 'Head Admin',
        ])->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_it_creates_an_admin_with_a_usjr_email_when_the_school_domain_is_required(): void
    {
        $this->requireSchoolDomain('usjr.edu.ph');

        $this->artisan('attendly:create-admin', [
            'email' => 'Head.Admin@USJR.edu.ph',
            'name' => 'Head Admin',
        ])
            ->expectsQuestion('Password (at least 12 characters)', 'a-long-secret-1')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => 'head.admin@usjr.edu.ph',
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    public function test_it_rejects_an_email_outside_the_school_domain_before_asking_for_a_password(): void
    {
        $this->requireSchoolDomain('usjr.edu.ph');

        $this->artisan('attendly:create-admin', [
            'email' => 'head.admin@gmail.com',
            'name' => 'Head Admin',
        ])
            ->expectsOutputToContain('Use an @usjr.edu.ph email address.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    private function requireSchoolDomain(string $domain): void
    {
        Setting::query()->create(['key' => 'school_domain', 'value' => $domain]);
        Setting::query()->create(['key' => 'require_school_gmail', 'value' => 'true']);

        app(SettingsService::class)->flush();
    }
}