<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSelfie;
use App\Models\Event;
use App\Models\EventOrganizer;
use App\Models\Registration;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceEvidenceApiTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $testNow;

    private User $student;

    private Event $event;

    private Registration $registration;

    private static int $studentSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testNow = Carbon::parse('2026-11-23 10:00:00', 'Asia/Manila');
        Carbon::setTestNow($this->testNow);

        Storage::fake('local');

        $this->seed(\Database\Seeders\SettingsSeeder::class);
        app(SettingsService::class)->flush();

        $this->student = $this->createStudent();
        $this->event = $this->createEvent();
        $this->registration = $this->createRegistration($this->student, $this->event);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app(SettingsService::class)->flush();

        parent::tearDown();
    }

    public function test_selfie_bytes_are_saved_in_the_database_for_in_and_out(): void
    {
        // Real JPEG header plus bytes that are not valid UTF-8, to prove nothing is altered.
        $inBytes = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".random_bytes(200_000);
        $outBytes = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".random_bytes(200_000);

        Sanctum::actingAs($this->student);

        $this->postJson('/api/student/attendance/check-in', [
            'qr_token' => $this->event->qr_in_token,
            'selfie' => UploadedFile::fake()->createWithContent('in.jpg', $inBytes),
        ])->assertCreated();

        Carbon::setTestNow($this->testNow->copy()->addMinutes(45));

        $this->postJson('/api/student/attendance/check-out', [
            'qr_token' => $this->event->qr_out_token,
            'selfie' => UploadedFile::fake()->createWithContent('out.jpg', $outBytes),
        ])->assertOk();

        $attendance = Attendance::query()
            ->where('registration_id', $this->registration->id)
            ->firstOrFail();

        $this->assertDatabaseCount('attendance_selfies', 2);
        $this->assertSame([], Storage::disk('local')->allFiles());

        foreach (['in' => $inBytes, 'out' => $outBytes] as $direction => $bytes) {
            $selfie = AttendanceSelfie::query()
                ->where('attendance_id', $attendance->id)
                ->where('direction', $direction)
                ->firstOrFail();

            $this->assertSame('image/jpeg', $selfie->mime_type);
            $this->assertSame($bytes, $selfie->image);
        }
    }

    public function test_the_events_organizer_can_view_both_selfies(): void
    {
        $this->checkInAndOut();

        Sanctum::actingAs($this->event->organizer->user);

        $this->getJson('/api/organizer/attendees?event_id='.$this->event->id)
            ->assertOk()
            ->assertJsonPath('rows.0.selfieIn', true)
            ->assertJsonPath('rows.0.selfieOut', true);

        foreach (['in', 'out'] as $direction) {
            $response = $this->get($this->organizerSelfieUrl($direction))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png')
                ->assertHeader('Cache-Control', 'no-store, private');

            $this->assertSame("{$direction}-image", $response->getContent());
        }
    }

    public function test_another_organizer_cannot_view_the_selfies(): void
    {
        $this->checkInAndOut();

        $otherUser = User::factory()->organizer()->create(['status' => 'active']);
        EventOrganizer::query()->create([
            'user_id' => $otherUser->id,
            'organization_name' => 'Other Organization',
        ]);

        Sanctum::actingAs($otherUser);

        $this->getJson($this->organizerSelfieUrl('in'))->assertForbidden();
    }

    public function test_the_organizer_gets_not_found_when_there_is_no_selfie(): void
    {
        Sanctum::actingAs($this->event->organizer->user);

        $this->getJson($this->organizerSelfieUrl('in'))->assertNotFound();
    }

    public function test_logged_in_student_cannot_check_out_when_the_event_is_flagged(): void
    {
        Sanctum::actingAs($this->student);

        $this->postJson('/api/student/attendance/check-in', [
            'qr_token' => $this->event->qr_in_token,
            'selfie' => $this->selfie('in.png'),
        ])->assertCreated();

        $this->flagEvent();

        $this->postJson('/api/student/attendance/check-out', [
            'qr_token' => $this->event->qr_out_token,
            'selfie' => $this->selfie('out.png'),
        ])->assertNotFound();

        $this->assertDatabaseHas('attendances', [
            'registration_id' => $this->registration->id,
            'time_out' => null,
        ]);
        $this->assertDatabaseCount('attendance_selfies', 1);
    }

    public function test_guest_cannot_check_out_when_the_event_is_flagged(): void
    {
        $this->post('/api/attendance/guest/check-in', [
            ...$this->studentPayload(),
            'qr_token' => $this->event->qr_in_token,
            'selfie' => $this->selfie('in.png'),
        ])->assertCreated();

        $this->flagEvent();

        $this->post('/api/attendance/guest/check-out', [
            ...$this->studentPayload(),
            'qr_token' => $this->event->qr_out_token,
            'selfie' => $this->selfie('out.png'),
        ])->assertNotFound();

        $this->assertDatabaseHas('attendances', [
            'registration_id' => $this->registration->id,
            'time_out' => null,
        ]);
        $this->assertDatabaseCount('attendance_selfies', 1);
    }

    private function flagEvent(): void
    {
        Event::query()->whereKey($this->event->id)->update(['review_status' => 'flagged']);
    }

    private function checkInAndOut(): void
    {
        Sanctum::actingAs($this->student);

        $this->postJson('/api/student/attendance/check-in', [
            'qr_token' => $this->event->qr_in_token,
            'selfie' => UploadedFile::fake()->createWithContent('in.png', 'in-image'),
        ])->assertCreated();

        $this->postJson('/api/student/attendance/check-out', [
            'qr_token' => $this->event->qr_out_token,
            'selfie' => UploadedFile::fake()->createWithContent('out.png', 'out-image'),
        ])->assertOk();
    }

    private function organizerSelfieUrl(string $direction): string
    {
        return "/api/organizer/attendees/{$this->registration->id}/selfie/{$direction}";
    }

    private function selfie(string $name): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'image/png');
    }

    private function studentPayload(): array
    {
        return [
            'student_id' => $this->student->student_id,
            'name' => $this->student->name,
            'email' => $this->student->email,
            'course' => $this->student->course,
            'year_level' => $this->student->year_level,
        ];
    }

    private function createStudent(): User
    {
        $student = new User();

        $student->forceFill([
            'name' => 'Test Student',
            'email' => 'student-'.Str::uuid().'@school.edu.ph',
            'password' => bcrypt('Password123!'),
            'role' => 'student',
            'status' => 'active',
            'student_id' => sprintf('2026-%05d', 20000 + ++self::$studentSequence),
            'course' => 'BS Information Technology',
            'year_level' => '3rd Year',
        ]);

        $student->save();

        return $student->refresh();
    }

    private function createEvent(): Event
    {
        $organizerUser = User::factory()->organizer()->create([
            'status' => 'active',
        ]);

        $organizer = EventOrganizer::query()->create([
            'user_id' => $organizerUser->id,
            'organization_name' => 'Test Organization',
        ]);

        return Event::factory()->create([
            'organizer_id' => $organizer->id,
            'event_date' => $this->testNow->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'status' => 'published',
            'review_status' => 'approved',
            'require_school_gmail' => true,
        ]);
    }

    private function createRegistration(User $student, Event $event): Registration
    {
        return Registration::query()->create([
            'user_id' => $student->id,
            'event_id' => $event->id,
            'qr_token' => (string) Str::uuid(),
            'status' => 'registered',
            'registered_at' => now(),
        ]);
    }
}