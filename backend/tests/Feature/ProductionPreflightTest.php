<?php

namespace Tests\Feature;

use App\Jobs\RecordQueueHeartbeat;
use App\Models\User;
use App\Services\Heartbeats;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductionPreflightTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.frontend_url' => 'https://attendly.test',
            'cors.allowed_origins' => ['https://attendly.test'],
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@usjr.edu.ph',
            'queue.default' => 'database',
            'cache.default' => 'database',
            'attendly.selfie_retention_days' => 90,
        ]);

        $this->seed(SettingsSeeder::class);
        User::factory()->admin()->create();

        app(Heartbeats::class)->recordScheduler();
        app(Heartbeats::class)->recordQueue();
    }

    public function test_a_correctly_configured_server_passes_every_check(): void
    {
        $this->artisan('attendly:preflight')
            ->expectsOutputToContain('All checks passed.')
            ->assertSuccessful();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function misconfigurations(): array
    {
        return [
            'not production' => [['app.env' => 'local'], 'Set APP_ENV=production.'],
            'debug on' => [['app.debug' => true], 'Set APP_DEBUG=false'],
            'no app key' => [['app.key' => ''], 'Run php artisan key:generate'],
            'mail only logged' => [['mail.default' => 'log'], 'Set MAIL_MAILER=smtp'],
            'example sender' => [['mail.from.address' => 'hello@example.com'], 'Set MAIL_FROM_ADDRESS'],
            'frontend over http' => [['app.frontend_url' => 'http://attendly.test'], 'Set FRONTEND_URL'],
            'frontend trailing slash' => [['app.frontend_url' => 'https://attendly.test/'], 'Set FRONTEND_URL'],
            'cors missing frontend' => [['cors.allowed_origins' => ['https://other.test']], 'Set CORS_ALLOWED_ORIGINS'],
            'cors keeps localhost' => [['cors.allowed_origins' => ['https://attendly.test', 'http://localhost:5173']], 'Set CORS_ALLOWED_ORIGINS'],
            'sync queue' => [['queue.default' => 'sync'], 'Set QUEUE_CONNECTION=database'],
            'array cache' => [['cache.default' => 'array'], 'Set CACHE_STORE=database'],
            'no retention' => [['attendly.selfie_retention_days' => 0], 'Set SELFIE_RETENTION_DAYS'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('misconfigurations')]
    public function test_a_misconfiguration_fails_with_the_fix(array $override, string $hint): void
    {
        config($override);

        $this->artisan('attendly:preflight')
            ->expectsOutputToContain($hint)
            ->assertFailed();
    }

    public function test_a_missing_admin_fails(): void
    {
        User::query()->where('role', 'admin')->delete();

        $this->artisan('attendly:preflight')
            ->expectsOutputToContain('Run php artisan attendly:create-admin.')
            ->assertFailed();
    }

    public function test_an_inactive_admin_does_not_count(): void
    {
        User::query()->where('role', 'admin')->update(['status' => 'suspended']);

        $this->artisan('attendly:preflight')
            ->expectsOutputToContain('Run php artisan attendly:create-admin.')
            ->assertFailed();
    }

    public function test_unseeded_settings_fail(): void
    {
        DB::table('settings')->where('key', 'school_domain')->delete();

        $this->artisan('attendly:preflight')
            ->expectsOutputToContain('db:seed --class=SettingsSeeder')
            ->assertFailed();
    }

    public function test_a_pending_migration_fails(): void
    {
        DB::table('migrations')
            ->where('migration', '2026_11_30_000001_add_reminder_sent_at_to_registrations_table')
            ->delete();

        $this->artisan('attendly:preflight')
            ->expectsOutputToContain('Run php artisan migrate --force.')
            ->assertFailed();
    }

    public function test_a_scheduler_that_stopped_fails(): void
    {
        $this->travel(6)->minutes();

        $this->artisan('attendly:preflight')
            ->expectsOutputToContain('schedule:run every minute')
            ->assertFailed();
    }

    public function test_a_queue_worker_that_stopped_fails(): void
    {
        app(Heartbeats::class)->recordScheduler();
        $this->travel(6)->minutes();
        app(Heartbeats::class)->recordScheduler();

        $this->artisan('attendly:preflight')
            ->expectsOutputToContain('Start php artisan queue:work')
            ->assertFailed();
    }

    public function test_the_queue_job_records_the_worker_heartbeat(): void
    {
        $this->travel(10)->minutes();
        $this->assertFalse(app(Heartbeats::class)->queueSeenWithin(5));

        (new RecordQueueHeartbeat)->handle(app(Heartbeats::class));

        $this->assertTrue(app(Heartbeats::class)->queueSeenWithin(5));
    }

    public function test_every_scheduled_task_is_registered(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('attendance:mark-absent')
            ->expectsOutputToContain('events:send-reminders')
            ->expectsOutputToContain('attendance:purge-selfies')
            ->expectsOutputToContain('scheduler-heartbeat')
            ->expectsOutputToContain('RecordQueueHeartbeat')
            ->assertSuccessful();
    }
}