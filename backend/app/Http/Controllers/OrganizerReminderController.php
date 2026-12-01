<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendReminderRequest;
use App\Models\Event;
use App\Services\AuditLogger;
use App\Services\ReminderService;
use Illuminate\Http\JsonResponse;

class OrganizerReminderController extends Controller
{
    /**
     * Email the organizer's message to the registered students of one of
     * their upcoming events, or of all of them when no event is chosen.
     */
    public function store(
        SendReminderRequest $request,
        ReminderService $reminders,
        AuditLogger $audit
    ): JsonResponse {
        $organizer = $request->user()->organizer
            ?? abort(403, 'No organizer profile for this account.');

        $eventId = $request->validated('eventId');

        $events = Event::query()
            ->openToStudents()
            ->where('organizer_id', $organizer->id)
            ->when($eventId, fn ($query) => $query->whereKey($eventId))
            ->get()
            ->filter(fn (Event $event): bool => $event->ends_at->gte(now()))
            ->values();

        if ($eventId && $events->isEmpty()) {
            abort(404, 'This event is not open for reminders.');
        }

        $count = $reminders->sendFromOrganizer(
            $events,
            $request->validated('message')
        );

        $audit->record(
            $request->user(),
            'Sent event reminder',
            $eventId ? $events->first()->title : 'All upcoming events'
        );

        return response()->json([
            'message' => 'Reminder emailed to registered students.',
            'count' => $count,
        ]);
    }
}