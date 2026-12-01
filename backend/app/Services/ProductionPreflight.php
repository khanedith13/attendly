<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The server-side items of the pre-deployment checklist, checked for real
 * instead of ticked by hand. Run it on the server with attendly:preflight.
 */
class ProductionPreflight
{
    /** A heartbeat older than this means the scheduler or the worker is not running. */
    private const HEARTBEAT_MINUTES = 5;

    public function __construct(
        private readonly Heartbeats $heartbeats,
    ) {
    }

    /**
     * @return array<int, array{name: string, passed: bool, fix: string}>
     */
    public function run(): array
    {
        $frontendUrl = (string) config('app.frontend_url');
        $origins = (array) config('cors.allowed_origins');
        $fromAddress = strtolower((string) config('mail.from.address'));

        return [
            $this->check(
                'APP_ENV is production',
                config('app.env') === 'production',
                'Set APP_ENV=production.'
            ),
            $this->check(
                'APP_DEBUG is off',
                config('app.debug') === false,
                'Set APP_DEBUG=false so errors never show server details.'
            ),
            $this->check(
                'APP_KEY is set',
                filled(config('app.key')),
                'Run php artisan key:generate on the server.'
            ),
            $this->check(
                'Emails are delivered, not only logged',
                ! in_array(config('mail.default'), ['log', 'array'], true),
                'Set MAIL_MAILER=smtp and the MAIL_HOST, MAIL_PORT, MAIL_USERNAME and MAIL_PASSWORD values.'
            ),
            $this->check(
                'MAIL_FROM_ADDRESS is a real sender',
                $fromAddress !== '' && ! str_ends_with($fromAddress, '@example.com'),
                'Set MAIL_FROM_ADDRESS to a sender address your mail provider has verified.'
            ),
            $this->check(
                'FRONTEND_URL is an https address without a trailing slash',
                str_starts_with($frontendUrl, 'https://') && ! str_ends_with($frontendUrl, '/'),
                'Set FRONTEND_URL to the exact frontend address, for example https://attendly.example.edu.'
            ),
            $this->check(
                'CORS allows the frontend and no local address',
                in_array($frontendUrl, $origins, true) && ! $this->hasLocalOrigin($origins),
                'Set CORS_ALLOWED_ORIGINS to the same address as FRONTEND_URL and remove localhost.'
            ),
            $this->check(
                'The database is MySQL and reachable',
                $this->databaseIsReachable(),
                'Check DB_CONNECTION=mysql and the DB_HOST, DB_DATABASE, DB_USERNAME and DB_PASSWORD values.'
            ),
            $this->check(
                'Every migration has run',
                $this->pendingMigrations() === [],
                'Run php artisan migrate --force.'
            ),
            $this->check(
                'The school email domain is saved',
                filled(Setting::query()->where('key', 'school_domain')->value('value')),
                'Set SCHOOL_DOMAIN, then run php artisan db:seed --class=SettingsSeeder --force.'
            ),
            $this->check(
                'An active admin exists',
                User::query()->where('role', 'admin')->where('status', 'active')->exists(),
                'Run php artisan attendly:create-admin.'
            ),
            $this->check(
                'The queue is not the sync driver',
                config('queue.default') !== 'sync',
                'Set QUEUE_CONNECTION=database so organizer reminders are queued.'
            ),
            $this->check(
                'The cache is shared between processes',
                config('cache.default') !== 'array',
                'Set CACHE_STORE=database so the scheduler and the worker can see each other.'
            ),
            $this->check(
                'The selfie retention period is set',
                (int) config('attendly.selfie_retention_days') >= 1,
                'Set SELFIE_RETENTION_DAYS to a whole number of days, 1 or more.'
            ),
            $this->check(
                'Selfie storage is writable',
                $this->storageIsWritable(),
                'Make storage/app writable by the web server user.'
            ),
            $this->check(
                'The scheduler ran in the last '.self::HEARTBEAT_MINUTES.' minutes',
                $this->heartbeats->schedulerSeenWithin(self::HEARTBEAT_MINUTES),
                'Add the cron entry that runs php artisan schedule:run every minute, then wait a minute and run this again.'
            ),
            $this->check(
                'A queue worker ran in the last '.self::HEARTBEAT_MINUTES.' minutes',
                $this->heartbeats->queueSeenWithin(self::HEARTBEAT_MINUTES),
                'Start php artisan queue:work --tries=1 under Supervisor or systemd, then wait a minute and run this again.'
            ),
        ];
    }

    /**
     * @return array{name: string, passed: bool, fix: string}
     */
    private function check(string $name, bool $passed, string $fix): array
    {
        return ['name' => $name, 'passed' => $passed, 'fix' => $fix];
    }

    /**
     * @param  array<int, string>  $origins
     */
    private function hasLocalOrigin(array $origins): bool
    {
        foreach ($origins as $origin) {
            if (str_contains($origin, 'localhost') || str_contains($origin, '127.0.0.1')) {
                return true;
            }
        }

        return false;
    }

    private function databaseIsReachable(): bool
    {
        if (config('database.default') !== 'mysql') {
            return false;
        }

        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<int, string>
     */
    private function pendingMigrations(): array
    {
        try {
            $migrator = app('migrator');

            if (! $migrator->repositoryExists()) {
                return ['all'];
            }

            $files = array_keys($migrator->getMigrationFiles(database_path('migrations')));

            return array_values(array_diff($files, $migrator->getRepository()->getRan()));
        } catch (Throwable) {
            return ['unknown'];
        }
    }

    private function storageIsWritable(): bool
    {
        try {
            $disk = Storage::disk('local');

            return $disk->put('.preflight', 'ok') && $disk->delete('.preflight');
        } catch (Throwable) {
            return false;
        }
    }
}