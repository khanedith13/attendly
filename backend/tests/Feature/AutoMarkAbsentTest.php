<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;
use App\Services\AbsenceService;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AutoMarkAbsentTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
        app(SettingsService::class)->flush();

        // The event runs 09:00 to 12:00 on 2026-12-01.
        $this->travelTo(Carbon::parse('2026-12-01 13:00:00'));

        $this->event = Event::factory()->create([
            'event_date' => '2026-12-01',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'review_status' => 'approved',
        ]);
    }

    public function test_command_marks_registered_no_shows_absent_after_the_event_ends(): void
    {
        $registration = $this->createRegistration();

        $this->artisan('attendance:mark-absent')->assertSuccessful();

        $this->assertDatabaseHas('attendances', [
            'registration_id' => $registration->id,
            'attendance_status' => 'absent',
            'time_in' => null,
            'time_out' => null,
        ]);
    }

    public function test_service_returns_how_many_registrations_were_marked(): void
    {
        $this->createRegistration();
        $this->createRegistration();

        $this->assertSame(2, app(AbsenceService::class)->markNoShows());
        $this->assertDatabaseCount('attendances', 2);
    }

    public function test_running_twice_does_not_mark_anyone_again(): void
    {
        $this->createRegistration();

        $this->assertSame(1, app(AbsenceService::class)->markNoShows());
        $this->assertSame(0, app(AbsenceService::class)->markNoShows());
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_students_who_checked_in_keep_their_status(): void
    {
        $registration = $this->createRegistration();

        Attendance::query()->forceCreate([
            'registration_id' => $registration->id,
            'time_in' => '2026-12-01 09:05:00',
            'attendance_status' => 'present',
        ]);

        $this->assertSame(0, app(AbsenceService::class)->markNoShows());

        $this->assertDatabaseHas('attendances', [
            'registration_id' => $registration->id,
            'attendance_status' => 'present',
        ]);
    }

    public function test_nobody_is_marked_while_the_event_is_still_running(): void
    {
        $this->createRegistration();

        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $this->assertSame(0, app(AbsenceService::class)->markNoShows());

        $this->travelTo(Carbon::parse('2026-12-01 12:00:01'));

        $this->assertSame(1, app(AbsenceService::class)->markNoShows());
    }

    public function test_future_events_are_not_touched(): void
    {
        $future = Event::factory()->create([
            'event_date' => '2026-12-02',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'review_status' => 'approved',
        ]);

        $this->createRegistration($future);

        $this->assertSame(0, app(AbsenceService::class)->markNoShows());
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_cancelled_registrations_are_not_marked(): void
    {
        $this->createRegistration(status: 'cancelled');

        $this->assertSame(0, app(AbsenceService::class)->markNoShows());
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_cancelled_draft_and_flagged_events_are_skipped(): void
    {
        foreach ([
            ['status' => 'cancelled'],
            ['status' => 'draft'],
            ['review_status' => 'flagged', 'review_note' => 'Under review'],
            ['review_status' => 'pending'],
        ] as $overrides) {
            $event = Event::factory()->create(array_merge([
                'event_date' => '2026-12-01',
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'review_status' => 'approved',
            ], $overrides));

            $this->createRegistration($event);
        }

        $this->assertSame(0, app(AbsenceService::class)->markNoShows());
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_nothing_is_marked_when_the_setting_is_off(): void
    {
        $this->createRegistration();

        $this->setAutoMarkAbsent('false');

        $this->assertSame(0, app(AbsenceService::class)->markNoShows());
        $this->artisan('attendance:mark-absent')->assertSuccessful();
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_turning_the_setting_on_later_marks_earlier_no_shows(): void
    {
        $this->setAutoMarkAbsent('false');
        $this->createRegistration();

        $this->assertSame(0, app(AbsenceService::class)->markNoShows());

        $this->setAutoMarkAbsent('true');

        $this->assertSame(1, app(AbsenceService::class)->markNoShows());
    }

    private function setAutoMarkAbsent(string $value): void
    {
        Setting::query()
            ->where('key', 'auto_mark_absent')
            ->update(['value' => $value]);

        app(SettingsService::class)->flush();
    }

    private function createRegistration(
        ?Event $event = null,
        string $status = 'registered',
    ): Registration {
        return Registration::query()->create([
            'user_id' => User::factory()->create()->id,
            'event_id' => ($event ?? $this->event)->id,
            'qr_token' => (string) Str::uuid(),
            'status' => $status,
            'registered_at' => now(),
        ]);
    }
}