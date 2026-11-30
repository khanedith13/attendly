<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\RegistrationConfirmationNotification;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class RegistrationConfirmationEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
        app(SettingsService::class)->flush();

        $this->student = User::factory()->create(['name' => 'Maria Cruz']);

        Sanctum::actingAs($this->student);
    }

    public function test_registering_emails_a_confirmation_when_the_event_allows_it(): void
    {
        Notification::fake();

        $event = $this->createEvent();

        $this->register($event)->assertCreated();

        Notification::assertSentTo($this->student, RegistrationConfirmationNotification::class);
        Notification::assertSentTimes(RegistrationConfirmationNotification::class, 1);
    }

    public function test_no_confirmation_is_sent_when_the_organizer_turned_it_off(): void
    {
        Notification::fake();

        $event = $this->createEvent(['send_confirmation_email' => false]);

        $this->register($event)->assertCreated();

        Notification::assertNothingSent();
    }

    public function test_a_failed_registration_sends_no_confirmation(): void
    {
        Notification::fake();

        $event = $this->createEvent(['capacity' => 1]);

        Registration::create([
            'user_id' => User::factory()->create()->id,
            'event_id' => $event->id,
            'status' => 'registered',
        ]);

        $this->register($event)->assertStatus(409);

        Notification::assertNothingSent();
    }

    public function test_a_mail_failure_never_blocks_the_registration(): void
    {
        $this->app['events']->listen(
            NotificationSending::class,
            fn () => throw new RuntimeException('Mail is down.')
        );

        $event = $this->createEvent();

        $this->register($event)->assertCreated();

        $this->assertDatabaseHas('registrations', [
            'user_id' => $this->student->id,
            'event_id' => $event->id,
            'status' => 'registered',
        ]);
    }

    public function test_registering_for_an_event_within_a_day_replaces_the_reminder(): void
    {
        Notification::fake();

        $this->travelTo(now()->setTime(8, 0));

        $soon = $this->createEvent([
            'event_date' => now()->toDateString(),
            'start_time' => '15:00:00',
            'end_time' => '17:00:00',
        ]);

        $this->register($soon)->assertCreated();

        $this->assertNotNull(
            Registration::query()->where('event_id', $soon->id)->value('reminder_sent_at')
        );
    }

    public function test_registering_well_ahead_leaves_the_reminder_for_later(): void
    {
        Notification::fake();

        $event = $this->createEvent(['event_date' => now()->addDays(10)->toDateString()]);

        $this->register($event)->assertCreated();

        $this->assertNull(
            Registration::query()->where('event_id', $event->id)->value('reminder_sent_at')
        );
    }

    public function test_the_email_names_the_event_and_links_to_my_registrations(): void
    {
        config(['app.frontend_url' => 'https://attendly.test/']);

        $mail = (new RegistrationConfirmationNotification(
            'Intramurals',
            'Main Gym',
            'Monday, December 7, 2026, 9:00 AM to 12:00 PM',
        ))->toMail($this->student);

        $text = implode(' ', $mail->introLines);

        $this->assertSame('You are registered: Intramurals', $mail->subject);
        $this->assertStringContainsString('Hello Maria Cruz!', $mail->greeting);
        $this->assertStringContainsString('Intramurals', $text);
        $this->assertStringContainsString('Main Gym', $text);
        $this->assertStringContainsString('Monday, December 7, 2026, 9:00 AM to 12:00 PM', $text);
        $this->assertSame('https://attendly.test/student/registrations', $mail->actionUrl);
    }

    public function test_the_schedule_text_shows_the_date_and_time_range(): void
    {
        $event = $this->createEvent([
            'event_date' => '2026-12-07',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->assertSame(
            'Monday, December 7, 2026, 9:00 AM to 12:00 PM',
            $event->fresh()->schedule_text
        );
    }

    private function register(Event $event)
    {
        return $this->postJson("/api/student/events/{$event->id}/register");
    }

    private function createEvent(array $overrides = []): Event
    {
        return Event::factory()->create([
            'event_date' => now()->addDays(10)->toDateString(),
            ...$overrides,
        ]);
    }
}