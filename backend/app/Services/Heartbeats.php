<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Proof that the scheduler and the queue worker are really running on the
 * server. The scheduler records a heartbeat every minute, and also queues a
 * job that the worker answers with its own heartbeat.
 */
class Heartbeats
{
    private const SCHEDULER = 'attendly:scheduler-heartbeat';

    private const QUEUE = 'attendly:queue-heartbeat';

    public function recordScheduler(): void
    {
        $this->record(self::SCHEDULER);
    }

    public function recordQueue(): void
    {
        $this->record(self::QUEUE);
    }

    public function schedulerSeenWithin(int $minutes): bool
    {
        return $this->seenWithin(self::SCHEDULER, $minutes);
    }

    public function queueSeenWithin(int $minutes): bool
    {
        return $this->seenWithin(self::QUEUE, $minutes);
    }

    private function record(string $key): void
    {
        Cache::put($key, now()->timestamp, now()->addDay());
    }

    private function seenWithin(string $key, int $minutes): bool
    {
        $seenAt = Cache::get($key);

        return $seenAt !== null && now()->timestamp - (int) $seenAt <= $minutes * 60;
    }
}