<?php

namespace App\Console\Commands;

use App\Services\ProductionPreflight;
use Illuminate\Console\Command;

class AttendlyPreflight extends Command
{
    protected $signature = 'attendly:preflight';

    protected $description = 'Check that this server is configured and running correctly before going live';

    public function handle(ProductionPreflight $preflight): int
    {
        $failed = 0;

        foreach ($preflight->run() as $check) {
            if ($check['passed']) {
                $this->components->twoColumnDetail($check['name'], '<fg=green;options=bold>PASS</>');

                continue;
            }

            $failed++;

            $this->components->twoColumnDetail($check['name'], '<fg=red;options=bold>FAIL</>');
            $this->line('  '.$check['fix']);
        }

        $this->newLine();

        if ($failed > 0) {
            $this->components->error("{$failed} check(s) failed. Fix them before the first real event.");

            return self::FAILURE;
        }

        $this->components->info('All checks passed.');

        return self::SUCCESS;
    }
}