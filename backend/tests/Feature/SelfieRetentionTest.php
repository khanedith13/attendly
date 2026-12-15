<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSelfie;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SelfieRetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['attendly.selfie_retention_days' => 90]);
    }

    public function test_selfies_of_events_older_than_the_retention_period_are_deleted(): void
    {
        $attendance = $this->attendWithSelfies(now()->subDays(91)->toDateString());

        $this->artisan('attendance:purge-selfies')
            ->expectsOutputToContain('Deleted the selfies of 1 attendance record(s).')
            ->assertSuccessful();

        $this->assertDatabaseCount('attendance_selfies', 0);
    }

    public function test_the_attendance_record_itself_is_kept(): void
    {
        $attendance = $this->attendWithSelfies(now()->subDays(200)->toDateString());

        $this->artisan('attendance:purge-selfies')->assertSuccessful();

        $this->assertDatabaseHas('attendances', ['id' => $attendance->id]);
    }

    public function test_selfies_inside_the_retention_period_are_kept(): void
    {
        $this->attendWithSelfies(now()->subDays(90)->toDateString());
        $this->attendWithSelfies(now()->subDays(10)->toDateString());

        $this->artisan('attendance:purge-selfies')
            ->expectsOutputToContain('Deleted the selfies of 0 attendance record(s).')
            ->assertSuccessful();

        $this->assertDatabaseCount('attendance_selfies', 4);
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

        $this->attendWithSelfies(now()->subDays(120)->toDateString());

        $this->artisan('attendance:purge-selfies')
            ->expectsOutputToContain('SELFIE_RETENTION_DAYS must be at least 1.')
            ->assertFailed();

        $this->assertDatabaseCount('attendance_selfies', 2);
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

        foreach (['in', 'out'] as $direction) {
            AttendanceSelfie::create([
                'attendance_id' => $attendance->id,
                'direction' => $direction,
                'mime_type' => 'image/jpeg',
                'image' => 'selfie',
            ]);
        }

        return $attendance;
    }
}
