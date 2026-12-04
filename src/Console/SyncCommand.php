<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Console;

use Digitalku\Modules\Feeder\Contracts\FeederPeriods;
use Digitalku\Modules\Feeder\FeederException;
use Digitalku\Modules\Feeder\MappingException;
use Digitalku\Modules\Feeder\Sync;
use Illuminate\Console\Command;

/** Queue a Feeder sync run (used by the schedule in Settings → Neo Feeder → Jadwal). */
class SyncCommand extends Command
{
    protected $signature = 'dk:feeder:sync {--entity=* : Entity keys (default: all)} {--period= : Period key (default: the app default, e.g. the active term)} {--dry-run : Validate only, send nothing}';

    protected $description = 'Queue a Neo Feeder sync run';

    public function handle(Sync $sync): int
    {
        $keys = array_values(array_filter(array_map('strval', (array) $this->option('entity'))));
        $keys = $keys !== [] ? $keys : array_keys($sync->entities());
        $period = $this->option('period');
        if (($period === null || $period === '') && app()->bound(FeederPeriods::class)) {
            $period = app(FeederPeriods::class)->default();
        }
        $options = is_string($period) && $period !== '' ? ['period' => $period] : [];
        if ($options !== [] && app()->bound(FeederPeriods::class)) {
            $options['period_label'] = app(FeederPeriods::class)->options()[$period] ?? $period;
        }

        try {
            $run = $sync->start($keys, (bool) $this->option('dry-run'), null, $options);
        } catch (FeederException|MappingException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $this->components->info(__('feeder::feeder.queued').' #'.$run->id);

        return self::SUCCESS;
    }
}
