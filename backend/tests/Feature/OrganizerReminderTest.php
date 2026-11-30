<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventOrganizer;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventReminderNotification;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizerReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $organizerUser;

    private EventOrganizer $organizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
        app(SettingsService::class)->flush();

        $this->organizerUser = User::factory()->organizer()->create();
        $this->organizer = EventOrganizer::factory()->create(['user_id' => $this->organizerUser->id]);

        Sanctum::actingAs($this->organizerUser);
    }

    public function test_an_organizer_can_email_the_roster_of_one_event(): void
    {
        Notification::fake();

        $event = $this->createEvent();
        $first = $this->registerStudent($event);
        $second = $this->registerStudent($event);

        $otherEvent = $this->createEvent();
        $outsider = $this->registerStudent($otherEvent);

        $this->sendReminder(['eventId' => $event->id, 'message' => 'Bring your ID.'])
            ->assertOk()
            ->assertJson(['count' => 2]);

        Notification::assertSentTo($first, EventReminderNotification::class);
        Notification::assertSentTo($second, EventReminderNotification::class);
        Notification::assertNotSentTo($outsider, EventReminderNotification::class);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->organizerUser->id,
            'action' => 'Sent event reminder',
            'target' => $event->title,
        ]);
    }

    public function test_leaving_the_event_empty_emails_every_upcoming_event(): void
    {
        Notification::fake();

        $first = $this->registerStudent($this->createEvent());
        $second = $this->registerStudent($this->createEvent());

        $past = $this->createEvent(['event_date' => now()->subDays(3)->toDateString()]);
        $pastStudent = $this->registerStudent($past);

        $this->sendReminder(['eventId' => null, 'message' => 'See you there.'])
            ->assertOk()
            ->assertJson(['count' => 2]);

        Notification::assertSentTo($first, EventReminderNotification::class);
        Notification::assertSentTo($second, EventReminderNotification::class);
        Notification::assertNotSentTo($pastStudent, EventReminderNotification::class);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Sent event reminder',
            'target' => 'All upcoming events',
        ]);
    }

    public function test_cancelled_registrations_opted_out_and_suspended_students_are_skipped(): void
    {
        Notification::fake();

        $event = $this->createEvent();
        $registered = $this->registerStudent($event);
        $cancelled = $this->registerStudent($event, 'cancelled');
        $optedOut = $this->registerStudent($event, 'registered', [
            'notification_preferences' => ['reminders' => false, 'confirmations' => true],
        ]);
        $suspended = $this->registerStudent($event, 'registered', ['status' => 'suspended']);

        $this->sendReminder(['eventId' => $event->id, 'message' => 'Heads up.'])
            ->assertOk()
            ->assertJson(['count' => 1]);

        Notification::assertSentTo($registered, EventReminderNotification::class);
        Notification::assertNotSentTo($cancelled, EventReminderNotification::class);
        Notification::assertNotSentTo($optedOut, EventReminderNotification::class);
        Notification::assertNotSentTo($suspended, EventReminderNotification::class);
    }

    public function test_the_emails_are_queued_instead_of_sent_during_the_request(): void
    {
        Queue::fake();

        $event = $this->createEvent();
        $this->registerStudent($event);
        $this->registerStudent($event);

        $this->sendReminder(['eventId' => $event->id, 'message' => 'Heads up.'])
            ->assertOk()
            ->assertJson(['count' => 2]);

        Queue::assertPushed(SendQueuedNotifications::class, 2);
    }

    public function test_an_event_that_is_not_open_for_reminders_is_not_found(): void
    {
        Notification::fake();

        $someoneElses = Event::factory()->create(['event_date' => now()->addDays(5)->toDateString()]);
        $this->registerStudent($someoneElses);

        $draft = $this->createEvent(['status' => 'draft']);
        $pending = $this->createEvent(['review_status' => 'pending']);
        $ended = $this->createEvent(['event_date' => now()->subDay()->toDateString()]);

        foreach ([$someoneElses, $draft, $pending, $ended] as $event) {
            $this->sendReminder(['eventId' => $event->id, 'message' => 'Hello.'])->assertNotFound();
        }

        Notification::assertNothingSent();
    }

    public function test_the_message_is_required_and_limited_to_500_characters(): void
    {
        $event = $this->createEvent();

        $this->sendReminder(['eventId' => $event->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');

        $this->sendReminder(['eventId' => $event->id, 'message' => str_repeat('a', 501)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');
    }

    public function test_only_organizers_can_send_reminders(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->sendReminder(['eventId' => null, 'message' => 'Hello.'])->assertForbidden();
    }

    public function test_reminders_are_rate_limited(): void
    {
        Notification::fake();

        for ($sent = 0; $sent < 5; $sent++) {
            $this->sendReminder(['eventId' => null, 'message' => 'Hello.'])->assertOk();
        }

        $this->sendReminder(['eventId' => null, 'message' => 'Hello.'])->assertStatus(429);
    }

    private function sendReminder(array $payload)
    {
        return $this->postJson('/api/organizer/reminders', $payload);
    }

    private function createEvent(array $overrides = []): Event
    {
        return Event::factory()->create([
            'organizer_id' => $this->organizer->id,
            'event_date' => now()->addDays(5)->toDateString(),
            ...$overrides,
        ]);
    }

    private function registerStudent(
        Event $event,
        string $status = 'registered',
        array $attributes = []
    ): User {
        $student = User::factory()->create($attributes);

        Registration::create([
            'user_id' => $student->id,
            'event_id' => $event->id,
            'status' => $status,
        ]);

        return $student;
    }
}