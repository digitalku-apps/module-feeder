<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Contracts;

use Digitalku\Modules\Feeder\FeederContext;
use Digitalku\Modules\Feeder\FeederRecord;

/**
 * One kind of data the app sends to (or matches in) Feeder, e.g. "mahasiswa".
 * Apps register their entities with:
 *   $this->app->tag([MahasiswaEntity::class], FeederEntity::TAG);
 *
 * push() maps one local record to the Feeder format and calls
 * $context->insert()/update()/get(); it throws MappingException for incomplete
 * local data and FeederException when Feeder refuses the record.
 */
interface FeederEntity
{
    public const TAG = 'dk.feeder.entities';

    /** Stable key, e.g. "mahasiswa" (used in the ID map and logs). */
    public function key(): string;

    public function label(): string;

    /** Processing order: master data first, grades last. */
    public function order(): int;

    /**
     * @param  array<string, mixed>  $options  run options, e.g. ['period' => '12']
     * @return iterable<FeederRecord>
     */
    public function records(array $options): iterable;

    public function push(FeederRecord $record, FeederContext $context): void;
}
