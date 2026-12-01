<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SelfieRetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['attendly.selfie_retention_days' => 90]);
    }

    public function test_selfies_of_events_older_than_the_retention_period_are_deleted(): void
    {
        $attendance = $this->attendWithSelfies(now()->subDays(91)->toDateString());

        $this->artisan('attendance:purge-selfies')
            ->expectsOutputToContain('Deleted the selfies of 1 attendance record(s).')
            ->assertSuccessful();

        $this->assertFalse(Storage::disk('local')->exists('attendance/selfies/in-'.$attendance->id.'.jpg'));
        $this->assertFalse(Storage::disk('local')->exists('attendance/selfies/out-'.$attendance->id.'.jpg'));

        $fresh = $attendance->fresh();
        $this->assertNull($fresh->selfie_in_path);
        $this->assertNull($fresh->selfie_out_path);
    }

    public function test_the_attendance_record_itself_is_kept(): void
    {
        $attendance = $this->attendWithSelfies(now()->subDays(200)->toDateString());

        $this->artisan('attendance:purge-selfies')->assertSuccessful();

        $fresh = $attendance->fresh();
        $this->assertNotNull($fresh);
        $this->assertNotNull($fresh->time_in);
        $this->assertNotNull($fresh->time_out);
    }

    public function test_selfies_inside_the_retention_period_are_kept(): void
    {
        $onTheLimit = $this->attendWithSelfies(now()->subDays(90)->toDateString());
        $recent = $this->attendWithSelfies(now()->subDays(10)->toDateString());

        $this->artisan('attendance:purge-selfies')
            ->expectsOutputToContain('Deleted the selfies of 0 attendance record(s).')
            ->assertSuccessful();

        foreach ([$onTheLimit, $recent] as $attendance) {
            $this->assertTrue(Storage::disk('local')->exists('attendance/selfies/in-'.$attendance->id.'.jpg'));
            $this->assertNotNull($attendance->fresh()->selfie_in_path);
        }
    }

    public function test_a_selfie_file_that_is_already_gone_does_not_stop_the_purge(): void
    {
        $attendance = $this->attendWithSelfies(now()->subDays(120)->toDateString());
        Storage::disk('local')->delete('attendance/selfies/in-'.$attendance->id.'.jpg');

        $this->artisan('attendance:purge-selfies')->assertSuccessful();

        $this->assertNull($attendance->fresh()->selfie_in_path);
        $this->assertNull($attendance->fresh()->selfie_out_path);
    }

    public function test_attendance_without_selfies_is_ignored(): void
    {
        $this->attend(now()->subDays(120)->toDateString());

        $this->artisan('attendance:purge-selfies')
            ->expectsOutputToContain('Deleted the selfies of 0 attendance record(s).')
            ->assertSuccessful();
    }

    public function test_a_retention_period_below_one_day_is_refused(): void
    {
        config(['attendly.selfie_retention_days' => 0]);

        $attendance = $this->attendWithSelfies(now()->subDays(120)->toDateString());

        $this->artisan('attendance:purge-selfies')
            ->expectsOutputToContain('SELFIE_RETENTION_DAYS must be at least 1.')
            ->assertFailed();

        $this->assertTrue(Storage::disk('local')->exists('attendance/selfies/in-'.$attendance->id.'.jpg'));
    }

    public function test_the_public_settings_tell_the_frontend_how_long_selfies_are_kept(): void
    {
        config(['attendly.selfie_retention_days' => 30]);

        $this->getJson('/api/settings/public')
            ->assertOk()
            ->assertJsonPath('selfieRetentionDays', 30);
    }

    private function attend(string $eventDate, array $attributes = []): Attendance
    {
        $event = Event::factory()->create([
            'event_date' => $eventDate,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
        ]);

        $registration = Registration::create([
            'user_id' => User::factory()->create()->id,
            'event_id' => $event->id,
            'status' => 'registered',
        ]);

        return Attendance::create([
            'registration_id' => $registration->id,
            'time_in' => $eventDate.' 09:05:00',
            'time_out' => $eventDate.' 11:55:00',
            ...$attributes,
        ]);
    }

    private function attendWithSelfies(string $eventDate): Attendance
    {
        $attendance = $this->attend($eventDate);

        $in = 'attendance/selfies/in-'.$attendance->id.'.jpg';
        $out = 'attendance/selfies/out-'.$attendance->id.'.jpg';

        Storage::disk('local')->put($in, 'selfie');
        Storage::disk('local')->put($out, 'selfie');

        $attendance->update(['selfie_in_path' => $in, 'selfie_out_path' => $out]);

        return $attendance;
    }
}