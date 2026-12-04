<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Contracts;

use Digitalku\Modules\Feeder\FeederContext;
use Digitalku\Modules\Feeder\FeederRecord;

/** An entity that can compare a synced record with what Feeder holds (read-only "check" runs). */
interface CheckableEntity
{
    /**
     * Read the Feeder copy (the record's stored IDs are in $context) and list the differences.
     *
     * @return array<string, array{0: mixed, 1: mixed}> field → [local value, Feeder value]
     */
    public function check(FeederRecord $record, FeederContext $context): array;
}
