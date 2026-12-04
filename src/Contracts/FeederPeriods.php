<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder\Contracts;

/**
 * Optional, bound by the app: the periods (e.g. academic terms) a run can be
 * limited to. The chosen key reaches entities as $options['period'].
 */
interface FeederPeriods
{
    public function label(): string;

    /** @return array<int|string, string> key → label, newest first */
    public function options(): array;

    public function default(): ?string;
}
