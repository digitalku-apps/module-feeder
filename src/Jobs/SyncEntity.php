<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Jobs;

use Digitalku\Modules\Feeder\Models\Run;
use Digitalku\Modules\Feeder\Sync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One stage (entity) of a Feeder sync run; queues the next stage when done. */
class SyncEntity implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $runId, public int $index) {}

    public function handle(Sync $sync): void
    {
        $run = Run::query()->find($this->runId);
        if ($run !== null) {
            $sync->stage($run, $this->index);
        }
    }

    public function failed(\Throwable $e): void
    {
        Run::query()->whereKey($this->runId)->update(['status' => Run::GAGAL, 'message' => __('feeder::feeder.err.unexpected'), 'finished_at' => now()]);
    }
}
