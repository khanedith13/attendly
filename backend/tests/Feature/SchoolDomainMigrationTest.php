<?php

namespace Tests\Feature;

use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchoolDomainMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_11_29_000001_align_default_school_domain_setting.php';

    public function test_it_replaces_the_old_placeholder_domain_with_usjr(): void
    {
        $this->storeDomain('school.edu.ph');

        $this->migration()->up();

        $this->assertSame('usjr.edu.ph', $this->storedDomain());
    }

    public function test_it_keeps_a_domain_chosen_by_an_admin(): void
    {
        $this->storeDomain('another.edu.ph');

        $this->migration()->up();

        $this->assertSame('another.edu.ph', $this->storedDomain());
    }

    public function test_it_clears_the_cached_settings_so_the_new_domain_applies_at_once(): void
    {
        $this->storeDomain('school.edu.ph');
        $this->assertSame('school.edu.ph', app(SettingsService::class)->string('school_domain'));

        $this->migration()->up();

        $this->assertFalse(Cache::has('settings'));
        $this->assertSame('usjr.edu.ph', app(SettingsService::class)->string('school_domain'));
    }

    public function test_it_can_be_rolled_back(): void
    {
        $this->storeDomain('usjr.edu.ph');

        $this->migration()->down();

        $this->assertSame('school.edu.ph', $this->storedDomain());
    }

    private function migration(): object
    {
        return require database_path('migrations/'.self::MIGRATION);
    }

    private function storeDomain(string $domain): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'school_domain'],
            ['value' => $domain],
        );

        Cache::forget('settings');
    }

    private function storedDomain(): string
    {
        return (string) DB::table('settings')->where('key', 'school_domain')->value('value');
    }
}