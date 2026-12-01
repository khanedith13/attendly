<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventOrganizer;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\EventFlaggedNotification;
use App\Notifications\NewOrganizerApplicationNotification;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class AdminEmailAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $suspendedAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['attendly.school_domain' => 'usjr.edu.ph']);

        $this->seed(SettingsSeeder::class);
        app(SettingsService::class)->flush();

        $this->admin = User::factory()->admin()->create();
        $this->suspendedAdmin = User::factory()->admin()->suspended()->create();
    }

    public function test_new_organizer_application_emails_every_active_admin(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        Notification::assertSentTo($this->admin, NewOrganizerApplicationNotification::class);
        Notification::assertNotSentTo($this->suspendedAdmin, NewOrganizerApplicationNotification::class);
        Notification::assertSentTimes(NewOrganizerApplicationNotification::class, 1);
    }

    public function test_student_sign_up_sends_no_alert(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', $this->payload(['role' => 'student']))
            ->assertCreated();

            Notification::assertNotSentTo($this->admin, NewOrganizerApplicationNotification::class);
    }

    public function test_organizer_alert_respects_the_setting(): void
    {
        Notification::fake();

        $this->setSetting('email_new_organizer', 'false');

        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        Notification::assertNotSentTo($this->admin, NewOrganizerApplicationNotification::class);
    }

    public function test_flagging_an_event_emails_every_active_admin(): void
    {
        Notification::fake();

        $event = $this->createEvent('pending');
        Sanctum::actingAs($this->admin);

        $this->flag($event)->assertOk()->assertJsonPath('review', 'flagged');

        Notification::assertSentTo($this->admin, EventFlaggedNotification::class);
        Notification::assertNotSentTo($this->suspendedAdmin, EventFlaggedNotification::class);
        Notification::assertSentTimes(EventFlaggedNotification::class, 1);
    }

    public function test_approving_or_reflagging_an_event_sends_no_alert(): void
    {
        Notification::fake();

        $event = $this->createEvent('flagged');
        Sanctum::actingAs($this->admin);

        $this->flag($event)->assertOk();

        $this->patchJson("/api/admin/events/{$event->id}/review", [
            'status' => 'approved',
        ])->assertOk();

        Notification::assertNothingSent();
    }

    public function test_flagged_event_alert_respects_the_setting(): void
    {
        Notification::fake();

        $this->setSetting('email_flagged_event', 'false');

        $event = $this->createEvent('pending');
        Sanctum::actingAs($this->admin);

        $this->flag($event)->assertOk();

        Notification::assertNothingSent();
    }

    public function test_a_mail_failure_never_blocks_the_action(): void
    {
        $this->app['events']->listen(
            NotificationSending::class,
            fn () => throw new RuntimeException('Mail is down.')
        );

        $this->postJson('/api/auth/register', $this->payload())->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'maria.cruz@usjr.edu.ph']);

        $event = $this->createEvent('pending');
        Sanctum::actingAs($this->admin);

        $this->flag($event)->assertOk()->assertJsonPath('review', 'flagged');
    }

    public function test_the_emails_name_the_person_or_event_and_link_to_the_admin_page(): void
    {
        config(['app.frontend_url' => 'https://attendly.test/']);

        $application = (new NewOrganizerApplicationNotification('Maria Cruz', 'maria.cruz@usjr.edu.ph'))
            ->toMail($this->admin);

        $this->assertStringContainsString('Maria Cruz', implode(' ', $application->introLines));
        $this->assertStringContainsString('maria.cruz@usjr.edu.ph', implode(' ', $application->introLines));
        $this->assertSame('https://attendly.test/admin/organizers', $application->actionUrl);

        $flagged = (new EventFlaggedNotification('Intramurals', 'Test Organization', 'Needs policy review.'))
            ->toMail($this->admin);

        $text = implode(' ', $flagged->introLines);

        $this->assertStringContainsString('Intramurals', $text);
        $this->assertStringContainsString('Test Organization', $text);
        $this->assertStringContainsString('Needs policy review.', $text);
        $this->assertSame('https://attendly.test/admin/events', $flagged->actionUrl);
    }

    private function flag(Event $event)
    {
        return $this->patchJson("/api/admin/events/{$event->id}/review", [
            'status' => 'flagged',
            'note' => 'The event details need policy review.',
        ]);
    }

    private function createEvent(string $reviewStatus): Event
    {
        $user = User::factory()->organizer()->create();
        $organizer = EventOrganizer::create([
            'user_id' => $user->id,
            'organization_name' => 'Test Organization',
        ]);

        return Event::factory()->create([
            'organizer_id' => $organizer->id,
            'review_status' => $reviewStatus,
            'review_note' => $reviewStatus === 'flagged' ? 'Already flagged.' : null,
        ]);
    }

    private function setSetting(string $key, string $value): void
    {
        Setting::query()->where('key', $key)->update(['value' => $value]);

        app(SettingsService::class)->flush();
    }

    private function payload(array $overrides = []): array
    {
        return [
            'firstName' => 'Maria',
            'lastName' => 'Cruz',
            'email' => 'maria.cruz@usjr.edu.ph',
            'password' => 'password123',
            'confirmPassword' => 'password123',
            'role' => 'organizer',
            'agree' => true,
            ...$overrides,
        ];
    }
}