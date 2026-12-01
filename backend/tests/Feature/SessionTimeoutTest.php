<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SessionTimeoutTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));

        $this->token = User::factory()->create()->createToken('web')->plainTextToken;
    }

    public function test_token_used_within_the_timeout_keeps_working(): void
    {
        $this->seedSettings();

        $this->travelTo(Carbon::parse('2026-12-01 08:59:00'));

        $this->withToken($this->token)->getJson('/api/auth/me')->assertOk();
    }

    public function test_token_idle_longer_than_the_timeout_is_rejected(): void
    {
        $this->seedSettings();

        $this->travelTo(Carbon::parse('2026-12-01 09:01:00'));

        $this->withToken($this->token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_activity_keeps_the_session_alive(): void
    {
        $this->seedSettings();

        $this->travelTo(Carbon::parse('2026-12-01 08:40:00'));
        $this->withToken($this->token)->getJson('/api/auth/me')->assertOk();

        $this->app['auth']->forgetGuards();

        // 80 minutes after login, but only 40 after the last request.
        $this->travelTo(Carbon::parse('2026-12-01 09:20:00'));
        $this->withToken($this->token)->getJson('/api/auth/me')->assertOk();
    }

    public function test_a_shorter_timeout_applies_to_existing_tokens(): void
    {
        $this->seedSettings();

        Setting::query()
            ->where('key', 'session_timeout_minutes')
            ->update(['value' => '5']);
        app(SettingsService::class)->flush();

        $this->travelTo(Carbon::parse('2026-12-01 08:06:00'));

        $this->withToken($this->token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_nothing_is_enforced_when_the_setting_does_not_exist(): void
    {
        app(SettingsService::class)->flush();

        $this->travelTo(Carbon::parse('2026-12-01 18:00:00'));

        $this->withToken($this->token)->getJson('/api/auth/me')->assertOk();
    }

    private function seedSettings(): void
    {
        $this->seed(SettingsSeeder::class);
        app(SettingsService::class)->flush();
    }
}