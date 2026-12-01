<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventReminderNotification;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class EventReminderEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 10:00, so "tomorrow 09:00" is 23 hours away.
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(10, 0));
    }

    public function test_a_student_is_reminded_once_when_the_event_is_within_a_day(): void
    {
        Notification::fake();

        $student = User::factory()->create();
        $registration = $this->register($student, $this->createEvent('2026-12-06', '09:00:00'));

        $this->assertSame(1, app(ReminderService::class)->sendDue());
        $this->assertSame(0, app(ReminderService::class)->sendDue());

        Notification::assertSentToTimes($student, EventReminderNotification::class, 1);
        $this->assertNotNull($registration->fresh()->reminder_sent_at);
    }

    public function test_the_command_runs_the_reminders(): void
    {
        Notification::fake();

        $student = User::factory()->create();
        $this->register($student, $this->createEvent('2026-12-06', '09:00:00'));

        $this->artisan('events:send-reminders')
            ->expectsOutputToContain('Sent 1 event reminder(s).')
            ->assertSuccessful();

        Notification::assertSentTo($student, EventReminderNotification::class);
    }

    public function test_events_outside_the_window_are_left_alone(): void
    {
        Notification::fake();

        $later = User::factory()->create();
        $this->register($later, $this->createEvent('2026-12-06', '11:00:00'));

        $started = User::factory()->create();
        $this->register($started, $this->createEvent('2026-12-05', '08:00:00', '09:30:00'));

        $this->assertSame(0, app(ReminderService::class)->sendDue());

        Notification::assertNothingSent();
    }

    public function test_the_window_includes_an_event_later_today(): void
    {
        Notification::fake();

        $student = User::factory()->create();
        $this->register($student, $this->createEvent('2026-12-05', '18:00:00', '20:00:00'));

        $this->assertSame(1, app(ReminderService::class)->sendDue());
    }

    public function test_only_registered_students_of_open_events_are_reminded(): void
    {
        Notification::fake();

        $cancelled = User::factory()->create();
        $this->register($cancelled, $this->createEvent('2026-12-06', '09:00:00'), 'cancelled');

        $pendingReview = User::factory()->create();
        $this->register($pendingReview, $this->createEvent('2026-12-06', '09:00:00', '10:00:00', ['review_status' => 'pending']));

        $draft = User::factory()->create();
        $this->register($draft, $this->createEvent('2026-12-06', '09:00:00', '10:00:00', ['status' => 'draft']));

        $cancelledEvent = User::factory()->create();
        $this->register($cancelledEvent, $this->createEvent('2026-12-06', '09:00:00', '10:00:00', ['status' => 'cancelled']));

        $this->assertSame(0, app(ReminderService::class)->sendDue());

        Notification::assertNothingSent();
    }

    public function test_students_who_turned_reminders_off_or_are_suspended_are_skipped(): void
    {
        Notification::fake();

        $event = $this->createEvent('2026-12-06', '09:00:00');

        $optedOut = User::factory()->create([
            'notification_preferences' => ['reminders' => false, 'confirmations' => true],
        ]);
        $suspended = User::factory()->create(['status' => 'suspended']);
        $optedIn = User::factory()->create([
            'notification_preferences' => ['reminders' => true, 'confirmations' => false],
        ]);
        $noPreferences = User::factory()->create(['notification_preferences' => null]);

        foreach ([$optedOut, $suspended, $optedIn, $noPreferences] as $student) {
            $this->register($student, $event);
        }

        $this->assertSame(2, app(ReminderService::class)->sendDue());

        Notification::assertSentTo($optedIn, EventReminderNotification::class);
        Notification::assertSentTo($noPreferences, EventReminderNotification::class);
        Notification::assertNotSentTo($optedOut, EventReminderNotification::class);
        Notification::assertNotSentTo($suspended, EventReminderNotification::class);
    }

    public function test_a_mail_failure_is_retried_on_the_next_run(): void
    {
        $this->app['events']->listen(
            NotificationSending::class,
            fn () => throw new RuntimeException('Mail is down.')
        );

        $student = User::factory()->create();
        $registration = $this->register($student, $this->createEvent('2026-12-06', '09:00:00'));

        $this->assertSame(0, app(ReminderService::class)->sendDue());
        $this->assertNull($registration->fresh()->reminder_sent_at);

        $this->app['events']->forget(NotificationSending::class);
        Notification::fake();

        $this->assertSame(1, app(ReminderService::class)->sendDue());
        $this->assertNotNull($registration->fresh()->reminder_sent_at);
    }

    public function test_the_reminder_email_has_the_event_details_and_the_organizer_message(): void
    {
        config(['app.frontend_url' => 'https://attendly.test']);

        $student = User::factory()->create(['name' => 'Maria Cruz']);

        $plain = (new EventReminderNotification('Intramurals', 'Main Gym', 'Sunday, 9:00 AM to 12:00 PM'))
            ->toMail($student);
        $withMessage = (new EventReminderNotification('Intramurals', 'Main Gym', 'Sunday, 9:00 AM to 12:00 PM', 'Bring your ID.'))
            ->toMail($student);

        $this->assertSame('Reminder: Intramurals', $plain->subject);
        $this->assertStringContainsString('Hello Maria Cruz!', $plain->greeting);
        $this->assertStringContainsString('Main Gym', implode(' ', $plain->introLines));
        $this->assertStringNotContainsString('Message from the organizer', implode(' ', $plain->introLines));
        $this->assertStringContainsString('Bring your ID.', implode(' ', $withMessage->introLines));
        $this->assertSame('https://attendly.test/student/registrations', $withMessage->actionUrl);
    }

    private function register(User $student, Event $event, string $status = 'registered'): Registration
    {
        return Registration::create([
            'user_id' => $student->id,
            'event_id' => $event->id,
            'status' => $status,
        ]);
    }

    private function createEvent(
        string $date,
        string $start,
        string $end = '12:00:00',
        array $overrides = []
    ): Event {
        return Event::factory()->create([
            'event_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            ...$overrides,
        ]);
    }
}