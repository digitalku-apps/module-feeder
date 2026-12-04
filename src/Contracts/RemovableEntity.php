<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Contracts;

use Digitalku\Modules\Feeder\FeederContext;
use Digitalku\Modules\Feeder\Models\MapRecord;

/**
 * An entity whose rows can disappear locally (a dropped KRS row, a deleted class).
 * After a full stage, synced rows of the same scope that records() no longer
 * yields are passed to remove(), which calls $context->delete().
 */
interface RemovableEntity
{
    /**
     * Scope of the records of this run, e.g. the term code; "*" for global data.
     *
     * @param  array<string, mixed>  $options
     */
    public function scope(array $options): string;

    public function remove(MapRecord $map, FeederContext $context): void;
}
