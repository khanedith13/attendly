<?php

namespace App\Jobs;

use App\Services\Heartbeats;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class RecordQueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public function handle(Heartbeats $heartbeats): void
    {
        $heartbeats->recordQueue();
    }
}